<?php

declare(strict_types=1);

namespace App\Services;

use App\Exceptions\ContabilidadException;
use App\Models\ComprobanteElectronicoFe;
use App\Models\ComprobanteRecibidoElectronico;
use App\Models\DeclaracionTributaria;
use App\Models\OrdenCompra;
use App\Models\TipoCambioHistorial;
use App\Models\Venta;
use Carbon\Carbon;

/**
 * Motor de Reportes Fiscales para la Dirección General de Tributación (DGT — Costa Rica).
 *
 * Endurecido en FASE 49 (DOM-07):
 * - D-104 Débito Fiscal exclusivamente desde `ComprobanteElectronicoFe` aceptados por Hacienda,
 *   incluyendo Notas de Crédito ('03') sin clamp a 0.00 y buckets separados (gravado, exento,
 *   exonerado, no sujeto, exportación).
 * - D-104 Crédito Fiscal exclusivamente desde `ComprobanteRecibidoElectronico` aceptados
 *   (respetando `condicion_impuesto` y crédito parcial) y FEC ('08') aceptadas; se excluyen
 *   Órdenes de Compra por Ley 9635 Art. 16.
 * - Conversión estricta multicurrency a CRC vía `bcmul(..., tipo_cambio, 5)` y arrastre de
 *   `saldo_a_favor` del período previo.
 * - Protección de declaraciones ya `presentada`/`pagada`/`aceptada`/`enviada` (HTTP 409).
 * - D-151 excluyendo comprobantes electrónicos (Resolución DGT-R-071-2019), umbral ₡50,000 para
 *   servicios específicos (SP, A, M, I), sumas exactas `bcadd()` y neutralización anti-CSV injection.
 */
class TaxReportingService
{
    public const float D151_DEFAULT_THRESHOLD_CRC = 2500000.00;

    public const float D151_SERVICES_THRESHOLD_CRC = 50000.00;

    /** @var list<string> */
    private const D151_SERVICE_CODES = ['SP', 'A', 'M', 'I'];

    /** @var list<string> */
    private const DECLARACION_ESTADOS_BLOQUEADOS = ['presentada', 'pagada', 'aceptada', 'enviada'];

