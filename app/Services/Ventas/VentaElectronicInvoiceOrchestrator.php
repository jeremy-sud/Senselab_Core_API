<?php

declare(strict_types=1);

namespace App\Services\Ventas;

use App\DTOs\API\VentaCreateDTO;
use App\Exceptions\VentaException;
use App\Models\Cliente;
use App\Models\ComprobanteElectronicoFe;
use App\Models\Empresa;
use App\Models\FeCertificadoDigital;
use App\Models\FeInformacionReferencia;
use App\Models\FeLineaDescuento;
use App\Models\FeLineaDetalle;
use App\Models\FeLineaImpuesto;
use App\Models\FeMedioPago;
use App\Models\FormaPago;
use App\Models\Sucursal;
use App\Models\Venta;
use App\Services\ConsecutivoFeService;
use App\Services\Hacienda\ClaveNumericaGenerator;
use App\Support\Money\BcMath;
use Carbon\Carbon;

/**
 * Orquestador de Comprobantes Electrónicos Hacienda v4.4 para ventas y anulaciones (FASE 61.2).
 */
class VentaElectronicInvoiceOrchestrator
{
    public function __construct(
        private readonly ConsecutivoFeService $consecutivoFeService = new ConsecutivoFeService(),
    ) {
    }

    /**
     * Genera ComprobanteElectronicoFe completo (líneas, descuentos, impuestos, medios de pago)
     * y vincula la clave/consecutivo a la Venta.
     *
     * @param array{
     *     mercancias_gravadas: numeric-string,
     *     mercancias_exentas: numeric-string,
     *     lineas_fe: list<array<string, mixed>>
     * } $resultadoDetalles
     * @param numeric-string $subtotalBruto
     * @param numeric-string $totalDescuentos
     * @param numeric-string $subtotalNeto
     * @param numeric-string $totalImpuestos
     * @param numeric-string $totalVenta
     * @return array{comprobante_id: int, certificado_id: int|null}
     */
    public function crearComprobanteParaVenta(
        Venta $venta,
        VentaCreateDTO $dto,
        Sucursal $sucursal,
        Cliente $cliente,
        string $identificacionDgt,
        bool $esCredito,
        int $plazoDias,
        array $resultadoDetalles,
        string $subtotalBruto,
        string $totalDescuentos,
        string $subtotalNeto,
        string $totalImpuestos,
        string $totalVenta,
    ): array {
        $empresaId = (int) $venta->empresa_id;
        $tipoDoc = strtolower((string) $venta->tipo_comprobante) === 'tiquete' ? '04' : '01';
        $fechaEmision = Carbon::now();
        $consecutivoData = $this->consecutivoFeService->obtenerSiguiente($empresaId, [
            'tipo_comprobante' => $tipoDoc,
            'sucursal_id' => $sucursal->id,
            'auto_crear' => true,
        ]);
        $consecutivo = (string) $consecutivoData['consecutivo_completo'];
        $clave = (new ClaveNumericaGenerator())->generar($fechaEmision, $identificacionDgt, $consecutivo, '1');

        $codigoMedioPago = $this->resolverMedioPagoDgt($venta->forma_pago_id);
        $tipoCambioStr = BcMath::decimal($dto->tipo_cambio, 5);

        $comprobante = ComprobanteElectronicoFe::withoutGlobalScopes()->forceCreate([
            'empresa_id' => $empresaId,
            'venta_id' => $venta->id,
            'tipo_documento' => $tipoDoc,
            'clave' => $clave,
            'consecutivo' => $consecutivo,
            'fecha_emision' => $fechaEmision,
            'condicion_venta' => $esCredito ? '02' : '01',
            'plazo_credito' => $esCredito ? max(1, $plazoDias) : null,
            'medio_pago' => $codigoMedioPago,
            'receptor_nombre' => trim(((string) $cliente->nombre) . ' ' . ((string) ($cliente->apellidos ?? ''))),
            'receptor_tipo_identificacion' => $cliente->tipo_identificacion ?? '01',
            'receptor_numero_identificacion' => $cliente->numero_identificacion,
            'receptor_email' => $cliente->email,
            'moneda' => $venta->moneda ?? 'CRC',
            'tipo_cambio' => $tipoCambioStr,
            'total_mercancias_gravadas' => $resultadoDetalles['mercancias_gravadas'],
            'total_mercancias_exentas' => $resultadoDetalles['mercancias_exentas'],
            'total_gravado' => $resultadoDetalles['mercancias_gravadas'],
            'total_exento' => $resultadoDetalles['mercancias_exentas'],
            'total_venta' => $subtotalBruto,
            'total_descuentos' => $totalDescuentos,
            'total_venta_neta' => $subtotalNeto,
            'total_impuesto' => $totalImpuestos,
            'total_comprobante' => $totalVenta,
            'estado' => 'pendiente',
            'situacion' => '1',
        ]);

        foreach ($resultadoDetalles['lineas_fe'] as $lineaFe) {
            /** @var numeric-string $montoDescuento */
            $montoDescuento = $lineaFe['monto_descuento'];
            /** @var numeric-string $impuestoTarifa */
            $impuestoTarifa = $lineaFe['impuesto_tarifa'];

            $feLinea = FeLineaDetalle::create([
                'comprobante_id' => $comprobante->id,
                'numero_linea' => $lineaFe['numero_linea'],
                'codigo' => $lineaFe['codigo'],
                'codigo_cabys' => $lineaFe['codigo_cabys'],
                'cantidad' => $lineaFe['cantidad'],
                'unidad_medida' => $lineaFe['unidad_medida'],
                'detalle' => $lineaFe['detalle'],
                'precio_unitario' => $lineaFe['precio_unitario'],
                'monto_total' => $lineaFe['monto_total'],
                'monto_descuento' => $montoDescuento,
                'naturaleza_descuento' => bccomp($montoDescuento, '0.00000', 5) > 0 ? 'Descuento comercial' : null,
                'subtotal' => $lineaFe['subtotal'],
                'impuesto_codigo' => bccomp($impuestoTarifa, '0.00', 2) > 0 ? '01' : null,
                'impuesto_codigo_tarifa' => $this->resolverCodigoTarifaIva($impuestoTarifa),
                'impuesto_tarifa' => $impuestoTarifa,
                'impuesto_monto' => $lineaFe['impuesto_monto'],
                'monto_total_linea' => $lineaFe['monto_total_linea'],
            ]);

            if (bccomp($montoDescuento, '0.00000', 5) > 0) {
                FeLineaDescuento::create([
                    'linea_detalle_id' => $feLinea->id,
                    'monto_descuento' => $montoDescuento,
                    'codigo_descuento' => '07',
                    'naturaleza_descuento' => 'Descuento comercial',
                ]);
            }

            if (bccomp($impuestoTarifa, '0.00', 2) > 0) {
                FeLineaImpuesto::create([
                    'linea_detalle_id' => $feLinea->id,
                    'codigo' => '01',
                    'codigo_tarifa' => $this->resolverCodigoTarifaIva($impuestoTarifa),
                    'tarifa' => $impuestoTarifa,
                    'monto' => $lineaFe['impuesto_monto'],
                ]);
            }
        }

        FeMedioPago::create([
            'comprobante_id' => $comprobante->id,
            'tipo_medio_pago' => $codigoMedioPago,
            'total_medio_pago' => $totalVenta,
        ]);

        $venta->update([
            'clave_numerica_hacienda' => $clave,
            'consecutivo_hacienda' => $consecutivo,
            'estado_hacienda' => 'pendiente',
            'fecha_emision_hacienda' => $fechaEmision,
        ]);

        $certificado = $this->buscarCertificadoActivo($empresaId);

        return [
            'comprobante_id' => (int) $comprobante->id,
            'certificado_id' => $certificado !== null ? (int) $certificado->id : null,
        ];
    }

