<?php

declare(strict_types=1);

namespace App\Services;

use App\DTOs\API\ComprobanteElectronicoCreateDTO;
use App\Events\ComprobanteAceptadoEvent;
use App\Events\ComprobanteRechazadoEvent;
use App\Events\FacturaEmitidaEvent;
use App\Events\NotaCreditoEmitidaEvent;
use App\Models\OutboxEvent;
use App\Services\Outbox\OutboxService;
use App\Exceptions\HaciendaException;
use App\Jobs\Hacienda\EnviarComprobanteJob;
use App\Models\ComprobanteElectronicoFe;
use App\Models\FeLineaDetalle;
use App\Models\FeLineaImpuesto;
use App\Models\FeLineaDescuento;
use App\Models\FeMedioPago;
use App\Models\FeInformacionReferencia;
use App\Models\FeOtroCargo;
use App\Services\Hacienda\ClaveNumericaGenerator;
use App\Services\Hacienda\ComprobanteElectronicoQueryService;
use Carbon\Carbon;
use Illuminate\Contracts\Pagination\CursorPaginator;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Servicio para gestionar Comprobantes Electrónicos
 *
 * Encapsula la lógica de negocio para comprobantes electrónicos
 * Fecha de creación: 12 de febrero de 2026
 */
class ComprobanteElectronicoService
{
    /**
     * Crear un nuevo comprobante electrónico (simple)
     */
    public function crear(ComprobanteElectronicoCreateDTO $dto): ComprobanteElectronicoFe
    {
        return ComprobanteElectronicoFe::create($dto->toArray());
    }

    /**
     * Obtener comprobante por ID
     */
    public function obtener(int $comprobanteId): ?ComprobanteElectronicoFe
    {
        return ComprobanteElectronicoFe::find($comprobanteId);
    }

    /**
     * Listar comprobantes con paginación y filtros avanzados
     *
     * @param int $empresaId
     * @param array<string, mixed> $filtros
     * @param int $perPage
     * @return LengthAwarePaginator<int, ComprobanteElectronicoFe>
     */
    public function listarConFiltros(int $empresaId, array $filtros = [], int $perPage = 15): LengthAwarePaginator
    {
        return app(ComprobanteElectronicoQueryService::class)->listarConFiltros($empresaId, $filtros, $perPage);
    }

    /**
     * Listar comprobantes con paginación por cursor (`?pagination=cursor` — FASE 69.3).
     *
     * @param array<string, mixed> $filtros
     * @return CursorPaginator<int, ComprobanteElectronicoFe>
     */
    public function listarConFiltrosCursor(
        int $empresaId,
        array $filtros = [],
        int $perPage = 15,
        ?string $cursor = null
    ): CursorPaginator {
        return app(ComprobanteElectronicoQueryService::class)
            ->listarConFiltrosCursor($empresaId, $filtros, $perPage, $cursor);
    }

    /**
     * Listar comprobantes con paginación simple
     *
     * @return LengthAwarePaginator<int, ComprobanteElectronicoFe>
     */
    public function listar(int $perPage = 15): LengthAwarePaginator
    {
        return ComprobanteElectronicoFe::paginate($perPage);
    }

    /**
     * Comprobantes por venta
     */
    public function porVenta(int $ventaId): ?ComprobanteElectronicoFe
    {
        return ComprobanteElectronicoFe::where('venta_id', $ventaId)->first();
    }