    /**
     * Genera la consolidación mensual D-104 (IVA Débito Fiscal vs IVA Crédito Fiscal).
     *
     * @return array<string, mixed>
     */
    public function generarD104(
        int $empresaId,
        int $anio,
        int $mes,
        bool $guardarBorrador = false,
        bool $incluirOrdenesCompra = false
    ): array {
        $inicio = Carbon::createFromDate($anio, $mes, 1)->startOfMonth();
        $fin = $inicio->copy()->endOfMonth();
        $periodoFiscal = sprintf('%04d-%02d', $anio, $mes);

        // 1. DÉBITO FISCAL — Exclusivamente desde ComprobanteElectronicoFe aceptados por Hacienda (streaming acotado vía chunkById)
        $ventasGravadasBase = '0.00';
        $ventasExentasBase = '0.00';
        $ventasExoneradasBase = '0.00';
        $ventasNoSujetasBase = '0.00';
        $ventasExportacionBase = '0.00';
        $debitoFiscalBruto = '0.00';
        $notasCreditoBase = '0.00';
        $notasCreditoIva = '0.00';
        $cantidadFacturas = 0;
        $cantidadNotasCredito = 0;

        /** @var array<string, array{tarifa: float, base_imponible: numeric-string, impuesto: numeric-string}> $desgloseTarifas */
        $desgloseTarifas = [];

        ComprobanteElectronicoFe::withoutGlobalScopes()
            ->with(['lineasDetalle.impuestos'])
            ->where('empresa_id', $empresaId)
            ->whereNull('deleted_at')
            ->where('estado', 'aceptado')
            ->whereIn('tipo_documento', ['01', '02', '03', '04', '09'])
            ->whereBetween('fecha_emision', [$inicio->copy()->startOfDay(), $fin->copy()->endOfDay()])
            ->orderBy('id')
            ->chunkById(500, function ($comprobantesEmitidos) use (
                $inicio,
                &$ventasGravadasBase,
                &$ventasExentasBase,
                &$ventasExoneradasBase,
                &$ventasNoSujetasBase,
                &$ventasExportacionBase,
                &$debitoFiscalBruto,
                &$notasCreditoBase,
                &$notasCreditoIva,
                &$cantidadFacturas,
                &$cantidadNotasCredito,
                &$desgloseTarifas
            ): void {
                foreach ($comprobantesEmitidos as $comp) {
                    $tipoDoc = (string) $comp->tipo_documento;
                    $esNotaCredito = $tipoDoc === '03';
                    $esExportacion = $tipoDoc === '09';
                    $signo = $esNotaCredito ? -1 : 1;

                    $rawFechaEmision = $comp->getRawOriginal('fecha_emision');
                    $fechaStr = $rawFechaEmision !== null ? Carbon::parse((string) $rawFechaEmision)->toDateString() : $inicio->toDateString();
                    $tc = $this->resolverTipoCambio((string) ($comp->moneda ?? 'CRC'), $comp->tipo_cambio, $fechaStr);

                    $gravado = $this->convertirACrc($comp->total_gravado, $tc);
                    $exento = $this->convertirACrc($comp->total_exento, $tc);
                    $exonerado = $this->convertirACrc($comp->total_exonerado, $tc);
                    $noSujeto = $this->convertirACrc($comp->total_no_sujeto, $tc);
                    $ventaNeta = $this->convertirACrc($comp->total_venta_neta, $tc);
                    $impuestoComp = $this->convertirACrc($comp->total_impuesto, $tc);

                    if ($esNotaCredito) {
                        $cantidadNotasCredito++;
                        $notasCreditoBase = bcadd($notasCreditoBase, $ventaNeta, 2);
                        $notasCreditoIva = bcadd($notasCreditoIva, $impuestoComp, 2);
                    } else {
                        $cantidadFacturas++;
                        if ($esExportacion) {
                            $ventasExportacionBase = bcadd($ventasExportacionBase, $ventaNeta, 2);
                        } else {
                            $sumaBuckets = bcadd(bcadd(bcadd($gravado, $exento, 2), $exonerado, 2), $noSujeto, 2);
                            if (bccomp($sumaBuckets, '0.00', 2) > 0) {
                                $ventasGravadasBase = bcadd($ventasGravadasBase, $gravado, 2);
                                $ventasExentasBase = bcadd($ventasExentasBase, $exento, 2);
                                $ventasExoneradasBase = bcadd($ventasExoneradasBase, $exonerado, 2);
                                $ventasNoSujetasBase = bcadd($ventasNoSujetasBase, $noSujeto, 2);
                            } elseif (bccomp($impuestoComp, '0.00', 2) > 0) {
                                $ventasGravadasBase = bcadd($ventasGravadasBase, $ventaNeta, 2);
                            } else {
                                $ventasExentasBase = bcadd($ventasExentasBase, $ventaNeta, 2);
                            }
                        }
                        $debitoFiscalBruto = bcadd($debitoFiscalBruto, $impuestoComp, 2);
                    }

                    // Desglose por tarifa desde líneas de detalle e impuestos v4.4
                    $lineas = $comp->lineasDetalle;
                    if ($lineas->isNotEmpty()) {
                        foreach ($lineas as $linea) {
                            $baseLinea = $this->convertirACrc($linea->subtotal, $tc);
                            $impuestosLinea = $linea->impuestos;

                            if ($impuestosLinea->isNotEmpty()) {
                                foreach ($impuestosLinea as $imp) {
                                    $tasa = round((float) ($imp->tarifa ?? 0), 2);
                                    $tasaKey = number_format($tasa, 2, '.', '');
                                    $montoImp = $this->convertirACrc($imp->monto, $tc);
                                    $montoExon = $this->convertirACrc($imp->exoneracion_monto ?? 0, $tc);
                                    $montoImpNeto = bcsub($montoImp, $montoExon, 2);
                                    if (bccomp($montoImpNeto, '0.00', 2) < 0) {
                                        $montoImpNeto = '0.00';
                                    }

                                    $this->acumularDesgloseTarifa($desgloseTarifas, $tasaKey, $tasa, $baseLinea, $montoImpNeto, $signo);
                                }
                            } else {
                                $montoImpLinea = $this->convertirACrc($linea->impuesto_monto ?? 0, $tc);
                                $tasa = round((float) ($linea->impuesto_tarifa ?? 0), 2);
                                $tasaKey = number_format($tasa, 2, '.', '');
                                $this->acumularDesgloseTarifa($desgloseTarifas, $tasaKey, $tasa, $baseLinea, $montoImpLinea, $signo);
                            }
                        }
                    } elseif (bccomp($ventaNeta, '0.00', 2) > 0 || bccomp($impuestoComp, '0.00', 2) > 0) {
                        $tasaInferida = bccomp($ventaNeta, '0.00', 2) > 0
                            ? (float) $this->bcRound(bcmul(bcdiv($impuestoComp, $ventaNeta, 6), '100', 4), 2)
                            : 0.0;
                        $tasaKey = number_format($tasaInferida, 2, '.', '');
                        $this->acumularDesgloseTarifa($desgloseTarifas, $tasaKey, $tasaInferida, $ventaNeta, $impuestoComp, $signo);
                    }
                }
            });

        // Sin clamp a 0.00: si las notas de crédito superan el débito bruto, el saldo negativo favorece al contribuyente
        $debitoFiscalNeto = bcsub($debitoFiscalBruto, $notasCreditoIva, 2);
        $baseBrutaVentas = bcadd(
            bcadd(bcadd(bcadd($ventasGravadasBase, $ventasExentasBase, 2), $ventasExoneradasBase, 2), $ventasNoSujetasBase, 2),
            $ventasExportacionBase,
            2
        );
        $baseImponibleNetaVentas = bcsub($baseBrutaVentas, $notasCreditoBase, 2);

        // 2. CRÉDITO FISCAL — Exclusivamente Comprobantes Recibidos aceptados y FEC ('08') aceptadas (chunkById)
        $creditoComprobantesBase = '0.00';
        $creditoComprobantesIva = '0.00';
        $ivaNoAcreditableGasto = '0.00';
        $cantidadComprobantes = 0;

        ComprobanteRecibidoElectronico::withoutGlobalScopes()
            ->where('empresa_id', $empresaId)
            ->where('eliminado', false)
            ->whereBetween('fecha_emision', [$inicio->toDateString(), $fin->toDateString()])
            ->where(static function ($q): void {
                $q->whereIn('mensaje_hacienda', ['Aceptado', 'Aceptado Parcial', 'aceptado'])
                    ->orWhereIn('estado_validacion', ['Aceptado', 'aceptado', 'Aprobado']);
            })
            ->orderBy('id')
            ->chunkById(500, function ($comprobantesRecibidos) use (
                $inicio,
                &$creditoComprobantesBase,
                &$creditoComprobantesIva,
                &$ivaNoAcreditableGasto,
                &$cantidadComprobantes
            ): void {
                foreach ($comprobantesRecibidos as $comp) {
                    $esNcRecibida = $this->esNotaCredito((string) ($comp->tipo_documento ?? ''));
                    $rawFechaEmision = $comp->getRawOriginal('fecha_emision');
                    $fechaStr = $rawFechaEmision !== null ? Carbon::parse((string) $rawFechaEmision)->toDateString() : $inicio->toDateString();
                    $tc = $this->resolverTipoCambio((string) ($comp->moneda ?? 'CRC'), $comp->tipo_cambio ?? '1.00000', $fechaStr);

                    $ivaTotalCrc = $this->convertirACrc($comp->monto_impuesto ?? 0, $tc);
                    $totalCrc = $this->convertirACrc($comp->monto_total ?? 0, $tc);
                    $baseCrc = bcsub($totalCrc, $ivaTotalCrc, 2);

                    $ivaAcreditableCrc = $this->calcularIvaAcreditableComprobanteRecibido($comp, $ivaTotalCrc, $tc);
                    $noAcreditable = bcsub($ivaTotalCrc, $ivaAcreditableCrc, 2);
                    if (bccomp($noAcreditable, '0.00', 2) > 0) {
                        $ivaNoAcreditableGasto = bcadd($ivaNoAcreditableGasto, $noAcreditable, 2);
                    }

                    if ($esNcRecibida) {
                        $creditoComprobantesBase = bcsub($creditoComprobantesBase, $baseCrc, 2);
                        $creditoComprobantesIva = bcsub($creditoComprobantesIva, $ivaAcreditableCrc, 2);
                    } else {
                        $creditoComprobantesBase = bcadd($creditoComprobantesBase, $baseCrc, 2);
                        $creditoComprobantesIva = bcadd($creditoComprobantesIva, $ivaAcreditableCrc, 2);
                    }
                    $cantidadComprobantes++;
                }
            });

        // Facturas Electrónicas de Compra (tipo 08) emitidas y aceptadas también respaldan crédito fiscal
        ComprobanteElectronicoFe::withoutGlobalScopes()
            ->where('empresa_id', $empresaId)
            ->whereNull('deleted_at')
            ->where('estado', 'aceptado')
            ->where('tipo_documento', '08')
            ->whereBetween('fecha_emision', [$inicio->copy()->startOfDay(), $fin->copy()->endOfDay()])
            ->orderBy('id')
            ->chunkById(500, function ($facturasCompraFe) use (
                $inicio,
                &$creditoComprobantesBase,
                &$creditoComprobantesIva,
                &$cantidadComprobantes
            ): void {
                foreach ($facturasCompraFe as $fec) {
                    $rawFechaFec = $fec->getRawOriginal('fecha_emision');
                    $fechaStr = $rawFechaFec !== null ? Carbon::parse((string) $rawFechaFec)->toDateString() : $inicio->toDateString();
                    $tc = $this->resolverTipoCambio((string) ($fec->moneda ?? 'CRC'), $fec->tipo_cambio, $fechaStr);
                    $creditoComprobantesBase = bcadd($creditoComprobantesBase, $this->convertirACrc($fec->total_venta_neta, $tc), 2);
                    $creditoComprobantesIva = bcadd($creditoComprobantesIva, $this->convertirACrc($fec->total_impuesto, $tc), 2);
                    $cantidadComprobantes++;
                }
            });

        $creditoFiscalTotal = bccomp($creditoComprobantesIva, '0.00', 2) < 0 ? '0.00' : $creditoComprobantesIva;
        $baseComprasTotal = $creditoComprobantesBase;

        // 3. ARRASTRE DE SALDO A FAVOR DEL PERÍODO PREVIO Y LIQUIDACIÓN FINAL D-104
        $periodoAnterior = $inicio->copy()->subMonthNoOverflow()->format('Y-m');
        $declaracionPrevia = DeclaracionTributaria::withoutGlobalScopes()
            ->where('empresa_id', $empresaId)
            ->where('tipo_declaracion', 'D104')
            ->where('periodo_fiscal', $periodoAnterior)
            ->where('eliminado', false)
            ->orderByDesc('id')
            ->first();

        $saldoAFavorAnterior = $declaracionPrevia !== null
            ? $this->normalizarDecimal($declaracionPrevia->monto_a_favor ?? 0)
            : '0.00';

        $diferenciaSinArrastre = bcsub($debitoFiscalNeto, $creditoFiscalTotal, 2);
        $diferencia = bcsub($diferenciaSinArrastre, $saldoAFavorAnterior, 2);

        $montoAPagar = bccomp($diferencia, '0.00', 2) > 0 ? $diferencia : '0.00';
        $saldoAFavor = bccomp($diferencia, '0.00', 2) < 0 ? ltrim($diferencia, '-') : '0.00';

        // Formatear desglose por tarifas
        ksort($desgloseTarifas);
        $tarifasResumen = array_values(array_map(static function (array $row): array {
            return [
                'tarifa_porcentaje' => $row['tarifa'],
                'base_imponible' => (float) $row['base_imponible'],
                'impuesto_generado' => (float) $row['impuesto'],
            ];
        }, $desgloseTarifas));

        // 4. Persistencia opcional de borrador en declaraciones_tributarias (bloquea si ya está presentada/pagada)
        $declaracionId = null;
        if ($guardarBorrador) {
            $existingDeclaracion = DeclaracionTributaria::withoutGlobalScopes()
                ->where('empresa_id', $empresaId)
                ->where('tipo_declaracion', 'D104')
                ->where('periodo_fiscal', $periodoFiscal)
                ->where('eliminado', false)
                ->first();

            if ($existingDeclaracion !== null) {
                $estadoActual = strtolower(trim((string) ($existingDeclaracion->estado ?? '')));
                if (in_array($estadoActual, self::DECLARACION_ESTADOS_BLOQUEADOS, true)) {
                    throw new ContabilidadException(
                        "La declaración D-104 del período {$periodoFiscal} ya se encuentra en estado '{$existingDeclaracion->estado}' y no puede sobrescribirse como borrador.",
                        409
                    );
                }
            }

            $declaracionPayload = [
                'fecha_inicio_periodo' => $inicio->toDateString(),
                'fecha_fin_periodo' => $fin->toDateString(),
                'monto_base_imponible' => $baseImponibleNetaVentas,
                'monto_impuesto' => $debitoFiscalNeto,
                'monto_debitos' => $debitoFiscalNeto,
                'monto_creditos' => $creditoFiscalTotal,
                'monto_a_pagar' => $montoAPagar,
                'monto_a_favor' => $saldoAFavor,
                'estado' => 'borrador',
                'notas' => "Consolidado automáticamente por TaxReportingService (D-104 {$periodoFiscal})",
                'eliminado' => false,
            ];

            if ($existingDeclaracion !== null) {
                $existingDeclaracion->update($declaracionPayload);
                $declaracion = $existingDeclaracion;
            } else {
                $declaracion = DeclaracionTributaria::withoutGlobalScopes()->forceCreate(array_merge($declaracionPayload, [
                    'empresa_id' => $empresaId,
                    'tipo_declaracion' => 'D104',
                    'periodo_fiscal' => $periodoFiscal,
                ]));
            }
            $declaracionId = $declaracion->id;
        }

        return [
            'formulario' => 'D-104',
            'descripcion' => 'Declaración Jurada del Impuesto al Valor Agregado (IVA — DGT Costa Rica)',
            'empresa_id' => $empresaId,
            'periodo_fiscal' => $periodoFiscal,
            'fecha_inicio' => $inicio->toDateString(),
            'fecha_fin' => $fin->toDateString(),
            'fecha_limite_presentacion' => $fin->copy()->addMonthNoOverflow()->day(15)->toDateString(),
            'debito_fiscal' => [
                'ventas_gravadas_base' => (float) $ventasGravadasBase,
                'ventas_exentas_base' => (float) $ventasExentasBase,
                'ventas_exoneradas_base' => (float) $ventasExoneradasBase,
                'ventas_no_sujetas_base' => (float) $ventasNoSujetasBase,
                'ventas_exportacion_base' => (float) $ventasExportacionBase,
                'notas_credito_base' => (float) $notasCreditoBase,
                'base_imponible_neta' => (float) $baseImponibleNetaVentas,
                'iva_bruto' => (float) $debitoFiscalBruto,
                'iva_notas_credito' => (float) $notasCreditoIva,
                'iva_debito_neto' => (float) $debitoFiscalNeto,
                'cantidad_facturas' => $cantidadFacturas,
                'cantidad_notas_credito' => $cantidadNotasCredito,
                'desglose_por_tarifa' => $tarifasResumen,
            ],
            'credito_fiscal' => [
                'base_compras_total' => (float) $baseComprasTotal,
                'iva_credito_total' => (float) $creditoFiscalTotal,
                'iva_no_acreditable_gasto' => (float) $ivaNoAcreditableGasto,
                'fuentes' => [
                    'comprobantes_recibidos_fe' => [
                        'cantidad' => $cantidadComprobantes,
                        'base' => (float) $creditoComprobantesBase,
                        'iva' => (float) $creditoComprobantesIva,
                    ],
                    'ordenes_compra_b2b' => [
                        'incluido' => false,
                        'solicitado' => $incluirOrdenesCompra,
                        'cantidad' => 0,
                        'base' => 0.0,
                        'iva' => 0.0,
                        'nota' => 'Excluido conforme Ley 9635 Art. 16: las órdenes de compra no generan crédito fiscal IVA.',
                    ],
                ],
            ],
            'liquidacion' => [
                'iva_debito_fiscal' => (float) $debitoFiscalNeto,
                'iva_credito_fiscal' => (float) $creditoFiscalTotal,
                'saldo_a_favor_anterior' => (float) $saldoAFavorAnterior,
                'monto_a_pagar' => (float) $montoAPagar,
                'saldo_a_favor' => (float) $saldoAFavor,
            ],
            'declaracion_borrador_id' => $declaracionId,
        ];
    }