    /**
     * Emite Nota de Crédito electrónica tipo `03` de forma idempotente si existe comprobante original.
     *
     * @return array{nc_id: int|null, cert_id: int|null}
     */
    public function emitirNotaCreditoAnulacionSiCorresponde(Venta $venta, string $razon): array
    {
        $empresaId = (int) $venta->empresa_id;

        $comprobanteOriginal = ComprobanteElectronicoFe::withoutGlobalScopes()
            ->with(['lineasDetalle.impuestos', 'lineasDetalle.descuentos', 'mediosPago'])
            ->where('empresa_id', $empresaId)
            ->where('venta_id', $venta->id)
            ->whereIn('tipo_documento', ['01', '04', '02'])
            ->whereNull('deleted_at')
            ->lockForUpdate()
            ->first();

        if ($comprobanteOriginal === null) {
            return ['nc_id' => null, 'cert_id' => null];
        }

        $ncExistente = FeInformacionReferencia::where('numero', $comprobanteOriginal->clave)
            ->whereHas('comprobante', static function ($q) use ($empresaId): void {
                $q->withoutGlobalScopes()
                    ->where('empresa_id', $empresaId)
                    ->where('tipo_documento', '03')
                    ->whereNull('deleted_at');
            })
            ->exists();

        if ($ncExistente) {
            return ['nc_id' => null, 'cert_id' => null];
        }

        $notaCredito = $this->crearNotaCreditoAnulacion($venta, $comprobanteOriginal, $razon);
        $certificado = $this->buscarCertificadoActivo($empresaId);

        return [
            'nc_id' => (int) $notaCredito->id,
            'cert_id' => $certificado !== null ? (int) $certificado->id : null,
        ];
    }