    /**
     * Crear comprobante completo con líneas, impuestos, descuentos, medios de pago, etc.
     *
     * @param array<string, mixed> $datos
     * @param \App\Models\Empresa $empresa
     * @param int $certificadoId
     * @return ComprobanteElectronicoFe
     */
    public function almacenar(array $datos, \App\Models\Empresa $empresa, int $empresaId, int $certificadoId): ComprobanteElectronicoFe
    {
        return DB::transaction(function () use ($datos, $empresa, $empresaId, $certificadoId) {
            $fechaEmision = $datos['fecha_emision'] ?? Carbon::now();
            $generador = new ClaveNumericaGenerator();
            $clave = $generador->generar(
                $fechaEmision,
                $empresa->num_identificacion_dgt,
                $datos['consecutivo'],
                $datos['situacion'] ?? '1'
            );

            $comprobante = ComprobanteElectronicoFe::withoutGlobalScopes()->forceCreate([
                'empresa_id' => $empresaId,
                'tipo_documento' => $datos['tipo_documento'],
                'clave' => $clave,
                'consecutivo' => $datos['consecutivo'],
                'fecha_emision' => $fechaEmision,
                'condicion_venta' => $datos['condicion_venta'],
                'condicion_venta_otros' => $datos['condicion_venta_otros'] ?? null,
                'plazo_credito' => $datos['plazo_credito'] ?? null,
                'medio_pago' => $datos['medio_pago'],
                'situacion' => $datos['situacion'] ?? '1',
                'codigo_actividad_receptor' => $datos['codigo_actividad_receptor'] ?? null,
                'receptor_nombre' => $datos['receptor_nombre'] ?? null,
                'receptor_nombre_comercial' => $datos['receptor_nombre_comercial'] ?? null,
                'receptor_tipo_identificacion' => $datos['receptor_tipo_identificacion'] ?? null,
                'receptor_numero_identificacion' => $datos['receptor_numero_identificacion'] ?? null,
                'receptor_email' => $datos['receptor_email'] ?? null,
                'receptor_telefono_codigo_pais' => $datos['receptor_telefono_codigo_pais'] ?? null,
                'receptor_telefono_numero' => $datos['receptor_telefono_numero'] ?? null,
                'receptor_provincia' => $datos['receptor_provincia'] ?? null,
                'receptor_canton' => $datos['receptor_canton'] ?? null,
                'receptor_distrito' => $datos['receptor_distrito'] ?? null,
                'receptor_barrio' => $datos['receptor_barrio'] ?? null,
                'receptor_otras_senas' => $datos['receptor_otras_senas'] ?? null,
                'receptor_otras_senas_extranjero' => $datos['receptor_otras_senas_extranjero'] ?? null,
                'moneda' => $datos['moneda'] ?? $datos['codigo_moneda'] ?? 'CRC',
                'tipo_cambio' => $datos['tipo_cambio'] ?? 1.00000,
                'observaciones' => $datos['observaciones'] ?? null,
                'estado' => 'pendiente',
                'intentos_envio' => 0,
            ]);

            [$totalVentaBruta, $totalDescuentos, $totalImpuestos, $totalGravado, $totalExento] = $this->crearLineasDetalle($comprobante, $datos['lineas']);

            $totalVentaNeta = $totalVentaBruta - $totalDescuentos;
            $totalComprobante = $totalVentaNeta + $totalImpuestos;

            $comprobante->update([
                'total_venta' => $totalVentaBruta,
                'total_descuentos' => $totalDescuentos,
                'total_venta_neta' => $totalVentaNeta,
                'total_impuesto' => $totalImpuestos,
                'total_gravado' => $totalGravado,
                'total_exento' => $totalExento,
                'total_comprobante' => $totalComprobante,
            ]);

            $this->crearMediosPago($comprobante, $datos['medios_pago'] ?? []);
            $this->crearInformacionReferencia($comprobante, $datos['informacion_referencia'] ?? []);
            $totalOtrosCargos = $this->crearOtrosCargos($comprobante, $datos['otros_cargos'] ?? []);

            if ($totalOtrosCargos > 0) {
                $comprobante->update([
                    'total_otros_cargos' => $totalOtrosCargos,
                    'total_comprobante' => $totalComprobante + $totalOtrosCargos,
                ]);
            }

            DB::afterCommit(static function () use ($comprobante, $certificadoId, $empresaId): void {
                EnviarComprobanteJob::dispatch($comprobante->id, $certificadoId, $empresaId);
            });

            Log::info('Comprobante electrónico creado', [
                'comprobante_id' => $comprobante->id,
                'tipo_documento' => $comprobante->tipo_documento,
                'consecutivo' => $comprobante->consecutivo,
                'total' => $totalComprobante,
            ]);

            return $comprobante->load('lineasDetalle');
        });
    }

