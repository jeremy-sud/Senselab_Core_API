<?php

declare(strict_types=1);

namespace App\Services\Transport;

use App\Models\ComprobanteElectronicoFe;
use App\Models\DetalleVenta;
use App\Models\Empresa;
use App\Models\FeInformacionReferencia;
use App\Models\FeLineaDetalle;
use App\Models\TiqueteDetalle;
use App\Services\ConsecutivoFeService;
use App\Services\Hacienda\ClaveNumericaGenerator;

/**
 * Emisor de Notas de Crédito Electrónicas (tipo '03') por saldos a favor en cambios de viaje TIG (FASE 61.4).
 */
class TransportCreditNoteIssuer
{
    public function __construct(
        private readonly ConsecutivoFeService $consecutivoFeService,
        private readonly ClaveNumericaGenerator $claveNumericaGenerator,
    ) {
    }

    /**
     * Persiste una Nota de Crédito Electrónica real (ComprobanteElectronicoFe tipo '03')
     * junto con su línea de detalle y referencia al documento original.
     *
     * @param numeric-string $montoFavorStr
     * @return array<string, mixed>
     */
    public function emitirNotaCreditoElectronica(
        int $empresaId,
        TiqueteDetalle $ticketOriginal,
        TiqueteDetalle $nuevoTiquete,
        string $montoFavorStr,
        string $motivo,
    ): array {
        $fechaEmision = now();
        $empresa = Empresa::withoutGlobalScopes()->find($empresaId);
        $cedulaEmisorRaw = $empresa instanceof Empresa ? (string) ($empresa->num_identificacion_dgt ?? '') : '';
        $cedulaEmisorDigits = preg_replace('/\D/', '', $cedulaEmisorRaw) ?? '';
        $cedulaEmisor = $cedulaEmisorDigits !== '' ? substr($cedulaEmisorDigits, 0, 12) : '3101000001';

        $consecutivoData = $this->consecutivoFeService->obtenerSiguiente($empresaId, [
            'tipo_comprobante' => '03',
            'auto_crear' => true,
        ]);
        $consecutivoCompleto = (string) $consecutivoData['consecutivo_completo'];

        $clave = $this->claveNumericaGenerator->generar(
            $fechaEmision,
            $cedulaEmisor,
            $consecutivoCompleto,
            ClaveNumericaGenerator::SITUACION_NORMAL
        );

        $receptorDigits = preg_replace('/\D/', '', (string) ($ticketOriginal->identificacion_pasajero ?? '')) ?? '';
        $receptorNumId = $receptorDigits !== '' ? substr($receptorDigits, 0, 12) : null;
        $receptorTipoId = match (strlen($receptorDigits)) {
            9 => '01',
            10 => '02',
            11, 12 => '03',
            default => $receptorDigits !== '' ? '04' : null,
        };

        $ticketOriginal->loadMissing([
            'detalleVenta' => static fn ($q) => $q->withoutGlobalScopes(),
        ]);
        $detalleVenta = $ticketOriginal->detalleVenta;
        $ventaId = $detalleVenta instanceof DetalleVenta ? (int) $detalleVenta->venta_id : null;

        /** @var ComprobanteElectronicoFe|null $comprobanteOriginal */
        $comprobanteOriginal = $ventaId !== null
            ? ComprobanteElectronicoFe::withoutGlobalScopes()
                ->where('empresa_id', $empresaId)
                ->where('venta_id', $ventaId)
                ->whereIn('tipo_documento', ['01', '04'])
                ->latest('id')
                ->first()
            : null;

        /** @var ComprobanteElectronicoFe $notaCreditoFe */
        $notaCreditoFe = ComprobanteElectronicoFe::createForTenant($empresaId, [
            'venta_id' => $ventaId,
            'tipo_documento' => '03',
            'clave' => $clave,
            'consecutivo' => $consecutivoCompleto,
            'fecha_emision' => $fechaEmision,
            'receptor_tipo_identificacion' => $receptorTipoId,
            'receptor_numero_identificacion' => $receptorNumId,
            'receptor_nombre' => mb_substr((string) ($ticketOriginal->nombre_pasajero ?? 'Pasajero'), 0, 200),
            'moneda' => 'CRC',
            'tipo_cambio' => '1.00000',
            'total_servicios_exentos' => $montoFavorStr,
            'total_exento' => $montoFavorStr,
            'total_venta' => $montoFavorStr,
            'total_descuentos' => '0.00000',
            'total_venta_neta' => $montoFavorStr,
            'total_impuesto' => '0.00000',
            'total_comprobante' => $montoFavorStr,
            'condicion_venta' => '01',
            'medio_pago' => '01',
            'estado' => 'pendiente',
            'situacion' => ClaveNumericaGenerator::SITUACION_NORMAL,
            'metadata' => [
                'origen' => 'transport_change_trip',
                'tiquete_anterior_id' => $ticketOriginal->id,
                'tiquete_nuevo_id' => $nuevoTiquete->id,
                'codigo_boleto_anterior' => $ticketOriginal->codigo_boleto,
                'codigo_boleto_nuevo' => $nuevoTiquete->codigo_boleto,
                'motivo' => $motivo,
            ],
        ]);

        FeLineaDetalle::create([
            'comprobante_id' => $notaCreditoFe->id,
            'numero_linea' => 1,
            'codigo_tipo' => '04',
            'codigo' => '6411100000000',
            'detalle' => mb_substr(
                "Diferencia tarifaria a favor por cambio de viaje (boleto #{$ticketOriginal->codigo_boleto} -> #{$nuevoTiquete->codigo_boleto})",
                0,
                200
            ),
            'cantidad' => '1.00000',
            'unidad_medida' => 'Sp',
            'precio_unitario' => $montoFavorStr,
            'monto_total' => $montoFavorStr,
            'monto_descuento' => '0.00000',
            'subtotal' => $montoFavorStr,
            'base_imponible' => $montoFavorStr,
            'impuesto_tarifa' => '0.00',
            'impuesto_monto' => '0.00000',
            'monto_total_linea' => $montoFavorStr,
        ]);

        $refFecha = $comprobanteOriginal !== null
            ? $comprobanteOriginal->fecha_emision
            : ($ticketOriginal->creado_en ?? $fechaEmision);

        FeInformacionReferencia::create([
            'comprobante_id' => $notaCreditoFe->id,
            'tipo_doc' => $comprobanteOriginal !== null ? (string) $comprobanteOriginal->tipo_documento : '04',
            'numero' => $comprobanteOriginal !== null
                ? (string) $comprobanteOriginal->clave
                : mb_substr((string) ($ticketOriginal->codigo_boleto ?? $ticketOriginal->id), 0, 50),
            'fecha_emision' => $refFecha,
            'codigo' => '02',
            'razon' => mb_substr("Saldo a favor por cambio a tarifa menor ({$motivo})", 0, 180),
        ]);

        return [
            'comprobante_fe_id' => $notaCreditoFe->id,
            'tipo_documento' => '03',
            'clave' => $notaCreditoFe->clave,
            'consecutivo' => $notaCreditoFe->consecutivo,
            'numero_nota_credito' => $notaCreditoFe->consecutivo,
            'estado_fe' => $notaCreditoFe->estado,
            'monto_saldo_favor' => (float) $montoFavorStr,
            'moneda' => 'CRC',
            'vigencia_dias' => 90,
            'beneficiario' => $ticketOriginal->nombre_pasajero,
            'cedula' => $ticketOriginal->identificacion_pasajero,
            'mensaje' => 'Nota de Crédito Electrónica (tipo 03) registrada en Facturación Electrónica por diferencia tarifaria a favor del pasajero.',
        ];
    }
}