    /**
     * Genera la Declaración Anual D-151 (Resolución DGT-R-071-2019).
     *
     * Excluye operaciones ya respaldadas por comprobantes electrónicos aceptados ante Hacienda.
     * Aplica umbral ₡2,500,000 a V/C y ₡50,000 a servicios específicos (SP, A, M, I).
     *
     * @param list<array{codigo_operacion: string, tipo_identificacion: string, numero_identificacion: string, nombre: string, monto_neto: string|float|int, monto_impuesto?: string|float|int, monto_total?: string|float|int}> $operacionesEspecificas
     * @return array<string, mixed>
     */
    public function generarD151(
        int $empresaId,
        int $anio,
        float $umbralColones = self::D151_DEFAULT_THRESHOLD_CRC,
        array $operacionesEspecificas = []
    ): array {
        $inicio = Carbon::createFromDate($anio, 1, 1)->startOfYear()->toDateString();
        $fin = Carbon::createFromDate($anio, 12, 31)->endOfYear()->toDateString();
        $umbralGeneralStr = number_format($umbralColones, 2, '.', '');
        $umbralServiciosStr = number_format(self::D151_SERVICES_THRESHOLD_CRC, 2, '.', '');

        // 1. VENTAS NO ELECTRÓNICAS POR CLIENTE (Código operación DGT: 'V')
        // Per DGT-R-071-2019: excluir ventas que cuenten con comprobante electrónico aceptado ante Hacienda
        /** @var array<string, array{codigo_operacion: string, tipo_identificacion: string, numero_identificacion: string, nombre: string, cantidad_documentos: int, monto_neto: numeric-string, monto_impuesto: numeric-string, monto_total: numeric-string}> $clientesAgg */
        $clientesAgg = [];

        Venta::withoutGlobalScopes()
            ->with(['cliente'])
            ->where('empresa_id', $empresaId)
            ->where('eliminado', false)
            ->whereBetween('fecha_venta', [$inicio, $fin])
            ->whereNotIn('estado_venta', ['Anulada', 'anulada', 'Cancelada', 'cancelada'])
            ->whereNotNull('cliente_id')
            ->whereDoesntHave('comprobantesElectronicos', static function ($q): void {
                $q->where('estado', 'aceptado');
            })
            ->where(static function ($q): void {
                $q->whereNull('clave_numerica_hacienda')
                    ->orWhere('clave_numerica_hacienda', '')
                    ->orWhereRaw('LOWER(COALESCE(estado_hacienda, \'\')) != ?', ['aceptado']);
            })
            ->orderBy('id')
            ->chunkById(500, function ($ventas) use ($inicio, &$clientesAgg): void {
                foreach ($ventas as $venta) {
                    $cliente = $venta->cliente;
                    if (! $cliente) {
                        continue;
                    }

                    $identificacion = trim((string) ($cliente->numero_identificacion ?? ''));
                    $key = $identificacion !== '' ? ('C:' . $identificacion) : ('CID:' . $cliente->id);

                    if (! isset($clientesAgg[$key])) {
                        $clientesAgg[$key] = [
                            'codigo_operacion' => 'V',
                            'tipo_identificacion' => (string) ($cliente->tipo_identificacion ?? '01'),
                            'numero_identificacion' => $identificacion !== '' ? $identificacion : (string) $cliente->id,
                            'nombre' => trim(((string) $cliente->nombre) . ' ' . ((string) ($cliente->apellidos ?? ''))),
                            'cantidad_documentos' => 0,
                            'monto_neto' => '0.00',
                            'monto_impuesto' => '0.00',
                            'monto_total' => '0.00',
                        ];
                    }

                    $esNc = $this->esNotaCredito((string) ($venta->tipo_comprobante ?? ''));
                    $rawFechaVenta = $venta->getRawOriginal('fecha_venta');
                    $fechaStr = $rawFechaVenta !== null ? Carbon::parse((string) $rawFechaVenta)->toDateString() : $inicio;
                    $tc = $this->resolverTipoCambio((string) ($venta->moneda ?? 'CRC'), '1.00000', $fechaStr);

                    $neto = $this->convertirACrc($venta->subtotal_neto_total ?? $venta->subtotal_bruto_total ?? 0, $tc);
                    $iva = $this->convertirACrc($venta->monto_impuesto_total ?? 0, $tc);
                    $total = $this->convertirACrc($venta->monto_total_venta ?? 0, $tc);

                    $clientesAgg[$key]['cantidad_documentos']++;
                    $clientesAgg[$key]['monto_neto'] = $esNc
                        ? bcsub($clientesAgg[$key]['monto_neto'], $neto, 2)
                        : bcadd($clientesAgg[$key]['monto_neto'], $neto, 2);
                    $clientesAgg[$key]['monto_impuesto'] = $esNc
                        ? bcsub($clientesAgg[$key]['monto_impuesto'], $iva, 2)
                        : bcadd($clientesAgg[$key]['monto_impuesto'], $iva, 2);
                    $clientesAgg[$key]['monto_total'] = $esNc
                        ? bcsub($clientesAgg[$key]['monto_total'], $total, 2)
                        : bcadd($clientesAgg[$key]['monto_total'], $total, 2);
                }
            });

        // 2. COMPRAS NO ELECTRÓNICAS POR PROVEEDOR (Código operación DGT: 'C')
        // Per DGT-R-071-2019: ComprobanteRecibidoElectronico se excluye de D-151 al estar ya reportado vía FE
        /** @var array<string, array{codigo_operacion: string, tipo_identificacion: string, numero_identificacion: string, nombre: string, cantidad_documentos: int, monto_neto: numeric-string, monto_impuesto: numeric-string, monto_total: numeric-string}> $proveedoresAgg */
        $proveedoresAgg = [];

        OrdenCompra::withoutGlobalScopes()
            ->with(['proveedor'])
            ->where('empresa_id', $empresaId)
            ->where('eliminado', false)
            ->whereBetween('fecha_orden', [$inicio, $fin])
            ->whereIn('estado', ['recibida_completa', 'recibida_parcial', 'recibida'])
            ->orderBy('id')
            ->chunkById(500, function ($ordenes) use ($inicio, &$proveedoresAgg): void {
                foreach ($ordenes as $orden) {
                    $prov = $orden->proveedor;
                    if (! $prov) {
                        continue;
                    }
                    $cedula = trim((string) ($prov->numero_identificacion ?? ''));
                    $key = 'P:' . ($cedula !== '' ? $cedula : ('PID-' . $prov->id));

                    if (! isset($proveedoresAgg[$key])) {
                        $proveedoresAgg[$key] = [
                            'codigo_operacion' => 'C',
                            'tipo_identificacion' => (string) ($prov->tipo_identificacion ?? '02'),
                            'numero_identificacion' => $cedula !== '' ? $cedula : (string) $prov->id,
                            'nombre' => (string) $prov->nombre,
                            'cantidad_documentos' => 0,
                            'monto_neto' => '0.00',
                            'monto_impuesto' => '0.00',
                            'monto_total' => '0.00',
                        ];
                    }

                    $rawFechaOrden = $orden->getRawOriginal('fecha_orden');
                    $fechaStr = $rawFechaOrden !== null ? Carbon::parse((string) $rawFechaOrden)->toDateString() : $inicio;
                    $tc = $this->resolverTipoCambio((string) ($orden->moneda ?? 'CRC'), '1.00000', $fechaStr);

                    $proveedoresAgg[$key]['cantidad_documentos']++;
                    $proveedoresAgg[$key]['monto_neto'] = bcadd($proveedoresAgg[$key]['monto_neto'], $this->convertirACrc($orden->subtotal, $tc), 2);
                    $proveedoresAgg[$key]['monto_impuesto'] = bcadd($proveedoresAgg[$key]['monto_impuesto'], $this->convertirACrc($orden->impuesto_total, $tc), 2);
                    $proveedoresAgg[$key]['monto_total'] = bcadd($proveedoresAgg[$key]['monto_total'], $this->convertirACrc($orden->total_orden, $tc), 2);
                }
            });

        // 3. SERVICIOS ESPECÍFICOS (SP, A, M, I — Umbral legal ₡50,000)
        /** @var array<string, array{codigo_operacion: string, tipo_identificacion: string, numero_identificacion: string, nombre: string, cantidad_documentos: int, monto_neto: numeric-string, monto_impuesto: numeric-string, monto_total: numeric-string}> $serviciosAgg */
        $serviciosAgg = [];
        foreach ($operacionesEspecificas as $op) {
            $codigoOp = strtoupper(trim($op['codigo_operacion']));
            $cedula = trim($op['numero_identificacion']);
            $key = $codigoOp . ':' . $cedula;

            if (! isset($serviciosAgg[$key])) {
                $serviciosAgg[$key] = [
                    'codigo_operacion' => $codigoOp,
                    'tipo_identificacion' => $op['tipo_identificacion'],
                    'numero_identificacion' => $cedula,
                    'nombre' => trim($op['nombre']),
                    'cantidad_documentos' => 0,
                    'monto_neto' => '0.00',
                    'monto_impuesto' => '0.00',
                    'monto_total' => '0.00',
                ];
            }

            $neto = $this->normalizarDecimal($op['monto_neto']);
            $iva = $this->normalizarDecimal($op['monto_impuesto'] ?? 0);
            $total = isset($op['monto_total']) ? $this->normalizarDecimal($op['monto_total']) : bcadd($neto, $iva, 2);

            $serviciosAgg[$key]['cantidad_documentos']++;
            $serviciosAgg[$key]['monto_neto'] = bcadd($serviciosAgg[$key]['monto_neto'], $neto, 2);
            $serviciosAgg[$key]['monto_impuesto'] = bcadd($serviciosAgg[$key]['monto_impuesto'], $iva, 2);
            $serviciosAgg[$key]['monto_total'] = bcadd($serviciosAgg[$key]['monto_total'], $total, 2);
        }

        // 4. Filtrar por umbral DGT según código de operación (₡2,500,000 para V/C; ₡50,000 para SP/A/M/I)
        $clientesReportables = $this->filtrarYOrdenarTerceros($clientesAgg, $umbralGeneralStr, $umbralServiciosStr);
        $proveedoresReportables = $this->filtrarYOrdenarTerceros($proveedoresAgg, $umbralGeneralStr, $umbralServiciosStr);
        $serviciosReportables = $this->filtrarYOrdenarTerceros($serviciosAgg, $umbralGeneralStr, $umbralServiciosStr);

        $totalVentasReportables = '0.00';
        foreach ($clientesReportables as $row) {
            $totalVentasReportables = bcadd($totalVentasReportables, $this->normalizarDecimal($row['monto_neto']), 2);
        }

        $totalComprasReportables = '0.00';
        foreach ($proveedoresReportables as $row) {
            $totalComprasReportables = bcadd($totalComprasReportables, $this->normalizarDecimal($row['monto_neto']), 2);
        }

        $totalServiciosReportables = '0.00';
        foreach ($serviciosReportables as $row) {
            $totalServiciosReportables = bcadd($totalServiciosReportables, $this->normalizarDecimal($row['monto_neto']), 2);
        }

        return [
            'formulario' => 'D-151',
            'descripcion' => 'Declaración Anual de Clientes, Proveedores y Gastos Específicos (DGT Costa Rica — DGT-R-071-2019)',
            'empresa_id' => $empresaId,
            'periodo_fiscal' => (string) $anio,
            'fecha_inicio' => $inicio,
            'fecha_fin' => $fin,
            'umbral_colones' => $umbralColones,
            'umbral_servicios_colones' => self::D151_SERVICES_THRESHOLD_CRC,
            'resumen' => [
                'clientes_reportables' => count($clientesReportables),
                'proveedores_reportables' => count($proveedoresReportables),
                'servicios_reportables' => count($serviciosReportables),
                'total_terceros_reportables' => count($clientesReportables) + count($proveedoresReportables) + count($serviciosReportables),
                'monto_ventas_reportables' => (float) $totalVentasReportables,
                'monto_compras_reportables' => (float) $totalComprasReportables,
                'monto_servicios_reportables' => (float) $totalServiciosReportables,
            ],
            'clientes' => $clientesReportables,
            'proveedores' => $proveedoresReportables,
            'servicios_especificos' => $serviciosReportables,
        ];
    }