    /**
     * Anular comprobante creando nota crédito (idempotente bajo lockForUpdate, referencia por clave de 50 dígitos)
     *
     * @param ComprobanteElectronicoFe $comprobanteOriginal
     * @param string $razonAnulacion
     * @param int $certificadoId
     * @return ComprobanteElectronicoFe
     */
    public function anular(ComprobanteElectronicoFe $comprobanteOriginal, string $razonAnulacion, int $certificadoId): ComprobanteElectronicoFe
    {
        return DB::transaction(function () use ($comprobanteOriginal, $razonAnulacion, $certificadoId) {
            // Bloquear comprobante original para prevenir emisión concurrente de Notas de Crédito duplicadas
            $lockedOriginal = ComprobanteElectronicoFe::withoutGlobalScopes()
                ->where('id', $comprobanteOriginal->id)
                ->where('empresa_id', $comprobanteOriginal->empresa_id)
                ->lockForUpdate()
                ->firstOrFail();

            $lockedOriginal->loadMissing(['empresa', 'lineasDetalle.impuestos', 'lineasDetalle.descuentos']);

            $yaExisteNc = FeInformacionReferencia::query()
                ->where('numero', $lockedOriginal->clave)
                ->where('codigo', '01')
                ->whereHas('comprobante', function ($q) use ($lockedOriginal): void {
                    $q->withoutGlobalScopes()
                        ->where('empresa_id', $lockedOriginal->empresa_id)
                        ->where('tipo_documento', '03')
                        ->where('estado', '!=', 'rechazado');
                })
                ->exists();

            if ($yaExisteNc) {
                throw HaciendaException::comprobanteYaAnulado((int) $lockedOriginal->id);
            }

            $consecutivoData = app(ConsecutivoFeService::class)->obtenerSiguiente((int) $lockedOriginal->empresa_id, [
                'tipo_comprobante' => '03',
                'auto_crear' => true,
            ]);
            $consecutivo = (string) $consecutivoData['consecutivo_completo'];

            $fechaEmision = Carbon::now();
            $generador = new ClaveNumericaGenerator();
            $clave = $generador->generar(
                $fechaEmision,
                (string) ($lockedOriginal->empresa?->getAttribute('num_identificacion_dgt') ?? ''),
                $consecutivo,
                '1'
            );

            // Según XSD v4.4, InformacionReferencia.Numero debe contener la CLAVE de 50 dígitos del documento anulado
            $notaCredito = ComprobanteElectronicoFe::withoutGlobalScopes()->forceCreate([
                'empresa_id' => $lockedOriginal->empresa_id,
                'venta_id' => $lockedOriginal->venta_id,
                'tipo_documento' => '03',
                'clave' => $clave,
                'consecutivo' => $consecutivo,
                'fecha_emision' => $fechaEmision,
                'condicion_venta' => $lockedOriginal->condicion_venta,
                'condicion_venta_otros' => $lockedOriginal->condicion_venta_otros,
                'medio_pago' => $lockedOriginal->medio_pago,
                'receptor_nombre' => $lockedOriginal->receptor_nombre,
                'receptor_nombre_comercial' => $lockedOriginal->receptor_nombre_comercial,
                'receptor_tipo_identificacion' => $lockedOriginal->receptor_tipo_identificacion,
                'receptor_numero_identificacion' => $lockedOriginal->receptor_numero_identificacion,
                'receptor_email' => $lockedOriginal->receptor_email,
                'receptor_telefono_codigo_pais' => $lockedOriginal->receptor_telefono_codigo_pais,
                'receptor_telefono_numero' => $lockedOriginal->receptor_telefono_numero,
                'receptor_provincia' => $lockedOriginal->receptor_provincia,
                'receptor_canton' => $lockedOriginal->receptor_canton,
                'receptor_distrito' => $lockedOriginal->receptor_distrito,
                'receptor_barrio' => $lockedOriginal->receptor_barrio,
                'receptor_otras_senas' => $lockedOriginal->receptor_otras_senas,
                'receptor_otras_senas_extranjero' => $lockedOriginal->receptor_otras_senas_extranjero,
                'moneda' => $lockedOriginal->moneda,
                'tipo_cambio' => $lockedOriginal->tipo_cambio,
                'total_venta' => $lockedOriginal->total_venta,
                'total_descuentos' => $lockedOriginal->total_descuentos,
                'total_venta_neta' => $lockedOriginal->total_venta_neta,
                'total_impuesto' => $lockedOriginal->total_impuesto,
                'total_comprobante' => $lockedOriginal->total_comprobante,
                'total_gravado' => $lockedOriginal->total_gravado,
                'total_exento' => $lockedOriginal->total_exento,
                'estado' => 'pendiente',
                'metadata' => [
                    'documento_referencia' => [
                        'tipo_documento' => $lockedOriginal->tipo_documento,
                        'numero' => $lockedOriginal->clave,
                        'fecha_emision' => $lockedOriginal->fecha_emision->format('Y-m-d\TH:i:sP'),
                        'codigo' => '01',
                        'razon' => $razonAnulacion,
                    ],
                ],
            ]);

            FeInformacionReferencia::create([
                'comprobante_id' => $notaCredito->id,
                'tipo_doc' => $lockedOriginal->tipo_documento,
                'numero' => $lockedOriginal->clave,
                'fecha_emision' => $lockedOriginal->fecha_emision->format('Y-m-d\TH:i:sP'),
                'codigo' => '01',
                'razon' => $razonAnulacion,
            ]);

            $this->copiarLineasDetalle($lockedOriginal, $notaCredito);

            $empresaId = (int) $lockedOriginal->empresa_id;
            $ncPayload = ['comprobante_id' => $notaCredito->id, 'comprobante_original_id' => $lockedOriginal->id, 'clave' => $notaCredito->clave, 'razon' => $razonAnulacion];
            app(OutboxService::class)->record($empresaId, 'nota_credito.emitida', $ncPayload, 'comprobante_fe', $notaCredito->id, OutboxEvent::CHANNEL_WEBHOOK);
            DB::afterCommit(static function () use ($notaCredito, $certificadoId, $empresaId, $ncPayload): void {
                EnviarComprobanteJob::dispatch($notaCredito->id, $certificadoId, $empresaId);
                NotaCreditoEmitidaEvent::dispatch($empresaId, $ncPayload, true);
            });

            Log::info('Nota crédito creada para anulación', [
                'comprobante_original_id' => $lockedOriginal->id,
                'nota_credito_id' => $notaCredito->id,
                'clave_referencia' => $lockedOriginal->clave,
            ]);

            return $notaCredito->load('lineasDetalle');
        });
    }

