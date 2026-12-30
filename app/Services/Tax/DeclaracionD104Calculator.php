<?php

declare(strict_types=1);

namespace App\Services\Tax;

use App\Exceptions\ContabilidadException;
use App\Models\ComprobanteElectronicoFe;
use App\Models\ComprobanteRecibidoElectronico;
use App\Models\DeclaracionTributaria;
use App\Support\Money\BcMath;
use Carbon\Carbon;

/**
 * Calculador de Declaración Mensual D-104 (IVA Débito vs. Crédito Fiscal DGT CR — FASE 61.2).
 */
class DeclaracionD104Calculator
{
    /** @var list<string> */
    private const array DECLARACION_ESTADOS_BLOQUEADOS = ['presentada', 'pagada', 'aceptada', 'enviada'];

    public function __construct(
        private readonly TaxCurrencyConverter $converter = new TaxCurrencyConverter(),
    ) {
    }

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
        bool $incluirOrdenesCompra = false,
    ): array {
        $inicio = Carbon::createFromDate($anio, $mes, 1)->startOfMonth();
        $fin = $inicio->copy()->endOfMonth();
        $periodoFiscal = sprintf('%04d-%02d', $anio, $mes);

        $debito = $this->calcularDebitoFiscal($empresaId, $inicio, $fin);
        $credito = $this->calcularCreditoFiscal($empresaId, $inicio, $fin);

        $periodoAnterior = $inicio->copy()->subMonthNoOverflow()->format('Y-m');
        $declaracionPrevia = DeclaracionTributaria::withoutGlobalScopes()
            ->where('empresa_id', $empresaId)
            ->where('tipo_declaracion', 'D104')
            ->where('periodo_fiscal', $periodoAnterior)
            ->where('eliminado', false)
            ->orderByDesc('id')
            ->first();

        $saldoAFavorAnterior = $declaracionPrevia !== null
            ? BcMath::decimal($declaracionPrevia->monto_a_favor ?? 0)
            : '0.00';

        $diferenciaSinArrastre = bcsub($debito['debito_fiscal_neto'], $credito['credito_fiscal_total'], 2);
        $diferencia = bcsub($diferenciaSinArrastre, $saldoAFavorAnterior, 2);

        $montoAPagar = bccomp($diferencia, '0.00', 2) > 0 ? $diferencia : '0.00';
        $saldoAFavor = bccomp($diferencia, '0.00', 2) < 0 ? ltrim($diferencia, '-') : '0.00';

        $declaracionId = $guardarBorrador
            ? $this->persistirBorradorD104(
                $empresaId,
                $periodoFiscal,
                $inicio,
                $fin,
                $debito['base_imponible_neta'],
                $debito['debito_fiscal_neto'],
                $credito['credito_fiscal_total'],
                $montoAPagar,
                $saldoAFavor
            )
            : null;

        return [
            'formulario' => 'D-104',
            'descripcion' => 'Declaración Jurada del Impuesto al Valor Agregado (IVA — DGT Costa Rica)',
            'empresa_id' => $empresaId,
            'periodo_fiscal' => $periodoFiscal,
            'fecha_inicio' => $inicio->toDateString(),
            'fecha_fin' => $fin->toDateString(),
            'fecha_limite_presentacion' => $fin->copy()->addMonthNoOverflow()->day(15)->toDateString(),
            'debito_fiscal' => [
                'ventas_gravadas_base' => (float) $debito['ventas_gravadas_base'],
                'ventas_exentas_base' => (float) $debito['ventas_exentas_base'],
                'ventas_exoneradas_base' => (float) $debito['ventas_exoneradas_base'],
                'ventas_no_sujetas_base' => (float) $debito['ventas_no_sujetas_base'],
                'ventas_exportacion_base' => (float) $debito['ventas_exportacion_base'],
                'notas_credito_base' => (float) $debito['notas_credito_base'],
                'base_imponible_neta' => (float) $debito['base_imponible_neta'],
                'iva_bruto' => (float) $debito['debito_fiscal_bruto'],
                'iva_notas_credito' => (float) $debito['notas_credito_iva'],
                'iva_debito_neto' => (float) $debito['debito_fiscal_neto'],
                'cantidad_facturas' => $debito['cantidad_facturas'],
                'cantidad_notas_credito' => $debito['cantidad_notas_credito'],
                'desglose_por_tarifa' => $debito['tarifas_resumen'],
            ],
            'credito_fiscal' => [
                'base_compras_total' => (float) $credito['base_compras_total'],
                'iva_credito_total' => (float) $credito['credito_fiscal_total'],
                'iva_no_acreditable_gasto' => (float) $credito['iva_no_acreditable_gasto'],
                'fuentes' => [
                    'comprobantes_recibidos_fe' => [
                        'cantidad' => $credito['cantidad_comprobantes'],
                        'base' => (float) $credito['base_compras_total'],
                        'iva' => (float) $credito['credito_comprobantes_iva'],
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
                'iva_debito_fiscal' => (float) $debito['debito_fiscal_neto'],
                'iva_credito_fiscal' => (float) $credito['credito_fiscal_total'],
                'saldo_a_favor_anterior' => (float) $saldoAFavorAnterior,
                'monto_a_pagar' => (float) $montoAPagar,
                'saldo_a_favor' => (float) $saldoAFavor,
            ],
            'declaracion_borrador_id' => $declaracionId,
        ];
    }

    /**
     * @return array{
     *     ventas_gravadas_base: numeric-string,
     *     ventas_exentas_base: numeric-string,
     *     ventas_exoneradas_base: numeric-string,
     *     ventas_no_sujetas_base: numeric-string,
     *     ventas_exportacion_base: numeric-string,
     *     debito_fiscal_bruto: numeric-string,
     *     notas_credito_base: numeric-string,
     *     notas_credito_iva: numeric-string,
     *     debito_fiscal_neto: numeric-string,
     *     base_imponible_neta: numeric-string,
     *     cantidad_facturas: int,
     *     cantidad_notas_credito: int,
     *     tarifas_resumen: list<array{tarifa_porcentaje: float, base_imponible: float, impuesto_generado: float}>
     * }
     */
    private function calcularDebitoFiscal(int $empresaId, Carbon $inicio, Carbon $fin): array
    {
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
                    $tc = $this->converter->resolverTipoCambio((string) ($comp->moneda ?? 'CRC'), $comp->tipo_cambio, $fechaStr);

                    $gravado = $this->converter->convertirACrc($comp->total_gravado, $tc);
                    $exento = $this->converter->convertirACrc($comp->total_exento, $tc);
                    $exonerado = $this->converter->convertirACrc($comp->total_exonerado, $tc);
                    $noSujeto = $this->converter->convertirACrc($comp->total_no_sujeto, $tc);
                    $ventaNeta = $this->converter->convertirACrc($comp->total_venta_neta, $tc);
                    $impuestoComp = $this->converter->convertirACrc($comp->total_impuesto, $tc);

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

                    $lineas = $comp->lineasDetalle;
                    if ($lineas->isNotEmpty()) {
                        foreach ($lineas as $linea) {
                            $baseLinea = $this->converter->convertirACrc($linea->subtotal, $tc);
                            $impuestosLinea = $linea->impuestos;

                            if ($impuestosLinea->isNotEmpty()) {
                                foreach ($impuestosLinea as $imp) {
                                    $tasa = round((float) ($imp->tarifa ?? 0), 2);
                                    $tasaKey = number_format($tasa, 2, '.', '');
                                    $montoImp = $this->converter->convertirACrc($imp->monto, $tc);
                                    $montoExon = $this->converter->convertirACrc($imp->exoneracion_monto ?? 0, $tc);
                                    $montoImpNeto = bcsub($montoImp, $montoExon, 2);
                                    if (bccomp($montoImpNeto, '0.00', 2) < 0) {
                                        $montoImpNeto = '0.00';
                                    }

                                    $this->acumularDesgloseTarifa($desgloseTarifas, $tasaKey, $tasa, $baseLinea, $montoImpNeto, $signo);
                                }
                            } else {
                                $montoImpLinea = $this->converter->convertirACrc($linea->impuesto_monto ?? 0, $tc);
                                $tasa = round((float) ($linea->impuesto_tarifa ?? 0), 2);
                                $tasaKey = number_format($tasa, 2, '.', '');
                                $this->acumularDesgloseTarifa($desgloseTarifas, $tasaKey, $tasa, $baseLinea, $montoImpLinea, $signo);
                            }
                        }
                    } elseif (bccomp($ventaNeta, '0.00', 2) > 0 || bccomp($impuestoComp, '0.00', 2) > 0) {
                        $tasaInferida = bccomp($ventaNeta, '0.00', 2) > 0
                            ? (float) BcMath::round(bcmul(bcdiv($impuestoComp, $ventaNeta, 6), '100', 4), 2)
                            : 0.0;
                        $tasaKey = number_format($tasaInferida, 2, '.', '');
                        $this->acumularDesgloseTarifa($desgloseTarifas, $tasaKey, $tasaInferida, $ventaNeta, $impuestoComp, $signo);
                    }
                }
            });

        $debitoFiscalNeto = bcsub($debitoFiscalBruto, $notasCreditoIva, 2);
        $baseBrutaVentas = bcadd(
            bcadd(bcadd(bcadd($ventasGravadasBase, $ventasExentasBase, 2), $ventasExoneradasBase, 2), $ventasNoSujetasBase, 2),
            $ventasExportacionBase,
            2
        );
        $baseImponibleNetaVentas = bcsub($baseBrutaVentas, $notasCreditoBase, 2);

        ksort($desgloseTarifas);
        $tarifasResumen = array_values(array_map(static function (array $row): array {
            return [
                'tarifa_porcentaje' => $row['tarifa'],
                'base_imponible' => (float) $row['base_imponible'],
                'impuesto_generado' => (float) $row['impuesto'],
            ];
        }, $desgloseTarifas));

        return [
            'ventas_gravadas_base' => $ventasGravadasBase,
            'ventas_exentas_base' => $ventasExentasBase,
            'ventas_exoneradas_base' => $ventasExoneradasBase,
            'ventas_no_sujetas_base' => $ventasNoSujetasBase,
            'ventas_exportacion_base' => $ventasExportacionBase,
            'debito_fiscal_bruto' => $debitoFiscalBruto,
            'notas_credito_base' => $notasCreditoBase,
            'notas_credito_iva' => $notasCreditoIva,
            'debito_fiscal_neto' => $debitoFiscalNeto,
            'base_imponible_neta' => $baseImponibleNetaVentas,
            'cantidad_facturas' => $cantidadFacturas,
            'cantidad_notas_credito' => $cantidadNotasCredito,
            'tarifas_resumen' => $tarifasResumen,
        ];
    }

    /**
     * @return array{
     *     base_compras_total: numeric-string,
     *     credito_comprobantes_iva: numeric-string,
     *     credito_fiscal_total: numeric-string,
     *     iva_no_acreditable_gasto: numeric-string,
     *     cantidad_comprobantes: int
     * }
     */
    private function calcularCreditoFiscal(int $empresaId, Carbon $inicio, Carbon $fin): array
    {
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
                    $esNcRecibida = $this->converter->esNotaCredito((string) ($comp->tipo_documento ?? ''));
                    $rawFechaEmision = $comp->getRawOriginal('fecha_emision');
                    $fechaStr = $rawFechaEmision !== null ? Carbon::parse((string) $rawFechaEmision)->toDateString() : $inicio->toDateString();
                    $tc = $this->converter->resolverTipoCambio((string) ($comp->moneda ?? 'CRC'), $comp->tipo_cambio ?? '1.00000', $fechaStr);

                    $ivaTotalCrc = $this->converter->convertirACrc($comp->monto_impuesto ?? 0, $tc);
                    $totalCrc = $this->converter->convertirACrc($comp->monto_total ?? 0, $tc);
                    $baseCrc = bcsub($totalCrc, $ivaTotalCrc, 2);

                    $ivaAcreditableCrc = $this->converter->calcularIvaAcreditableComprobanteRecibido($comp, $ivaTotalCrc, $tc);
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
                    $tc = $this->converter->resolverTipoCambio((string) ($fec->moneda ?? 'CRC'), $fec->tipo_cambio, $fechaStr);
                    $creditoComprobantesBase = bcadd($creditoComprobantesBase, $this->converter->convertirACrc($fec->total_venta_neta, $tc), 2);
                    $creditoComprobantesIva = bcadd($creditoComprobantesIva, $this->converter->convertirACrc($fec->total_impuesto, $tc), 2);
                    $cantidadComprobantes++;
                }
            });

        $creditoFiscalTotal = bccomp($creditoComprobantesIva, '0.00', 2) < 0 ? '0.00' : $creditoComprobantesIva;

        return [
            'base_compras_total' => $creditoComprobantesBase,
            'credito_comprobantes_iva' => $creditoComprobantesIva,
            'credito_fiscal_total' => $creditoFiscalTotal,
            'iva_no_acreditable_gasto' => $ivaNoAcreditableGasto,
            'cantidad_comprobantes' => $cantidadComprobantes,
        ];
    }

    /**
     * @param numeric-string $baseImponibleNeta
     * @param numeric-string $debitoFiscalNeto
     * @param numeric-string $creditoFiscalTotal
     * @param numeric-string $montoAPagar
     * @param numeric-string $saldoAFavor
     */
    private function persistirBorradorD104(
        int $empresaId,
        string $periodoFiscal,
        Carbon $inicio,
        Carbon $fin,
        string $baseImponibleNeta,
        string $debitoFiscalNeto,
        string $creditoFiscalTotal,
        string $montoAPagar,
        string $saldoAFavor,
    ): int {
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
            'monto_base_imponible' => $baseImponibleNeta,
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

        return (int) $declaracion->id;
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
        int $signo,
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
}