    /**
     * Convierte un reporte D-151 en CSV listo para exportación contable / DGT con
     * neutralización estricta contra inyección de fórmulas Excel/Calc (=, +, -, @, \t, \r).
     *
     * @param array<string, mixed> $reporteD151
     */
    public function exportarD151Csv(array $reporteD151): string
    {
        $handle = fopen('php://temp', 'r+');
        if ($handle === false) {
            return '';
        }

        fputcsv($handle, [
            'codigo_operacion',
            'tipo_identificacion',
            'numero_identificacion',
            'nombre',
            'cantidad_documentos',
            'monto_neto',
            'monto_impuesto',
            'monto_total',
        ]);

        $clientes = is_array($reporteD151['clientes'] ?? null) ? $reporteD151['clientes'] : [];
        $proveedores = is_array($reporteD151['proveedores'] ?? null) ? $reporteD151['proveedores'] : [];
        $servicios = is_array($reporteD151['servicios_especificos'] ?? null) ? $reporteD151['servicios_especificos'] : [];

        foreach (array_merge($clientes, $proveedores, $servicios) as $row) {
            fputcsv($handle, [
                $this->sanitizeCsvCell((string) ($row['codigo_operacion'] ?? '')),
                $this->sanitizeCsvCell((string) ($row['tipo_identificacion'] ?? '')),
                $this->sanitizeCsvCell((string) ($row['numero_identificacion'] ?? '')),
                $this->sanitizeCsvCell((string) ($row['nombre'] ?? '')),
                (int) ($row['cantidad_documentos'] ?? 0),
                $this->normalizarDecimal($row['monto_neto'] ?? 0),
                $this->normalizarDecimal($row['monto_impuesto'] ?? 0),
                $this->normalizarDecimal($row['monto_total'] ?? 0),
            ]);
        }

        rewind($handle);
        $csv = stream_get_contents($handle);
        fclose($handle);

        return is_string($csv) ? $csv : '';
    }