    /**
     * Estadísticas de comprobantes por empresa y rango de fechas
     *
     * @return array<string, mixed>
     */
    public function estadisticas(int $empresaId, string|Carbon $fechaDesde, string|Carbon $fechaHasta): array
    {
        return [
            'total_comprobantes' => ComprobanteElectronicoFe::where('empresa_id', $empresaId)
                ->whereBetween('fecha_emision', [$fechaDesde, $fechaHasta])
                ->count(),

            'por_estado' => ComprobanteElectronicoFe::where('empresa_id', $empresaId)
                ->whereBetween('fecha_emision', [$fechaDesde, $fechaHasta])
                ->selectRaw('estado, COUNT(*) as total')
                ->groupBy('estado')
                ->get()
                ->pluck('total', 'estado'),

            'por_tipo' => ComprobanteElectronicoFe::where('empresa_id', $empresaId)
                ->whereBetween('fecha_emision', [$fechaDesde, $fechaHasta])
                ->selectRaw('tipo_documento, COUNT(*) as total')
                ->groupBy('tipo_documento')
                ->get()
                ->pluck('total', 'tipo_documento'),

            'total_ventas' => ComprobanteElectronicoFe::where('empresa_id', $empresaId)
                ->whereBetween('fecha_emision', [$fechaDesde, $fechaHasta])
                ->where('estado', 'aceptado')
                ->sum('total_comprobante'),
        ];
    }