    public function buscarCertificadoActivo(int $empresaId): ?FeCertificadoDigital
    {
        return FeCertificadoDigital::withoutGlobalScopes()
            ->where('empresa_id', $empresaId)
            ->where('activo', true)
            ->whereNull('deleted_at')
            ->where(static function ($q): void {
                $q->whereNull('fecha_vencimiento')
                    ->orWhere('fecha_vencimiento', '>', now());
            })
            ->orderByDesc('id')
            ->first();
    }

    private function crearNotaCreditoAnulacion(
        Venta $venta,
        ComprobanteElectronicoFe $original,
        string $razon,
    ): ComprobanteElectronicoFe {
        $empresaId = (int) $venta->empresa_id;
        /** @var Empresa $empresa */
        $empresa = Empresa::findOrFail($empresaId);
        $identificacionDgt = preg_replace('/\D/', '', (string) ($empresa->num_identificacion_dgt ?? '')) ?? '';
        if ($identificacionDgt === '') {
            throw new VentaException('La empresa no tiene identificación DGT configurada para emitir la Nota de Crédito.', 422);
        }

        $fechaEmision = Carbon::now();
        $consecutivoData = $this->consecutivoFeService->obtenerSiguiente($empresaId, [
            'tipo_comprobante' => '03',
            'sucursal_id' => $venta->sucursal_id,
            'auto_crear' => true,
        ]);
        $consecutivo = (string) $consecutivoData['consecutivo_completo'];
        $clave = (new ClaveNumericaGenerator())->generar($fechaEmision, $identificacionDgt, $consecutivo, '1');

        $notaCredito = ComprobanteElectronicoFe::withoutGlobalScopes()->forceCreate([
            'empresa_id' => $empresaId,
            'venta_id' => $venta->id,
            'tipo_documento' => '03',
            'clave' => $clave,
            'consecutivo' => $consecutivo,
            'fecha_emision' => $fechaEmision,
            'condicion_venta' => $original->condicion_venta ?? '01',
            'plazo_credito' => $original->plazo_credito,
            'medio_pago' => $original->medio_pago ?? '01',
            'receptor_nombre' => $original->receptor_nombre,
            'receptor_tipo_identificacion' => $original->receptor_tipo_identificacion,
            'receptor_numero_identificacion' => $original->receptor_numero_identificacion,
            'receptor_email' => $original->receptor_email,
            'moneda' => $original->moneda ?? 'CRC',
            'tipo_cambio' => $original->tipo_cambio ?? '1.00000',
            'total_servicios_gravados' => $original->total_servicios_gravados,
            'total_servicios_exentos' => $original->total_servicios_exentos,
            'total_mercancias_gravadas' => $original->total_mercancias_gravadas,
            'total_mercancias_exentas' => $original->total_mercancias_exentas,
            'total_gravado' => $original->total_gravado,
            'total_exento' => $original->total_exento,
            'total_venta' => $original->total_venta,
            'total_descuentos' => $original->total_descuentos,
            'total_venta_neta' => $original->total_venta_neta,
            'total_impuesto' => $original->total_impuesto,
            'total_comprobante' => $original->total_comprobante,
            'estado' => 'pendiente',
            'situacion' => '1',
        ]);

        foreach ($original->lineasDetalle as $lineaOrig) {
            $nuevaLinea = FeLineaDetalle::create([
                'comprobante_id' => $notaCredito->id,
                'numero_linea' => $lineaOrig->numero_linea,
                'codigo' => $lineaOrig->codigo,
                'codigo_cabys' => $lineaOrig->codigo_cabys,
                'cantidad' => $lineaOrig->cantidad,
                'unidad_medida' => $lineaOrig->unidad_medida,
                'detalle' => $lineaOrig->detalle,
                'precio_unitario' => $lineaOrig->precio_unitario,
                'monto_total' => $lineaOrig->monto_total,
                'monto_descuento' => $lineaOrig->monto_descuento,
                'naturaleza_descuento' => $lineaOrig->naturaleza_descuento,
                'subtotal' => $lineaOrig->subtotal,
                'impuesto_codigo' => $lineaOrig->impuesto_codigo,
                'impuesto_codigo_tarifa' => $lineaOrig->impuesto_codigo_tarifa,
                'impuesto_tarifa' => $lineaOrig->impuesto_tarifa,
                'impuesto_monto' => $lineaOrig->impuesto_monto,
                'monto_total_linea' => $lineaOrig->monto_total_linea,
            ]);

            foreach ($lineaOrig->impuestos as $imp) {
                FeLineaImpuesto::create([
                    'linea_detalle_id' => $nuevaLinea->id,
                    'codigo' => $imp->codigo,
                    'codigo_tarifa' => $imp->codigo_tarifa,
                    'tarifa' => $imp->tarifa,
                    'monto' => $imp->monto,
                ]);
            }
        }

        foreach ($original->mediosPago as $mp) {
            FeMedioPago::create([
                'comprobante_id' => $notaCredito->id,
                'tipo_medio_pago' => $mp->tipo_medio_pago,
                'total_medio_pago' => $mp->total_medio_pago,
            ]);
        }

        FeInformacionReferencia::create([
            'comprobante_id' => $notaCredito->id,
            'tipo_doc' => $original->tipo_documento,
            'numero' => $original->clave,
            'fecha_emision' => $original->fecha_emision,
            'codigo' => '01',
            'razon' => substr($razon, 0, 180),
        ]);

        return $notaCredito;
    }

    private function resolverMedioPagoDgt(?int $formaPagoId): string
    {
        if ($formaPagoId === null) {
            return '01';
        }

        $formaPago = FormaPago::find($formaPagoId);
        if ($formaPago === null) {
            return '01';
        }
        $codigo = trim((string) ($formaPago->codigo_dgt ?? '01'));

        return in_array($codigo, ['01', '02', '03', '04', '05', '06', '99'], true) ? $codigo : '01';
    }

    private function resolverCodigoTarifaIva(string $tarifa): string
    {
        return match ($tarifa) {
            '0.00' => '01',
            '1.00' => '02',
            '2.00' => '03',
            '4.00' => '04',
            '8.00' => '07',
            default => '08',
        };
    }
}