    /**
     * Genera el tablero tributario anual consolidado (12 meses D-104 + resumen D-151).
     *
     * @return array<string, mixed>
     */
    public function resumenAnualTributario(int $empresaId, int $anio): array
    {
        // FASE 57 (PERF-09): Barrido anual único vía chunkById(500) en lugar de 36+ escaneos mensuales
        $inicioAnio = Carbon::createFromDate($anio, 1, 1)->startOfDay();
        $finAnio = Carbon::createFromDate($anio, 12, 31)->endOfDay();

        /** @var array<int, array{debito_bruto: numeric-string, nc_iva: numeric-string, credito_iva: numeric-string}> $buckets */
        $buckets = [];
        for ($m = 1; $m <= 12; $m++) {
            $buckets[$m] = [
                'debito_bruto' => '0.00',
                'nc_iva' => '0.00',
                'credito_iva' => '0.00',
            ];
        }

        // 1. Comprobantes electrónicos emitidos (01, 02, 03, 04, 08, 09) del año en 1 solo barrido acotado
        ComprobanteElectronicoFe::withoutGlobalScopes()
            ->where('empresa_id', $empresaId)
            ->whereNull('deleted_at')
            ->where('estado', 'aceptado')
            ->whereIn('tipo_documento', ['01', '02', '03', '04', '08', '09'])
            ->whereBetween('fecha_emision', [$inicioAnio, $finAnio])
            ->select(['id', 'tipo_documento', 'fecha_emision', 'moneda', 'tipo_cambio', 'total_impuesto'])
            ->orderBy('id')
            ->chunkById(500, function ($comprobantes) use (&$buckets, $anio): void {
                foreach ($comprobantes as $comp) {
                    $rawFecha = $comp->getRawOriginal('fecha_emision');
                    $fecha = $rawFecha !== null ? Carbon::parse((string) $rawFecha) : Carbon::createFromDate($anio, 1, 1);
                    $mes = (int) $fecha->month;
                    if (! isset($buckets[$mes])) {
                        continue;
                    }

                    $tc = $this->resolverTipoCambio((string) ($comp->moneda ?? 'CRC'), $comp->tipo_cambio, $fecha->toDateString());
                    $ivaCrc = $this->convertirACrc($comp->total_impuesto, $tc);
                    $tipoDoc = (string) $comp->tipo_documento;

                    if ($tipoDoc === '03') {
                        $buckets[$mes]['nc_iva'] = bcadd($buckets[$mes]['nc_iva'], $ivaCrc, 2);
                    } elseif ($tipoDoc === '08') {
                        $buckets[$mes]['credito_iva'] = bcadd($buckets[$mes]['credito_iva'], $ivaCrc, 2);
                    } else {
                        $buckets[$mes]['debito_bruto'] = bcadd($buckets[$mes]['debito_bruto'], $ivaCrc, 2);
                    }
                }
            });

        // 2. Comprobantes recibidos aceptados del año en 1 solo barrido acotado
        ComprobanteRecibidoElectronico::withoutGlobalScopes()
            ->where('empresa_id', $empresaId)
            ->where('eliminado', false)
            ->whereBetween('fecha_emision', [$inicioAnio->toDateString(), $finAnio->toDateString()])
            ->where(static function ($q): void {
                $q->whereIn('mensaje_hacienda', ['Aceptado', 'Aceptado Parcial', 'aceptado'])
                    ->orWhereIn('estado_validacion', ['Aceptado', 'aceptado', 'Aprobado']);
            })
            ->orderBy('id')
            ->chunkById(500, function ($recibidos) use (&$buckets, $anio): void {
                foreach ($recibidos as $comp) {
                    $rawFecha = $comp->getRawOriginal('fecha_emision');
                    $fecha = $rawFecha !== null ? Carbon::parse((string) $rawFecha) : Carbon::createFromDate($anio, 1, 1);
                    $mes = (int) $fecha->month;
                    if (! isset($buckets[$mes])) {
                        continue;
                    }

                    $tc = $this->resolverTipoCambio((string) ($comp->moneda ?? 'CRC'), $comp->tipo_cambio ?? '1.00000', $fecha->toDateString());
                    $ivaTotalCrc = $this->convertirACrc($comp->monto_impuesto ?? 0, $tc);
                    $ivaAcreditableCrc = $this->calcularIvaAcreditableComprobanteRecibido($comp, $ivaTotalCrc, $tc);

                    if ($this->esNotaCredito((string) ($comp->tipo_documento ?? ''))) {
                        $buckets[$mes]['credito_iva'] = bcsub($buckets[$mes]['credito_iva'], $ivaAcreditableCrc, 2);
                    } else {
                        $buckets[$mes]['credito_iva'] = bcadd($buckets[$mes]['credito_iva'], $ivaAcreditableCrc, 2);
                    }
                }
            });

        // 3. Saldos a favor previos declarados (máx. 12 períodos: dic año-1 .. nov año) en 1 consulta
        $periodosPrevios = [sprintf('%04d-12', $anio - 1)];
        for ($m = 1; $m <= 11; $m++) {
            $periodosPrevios[] = sprintf('%04d-%02d', $anio, $m);
        }

        /** @var array<string, numeric-string> $saldosPreviosPorPeriodo */
        $saldosPreviosPorPeriodo = [];
        DeclaracionTributaria::withoutGlobalScopes()
            ->where('empresa_id', $empresaId)
            ->where('tipo_declaracion', 'D104')
            ->whereIn('periodo_fiscal', $periodosPrevios)
            ->where('eliminado', false)
            ->orderBy('id')
            ->get(['id', 'periodo_fiscal', 'monto_a_favor'])
            ->each(function (DeclaracionTributaria $decl) use (&$saldosPreviosPorPeriodo): void {
                $saldosPreviosPorPeriodo[(string) $decl->periodo_fiscal] = $this->normalizarDecimal($decl->monto_a_favor ?? 0);
            });

        $meses = [];
        $totalDebito = '0.00';
        $totalCredito = '0.00';
        $totalAPagar = '0.00';

        for ($mes = 1; $mes <= 12; $mes++) {
            $periodoFiscal = sprintf('%04d-%02d', $anio, $mes);
            $periodoAnterior = $mes === 1
                ? sprintf('%04d-12', $anio - 1)
                : sprintf('%04d-%02d', $anio, $mes - 1);

            $debitoNeto = bcsub($buckets[$mes]['debito_bruto'], $buckets[$mes]['nc_iva'], 2);
            $creditoTotal = bccomp($buckets[$mes]['credito_iva'], '0.00', 2) < 0
                ? '0.00'
                : $buckets[$mes]['credito_iva'];
            $saldoFavorAnterior = $saldosPreviosPorPeriodo[$periodoAnterior] ?? '0.00';

            $diferencia = bcsub(bcsub($debitoNeto, $creditoTotal, 2), $saldoFavorAnterior, 2);
            $montoAPagar = bccomp($diferencia, '0.00', 2) > 0 ? $diferencia : '0.00';
            $saldoAFavor = bccomp($diferencia, '0.00', 2) < 0 ? ltrim($diferencia, '-') : '0.00';

            $totalDebito = bcadd($totalDebito, $debitoNeto, 2);
            $totalCredito = bcadd($totalCredito, $creditoTotal, 2);
            $totalAPagar = bcadd($totalAPagar, $montoAPagar, 2);

            $meses[] = [
                'mes' => $mes,
                'periodo_fiscal' => $periodoFiscal,
                'iva_debito_fiscal' => (float) $debitoNeto,
                'iva_credito_fiscal' => (float) $creditoTotal,
                'monto_a_pagar' => (float) $montoAPagar,
                'saldo_a_favor' => (float) $saldoAFavor,
            ];
        }

        $d151 = $this->generarD151($empresaId, $anio);

        return [
            'empresa_id' => $empresaId,
            'anio' => $anio,
            'd104_anual' => [
                'total_iva_debito' => (float) $totalDebito,
                'total_iva_credito' => (float) $totalCredito,
                'total_monto_a_pagar' => (float) $totalAPagar,
                'meses' => $meses,
            ],
            'd151_resumen' => $d151['resumen'],
        ];
    }