    /**
     * Cambiar estado de comprobante
     */
    public function cambiarEstado(ComprobanteElectronicoFe $comprobante, string $nuevoEstado): ComprobanteElectronicoFe
    {
        $estadoAnterior = $comprobante->estado;
        $comprobante->estado = $nuevoEstado;
        $comprobante->save();
        $comprobante = $comprobante->fresh() ?? $comprobante;

        $estadosEmision = ['aceptado', 'emitido', 'enviado'];
        $payload = [
            'comprobante_id' => $comprobante->id,
            'clave' => $comprobante->clave,
            'clave_numerica' => $comprobante->clave,
            'tipo_documento' => $comprobante->tipo_documento,
            'tipo_comprobante' => $comprobante->tipo_documento,
            'estado' => $nuevoEstado,
            'venta_id' => $comprobante->venta_id,
        ];
        $empId = (int) $comprobante->empresa_id;
        if (in_array($nuevoEstado, $estadosEmision, true) && !in_array($estadoAnterior, $estadosEmision, true)) {
            app(OutboxService::class)->record($empId, 'factura.emitida', $payload, 'comprobante_fe', $comprobante->id, OutboxEvent::CHANNEL_WEBHOOK);
            FacturaEmitidaEvent::dispatch($empId, $payload, true);
        }
        if ($nuevoEstado === 'aceptado' && $estadoAnterior !== 'aceptado') {
            app(OutboxService::class)->record($empId, 'comprobante.aceptado', $payload, 'comprobante_fe', $comprobante->id, OutboxEvent::CHANNEL_WEBHOOK);
            ComprobanteAceptadoEvent::dispatch($empId, $payload, true);
        } elseif ($nuevoEstado === 'rechazado' && $estadoAnterior !== 'rechazado') {
            app(OutboxService::class)->record($empId, 'comprobante.rechazado', $payload, 'comprobante_fe', $comprobante->id, OutboxEvent::CHANNEL_WEBHOOK);
            ComprobanteRechazadoEvent::dispatch($empId, $payload, true);
        }

        return $comprobante;
    }

    /**
     * Validar clave numérica oficial de 50 dígitos (país 506 + fecha ddmmyy)
     */
    public function validarClaveNumerica(string $clave): bool
    {
        $resultado = (new ClaveNumericaGenerator())->validar($clave);

        return is_array($resultado) ? (bool) ($resultado['valido'] ?? false) : (bool) $resultado;
    }