    /**
     * Neutraliza fórmulas peligrosas (CSV Injection / DDE) prefijando apóstrofe simple.
     */
    public function sanitizeCsvCell(string $value): string
    {
        if ($value === '') {
            return '';
        }

        $firstChar = $value[0];
        if (in_array($firstChar, ['=', '+', '-', '@', "\t", "\r"], true)) {
            return "'" . $value;
        }

        return $value;
    }

    /**
     * Determina el IVA acreditable de un comprobante recibido respetando `condicion_impuesto` DGT v4.4.
     *
     * @param numeric-string $ivaTotalCrc
     * @param numeric-string $tipoCambio
     * @return numeric-string
     */
    private function calcularIvaAcreditableComprobanteRecibido(
        ComprobanteRecibidoElectronico $comp,
        string $ivaTotalCrc,
        string $tipoCambio
    ): string {
        $condicion = trim((string) ($comp->condicion_impuesto ?? '01'));

        // '04' = Gasto corriente no genera crédito fiscal
        if ($condicion === '04') {
            return '0.00';
        }

        // '02' = Crédito parcial, '05' = Proporcionalidad
        if (in_array($condicion, ['02', '05'], true)) {
            if ($comp->monto_impuesto_acreditable !== null) {
                $acreditableCrc = $this->convertirACrc($comp->monto_impuesto_acreditable, $tipoCambio);
                if (bccomp($acreditableCrc, '0.00', 2) < 0) {
                    return '0.00';
                }

                return bccomp($acreditableCrc, $ivaTotalCrc, 2) > 0 ? $ivaTotalCrc : $acreditableCrc;
            }

            if (is_string($comp->xml_original) && $comp->xml_original !== '') {
                if (preg_match('/<MontoTotalImpuestoAcreditar>\s*([0-9]+(?:\.[0-9]+)?)\s*<\/MontoTotalImpuestoAcreditar>/', $comp->xml_original, $m) === 1) {
                    $acreditableCrc = $this->convertirACrc($m[1], $tipoCambio);

                    return bccomp($acreditableCrc, $ivaTotalCrc, 2) > 0 ? $ivaTotalCrc : $acreditableCrc;
                }
            }
        }

        // '01' (crédito total) o '03' (bienes de capital)
        return $ivaTotalCrc;
    }