    /**
     * Crear líneas de detalle con impuestos y descuentos
     *
     * @param ComprobanteElectronicoFe $comprobante
     * @param array<int, array<string, mixed>> $lineas
     * @return array{0: float, 1: float, 2: float, 3: float, 4: float} [totalVentaBruta, totalDescuentos, totalImpuestos, totalGravado, totalExento]
     */
    private function crearLineasDetalle(ComprobanteElectronicoFe $comprobante, array $lineas): array
    {
        $totalVentaBruta = 0;
        $totalDescuentos = 0;
        $totalImpuestos = 0;
        $totalGravado = 0;
        $totalExento = 0;

        foreach ($lineas as $linea) {
            $impuestoCodigo = null;
            $impuestoCodigoTarifa = null;
            $impuestoTarifa = 0;
            $impuestoMonto = 0;

            if (isset($linea['impuestos']) && is_array($linea['impuestos']) && count($linea['impuestos']) > 0) {
                $primerImpuesto = $linea['impuestos'][0];
                $impuestoCodigo = $primerImpuesto['codigo'] ?? null;
                $impuestoCodigoTarifa = $primerImpuesto['codigo_tarifa'] ?? null;
                $impuestoTarifa = $primerImpuesto['tarifa'] ?? null;
                $impuestoMonto = $primerImpuesto['monto'] ?? null;
            }

            $lineaDetalle = FeLineaDetalle::create([
                'comprobante_id' => $comprobante->id,
                'numero_linea' => $linea['numero_linea'],
                'codigo_tipo' => $linea['codigo_tipo'] ?? '04',
                'codigo' => $linea['codigo'] ?? null,
                'codigo_cabys' => $linea['codigo_cabys'] ?? null,
                'partida_arancelaria' => $linea['partida_arancelaria'] ?? null,
                'cantidad' => $linea['cantidad'],
                'unidad_medida' => $linea['unidad_medida'] ?? 'Sp',
                'unidad_medida_comercial' => $linea['unidad_medida_comercial'] ?? null,
                'detalle' => $linea['detalle'],
                'precio_unitario' => $linea['precio_unitario'],
                'monto_total' => $linea['monto_total'],
                'tipo_transaccion' => $linea['tipo_transaccion'] ?? null,
                'monto_descuento' => $linea['monto_descuento'] ?? 0,
                'naturaleza_descuento' => $linea['naturaleza_descuento'] ?? null,
                'codigo_descuento' => $linea['codigo_descuento'] ?? null,
                'codigo_descuento_otro' => $linea['codigo_descuento_otro'] ?? null,
                'subtotal' => $linea['subtotal'],
                'base_imponible' => $linea['base_imponible'] ?? $linea['subtotal'],
                'monto_total_linea' => $linea['monto_total_linea'],
                'numero_vin_serie' => $linea['numero_vin_serie'] ?? null,
                'registro_medicamento' => $linea['registro_medicamento'] ?? null,
                'forma_farmaceutica' => $linea['forma_farmaceutica'] ?? null,
                'iva_cobrado_fabrica' => $linea['iva_cobrado_fabrica'] ?? null,
                'impuesto_asumido_emisor_fabrica' => $linea['impuesto_asumido_emisor_fabrica'] ?? 0,
                'monto_exportacion' => $linea['monto_exportacion'] ?? null,
                'impuesto_codigo' => $impuestoCodigo,
                'impuesto_codigo_tarifa' => $impuestoCodigoTarifa,
                'impuesto_tarifa' => $impuestoTarifa,
                'impuesto_monto' => $impuestoMonto,
            ]);

            if (isset($linea['impuestos']) && is_array($linea['impuestos'])) {
                foreach ($linea['impuestos'] as $impuesto) {
                    FeLineaImpuesto::create([
                        'linea_detalle_id' => $lineaDetalle->id,
                        'codigo' => $impuesto['codigo'],
                        'codigo_impuesto_otro' => $impuesto['codigo_impuesto_otro'] ?? null,
                        'codigo_tarifa' => $impuesto['codigo_tarifa'] ?? null,
                        'codigo_tarifa_iva' => $impuesto['codigo_tarifa'] ?? null,
                        'tarifa' => $impuesto['tarifa'],
                        'factor_calculo_iva' => $impuesto['factor_calculo_iva'] ?? null,
                        'monto' => $impuesto['monto'],
                        'impuesto_asumido_emisor_fabrica' => $impuesto['impuesto_asumido_emisor_fabrica'] ?? null,
                        'monto_exportacion' => $impuesto['monto_exportacion'] ?? null,
                        'dato_especifico_codigo' => $impuesto['dato_especifico_codigo'] ?? null,
                        'dato_especifico_tipo_gravamen' => $impuesto['dato_especifico_tipo_gravamen'] ?? null,
                        'dato_especifico_unidad_medida' => $impuesto['dato_especifico_unidad_medida'] ?? null,
                        'dato_especifico_cantidad_base' => $impuesto['dato_especifico_cantidad_base'] ?? null,
                        'dato_especifico_monto_gravamen' => $impuesto['dato_especifico_monto_gravamen'] ?? null,
                        'exoneracion_tipo_documento' => $impuesto['exoneracion_tipo_documento'] ?? null,
                        'exoneracion_tipo_documento_otro' => $impuesto['exoneracion_tipo_documento_otro'] ?? null,
                        'exoneracion_numero_documento' => $impuesto['exoneracion_numero_documento'] ?? null,
                        'exoneracion_nombre_institucion' => $impuesto['exoneracion_nombre_institucion'] ?? null,
                        'exoneracion_nombre_institucion_otros' => $impuesto['exoneracion_nombre_institucion_otros'] ?? null,
                        'exoneracion_fecha_emision' => $impuesto['exoneracion_fecha_emision'] ?? null,
                        'exoneracion_porcentaje' => $impuesto['exoneracion_porcentaje_compra'] ?? null,
                        'exoneracion_monto' => $impuesto['exoneracion_monto_impuesto'] ?? null,
                    ]);
                }
            }

            if (isset($linea['descuentos']) && is_array($linea['descuentos'])) {
                foreach ($linea['descuentos'] as $orden => $descuento) {
                    FeLineaDescuento::create([
                        'linea_detalle_id' => $lineaDetalle->id,
                        'orden' => $orden + 1,
                        'monto_descuento' => $descuento['monto_descuento'],
                        'codigo_descuento' => $descuento['codigo_descuento'],
                        'codigo_descuento_otro' => $descuento['codigo_descuento_otro'] ?? null,
                        'naturaleza_descuento' => $descuento['naturaleza_descuento'] ?? null,
                    ]);
                }
            }

            if (isset($linea['impuestos'])) {
                foreach ($linea['impuestos'] as $impuesto) {
                    $totalImpuestos += $impuesto['monto'];
                }
            }

            $totalVentaBruta += $linea['monto_total'];
            $totalDescuentos += $linea['monto_descuento'] ?? 0;

            $subtotalLinea = ($linea['monto_total'] ?? 0) - ($linea['monto_descuento'] ?? 0);
            if (isset($linea['impuestos']) && is_array($linea['impuestos']) && count($linea['impuestos']) > 0) {
                $totalGravado += $subtotalLinea;
            } else {
                $totalExento += $subtotalLinea;
            }
        }

        return [$totalVentaBruta, $totalDescuentos, $totalImpuestos, $totalGravado, $totalExento];
    }