    /**
     * Resuelve el tipo de cambio a CRC para una moneda y fecha dadas.
     *
     * @return numeric-string
     */
    private function resolverTipoCambio(string $moneda, mixed $tipoCambioRegistrado, string $fecha): string
    {
        $monedaNorm = strtoupper(trim($moneda));
        if ($monedaNorm === '' || $monedaNorm === 'CRC') {
            return '1.00000';
        }

        $tcReg = $this->normalizarDecimal($tipoCambioRegistrado ?? 0, 5);
        if (bccomp($tcReg, '0.00000', 5) > 0 && bccomp($tcReg, '1.00000', 5) !== 0) {
            return $tcReg;
        }

        $hist = TipoCambioHistorial::where('moneda_origen', $monedaNorm)
            ->where('moneda_destino', 'CRC')
            ->whereDate('fecha', '<=', $fecha)
            ->orderByDesc('fecha')
            ->first();

        if ($hist !== null) {
            $tasa = $hist->tasa_venta ?? $hist->tasa_compra ?? null;
            if ($tasa !== null && (float) $tasa > 0) {
                return $this->normalizarDecimal($tasa, 5);
            }
        }

        return bccomp($tcReg, '0.00000', 5) > 0 ? $tcReg : '1.00000';
    }

    /**
     * @param numeric-string $tipoCambio
     * @return numeric-string
     */
    private function convertirACrc(mixed $valor, string $tipoCambio): string
    {
        $monto = $this->normalizarDecimal($valor ?? 0, 5);
        if (bccomp($tipoCambio, '1.00000', 5) === 0) {
            return $this->bcRound($monto, 2);
        }

        $convertido = bcmul($monto, $tipoCambio, 5);

        return $this->bcRound($convertido, 2);
    }