    /**
     * @param array<int, array<string, mixed>> $mediosPago
     */
    private function crearMediosPago(ComprobanteElectronicoFe $comprobante, array $mediosPago): void
    {
        foreach ($mediosPago as $medio) {
            FeMedioPago::create([
                'comprobante_id' => $comprobante->id,
                'tipo_medio_pago' => $medio['tipo_medio_pago'],
                'medio_pago_otros' => $medio['medio_pago_otros'] ?? null,
                'total_medio_pago' => $medio['total_medio_pago'],
            ]);
        }
    }

    /**
     * @param array<int, array<string, mixed>> $referencias
     */
    private function crearInformacionReferencia(ComprobanteElectronicoFe $comprobante, array $referencias): void
    {
        foreach ($referencias as $ref) {
            FeInformacionReferencia::create([
                'comprobante_id' => $comprobante->id,
                'tipo_doc' => $ref['tipo_doc'],
                'tipo_doc_otro' => $ref['tipo_doc_otro'] ?? null,
                'numero' => $ref['numero'],
                'fecha_emision' => $ref['fecha_emision'],
                'codigo' => $ref['codigo'],
                'codigo_referencia_otro' => $ref['codigo_referencia_otro'] ?? null,
                'razon' => $ref['razon'],
            ]);
        }
    }

    /**
     * @param array<int, array<string, mixed>> $cargos
     */
    private function crearOtrosCargos(ComprobanteElectronicoFe $comprobante, array $cargos): float
    {
        $totalOtrosCargos = 0;
        foreach ($cargos as $cargo) {
            FeOtroCargo::create([
                'comprobante_id' => $comprobante->id,
                'tipo_documento_oc' => $cargo['tipo_documento_oc'],
                'tercero_tipo_identificacion' => $cargo['tercero_tipo_identificacion'] ?? $cargo['tipo_identidad_tercero'] ?? null,
                'tercero_numero_identificacion' => $cargo['tercero_numero_identificacion'] ?? $cargo['numero_identidad_tercero'] ?? null,
                'nombre_tercero' => $cargo['nombre_tercero'] ?? null,
                'detalle' => $cargo['detalle'],
                'porcentaje_oc' => $cargo['porcentaje_oc'] ?? null,
                'monto_cargo' => $cargo['monto_cargo'],
            ]);
            $totalOtrosCargos += (float) $cargo['monto_cargo'];
        }
        return $totalOtrosCargos;
    }

    /**
     * Copiar líneas de detalle (con impuestos y descuentos) de un comprobante a otro
     */
    private function copiarLineasDetalle(ComprobanteElectronicoFe $origen, ComprobanteElectronicoFe $destino): void
    {
        foreach ($origen->lineasDetalle as $linea) {
            $nuevaLinea = FeLineaDetalle::create([
                'comprobante_id' => $destino->id,
                'numero_linea' => $linea->numero_linea,
                'codigo_tipo' => $linea->codigo_tipo,
                'codigo' => $linea->codigo,
                'codigo_cabys' => $linea->codigo_cabys,
                'partida_arancelaria' => $linea->partida_arancelaria,
                'cantidad' => $linea->cantidad,
                'unidad_medida' => $linea->unidad_medida,
                'unidad_medida_comercial' => $linea->unidad_medida_comercial,
                'detalle' => $linea->detalle,
                'precio_unitario' => $linea->precio_unitario,
                'monto_total' => $linea->monto_total,
                'tipo_transaccion' => $linea->tipo_transaccion,
                'monto_descuento' => $linea->monto_descuento,
                'naturaleza_descuento' => $linea->naturaleza_descuento,
                'codigo_descuento' => $linea->codigo_descuento,
                'subtotal' => $linea->subtotal,
                'base_imponible' => $linea->base_imponible,
                'impuesto_codigo' => $linea->impuesto_codigo,
                'impuesto_codigo_tarifa' => $linea->impuesto_codigo_tarifa,
                'impuesto_tarifa' => $linea->impuesto_tarifa,
                'impuesto_monto' => $linea->impuesto_monto,
                'monto_total_linea' => $linea->monto_total_linea,
            ]);

            if ($linea->relationLoaded('impuestos')) {
                foreach ($linea->impuestos as $impuesto) {
                    FeLineaImpuesto::create(array_merge(
                        $impuesto->only($impuesto->getFillable()),
                        ['linea_detalle_id' => $nuevaLinea->id]
                    ));
                }
            }

            if ($linea->relationLoaded('descuentos')) {
                foreach ($linea->descuentos as $descuento) {
                    FeLineaDescuento::create(array_merge(
                        $descuento->only($descuento->getFillable()),
                        ['linea_detalle_id' => $nuevaLinea->id]
                    ));
                }
            }
        }
    }