    /**
     * Redondeo half-up exacto en bcmath para evitar truncamiento de céntimos.
     *
     * @param numeric-string $number
     * @return numeric-string
     */
    private function bcRound(string $number, int $precision = 2): string
    {
        $neg = str_starts_with($number, '-');
        /** @var numeric-string $abs */
        $abs = $neg ? substr($number, 1) : $number;
        /** @var numeric-string $half */
        $half = '0.' . str_repeat('0', $precision) . '5';
        $rounded = bcadd($abs, $half, $precision);
        /** @var numeric-string $zero */
        $zero = '0.' . str_repeat('0', $precision);

        return ($neg && bccomp($rounded, $zero, $precision) > 0)
            ? ('-' . $rounded)
            : $rounded;
    }

    /**
     * @param array<string, array{tarifa: float, base_imponible: numeric-string, impuesto: numeric-string}> $desgloseTarifas
     * @param numeric-string $baseLinea
     * @param numeric-string $impuestoLinea
     */
    private function acumularDesgloseTarifa(
        array &$desgloseTarifas,
        string $tasaKey,
        float $tasa,
        string $baseLinea,
        string $impuestoLinea,
        int $signo
    ): void {
        if (! isset($desgloseTarifas[$tasaKey])) {
            $desgloseTarifas[$tasaKey] = [
                'tarifa' => $tasa,
                'base_imponible' => '0.00',
                'impuesto' => '0.00',
            ];
        }

        $desgloseTarifas[$tasaKey]['base_imponible'] = $signo > 0
            ? bcadd($desgloseTarifas[$tasaKey]['base_imponible'], $baseLinea, 2)
            : bcsub($desgloseTarifas[$tasaKey]['base_imponible'], $baseLinea, 2);
        $desgloseTarifas[$tasaKey]['impuesto'] = $signo > 0
            ? bcadd($desgloseTarifas[$tasaKey]['impuesto'], $impuestoLinea, 2)
            : bcsub($desgloseTarifas[$tasaKey]['impuesto'], $impuestoLinea, 2);
    }

    private function esNotaCredito(string $tipo): bool
    {
        $norm = strtolower(trim($tipo));

        return in_array($norm, ['03', 'nc', 'nota_credito', 'nota de credito', 'nota de crédito'], true);
    }

    /**
     * @param array<string, array{codigo_operacion: string, tipo_identificacion: string, numero_identificacion: string, nombre: string, cantidad_documentos: int, monto_neto: numeric-string, monto_impuesto: numeric-string, monto_total: numeric-string}> $rows
     * @param numeric-string $umbralGeneralStr
     * @param numeric-string $umbralServiciosStr
     * @return list<array<string, mixed>>
     */
    private function filtrarYOrdenarTerceros(array $rows, string $umbralGeneralStr, string $umbralServiciosStr): array
    {
        $filtered = [];
        foreach ($rows as $row) {
            $esServicio = in_array(strtoupper($row['codigo_operacion']), self::D151_SERVICE_CODES, true);
            $umbralAplicable = $esServicio ? $umbralServiciosStr : $umbralGeneralStr;

            if (bccomp($row['monto_neto'], $umbralAplicable, 2) >= 0) {
                $filtered[] = [
                    'codigo_operacion' => $row['codigo_operacion'],
                    'tipo_identificacion' => $row['tipo_identificacion'],
                    'numero_identificacion' => $row['numero_identificacion'],
                    'nombre' => $row['nombre'],
                    'cantidad_documentos' => $row['cantidad_documentos'],
                    'monto_neto' => (float) $row['monto_neto'],
                    'monto_impuesto' => (float) $row['monto_impuesto'],
                    'monto_total' => (float) $row['monto_total'],
                ];
            }
        }

        usort($filtered, static fn (array $a, array $b): int => $b['monto_neto'] <=> $a['monto_neto']);

        return $filtered;
    }

    /**
     * @return numeric-string
     */
    private function normalizarDecimal(mixed $valor, int $scale = 2): string
    {
        if (is_string($valor) && is_numeric(trim($valor))) {
            /** @var numeric-string $clean */
            $clean = trim($valor);

            return bcadd($clean, '0', $scale);
        }

        /** @var numeric-string $formatted */
        $formatted = number_format((float) $valor, $scale, '.', '');

        return $formatted;
    }
}