    /**
     * Validar una autorización de exoneración contra la API pública de Hacienda (/fe/ex)
     * para comprobantes electrónicos v4.4: verifica existencia, vigencia, cédula beneficiario y CAByS.
     *
     * @return array<string, mixed>
     */
    public function validarExoneracionParaComprobante(
        string $autorizacion,
        ?string $identificacionReceptor = null,
        ?string $codigoCabys = null,
        bool $forzarRefresco = false,
        ?CostaRicaPublicApiService $publicApi = null
    ): array {
        $api = $publicApi ?? app(CostaRicaPublicApiService::class);
        $consulta = $api->consultarExoneracion($autorizacion, $forzarRefresco);

        if (!($consulta['found'] ?? false) || !is_array($consulta['data'] ?? null)) {
            return [
                'valido' => false,
                'status' => (int) ($consulta['status'] ?? 404),
                'errores' => [(string) ($consulta['message'] ?? 'Exoneración no encontrada en Hacienda')],
                'exoneracion' => null,
            ];
        }

        $exoneracion = $consulta['data'];
        $errores = [];

        if (!($exoneracion['vigente'] ?? false)) {
            $errores[] = 'La autorización de exoneración se encuentra vencida (' . ($exoneracion['fecha_vencimiento'] ?? 'sin fecha') . ').';
        }

        if ($identificacionReceptor !== null && trim($identificacionReceptor) !== '') {
            $idReceptor = $api->normalizarIdentificacion($identificacionReceptor);
            $idBeneficiario = $api->normalizarIdentificacion((string) ($exoneracion['identificacion_beneficiario'] ?? ''));

            if ($idBeneficiario !== '' && $idReceptor !== $idBeneficiario) {
                $errores[] = "La exoneración pertenece a la identificación {$idBeneficiario}, no coincide con el receptor {$idReceptor}.";
            }
        }

        if ($codigoCabys !== null && trim($codigoCabys) !== '') {
            $cabysClean = $api->normalizarIdentificacion($codigoCabys);
            /** @var array<int, mixed> $cabysAutorizados */
            $cabysAutorizados = is_array($exoneracion['cabys_autorizados'] ?? null) ? $exoneracion['cabys_autorizados'] : [];
            if ($cabysAutorizados !== []) {
                $listaNormalizada = array_map(
                    static fn (mixed $c): string => is_array($c)
                        ? (string) ($c['codigo'] ?? '')
                        : (string) $c,
                    $cabysAutorizados
                );
                if (!in_array($cabysClean, $listaNormalizada, true)) {
                    $errores[] = "El código CAByS {$cabysClean} no está incluido en la autorización de exoneración.";
                }
            }
        }

        return [
            'valido' => $errores === [],
            'status' => 200,
            'errores' => $errores,
            'exoneracion' => $exoneracion,
            'fuente' => $consulta['fuente'] ?? 'Ministerio de Hacienda CR (/fe/ex)',
        ];
    }

    /**
     * Reinicia un comprobante en estado rechazado/error y despacha su reenvío a Hacienda.
     */
    public function reenviar(ComprobanteElectronicoFe $comprobante, int $certificadoId): ComprobanteElectronicoFe
    {
        $comprobante->update([
            'estado' => 'pendiente',
            'ultimo_error' => null,
        ]);

        \App\Jobs\Hacienda\EnviarComprobanteJob::dispatch(
            (int) $comprobante->id,
            $certificadoId,
            (int) $comprobante->empresa_id
        );

        return $comprobante;
    }
}
