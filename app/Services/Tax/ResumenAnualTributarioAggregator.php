<?php

declare(strict_types=1);

namespace App\Services\Tax;

use App\Models\ComprobanteElectronicoFe;
use App\Models\ComprobanteRecibidoElectronico;
use App\Models\DeclaracionTributaria;
use App\Support\Money\BcMath;
use Carbon\Carbon;

/**
 * Agregador de tablero tributario anual consolidado (12 meses D-104 + resumen D-151 — FASE 61.2).
 */
class ResumenAnualTributarioAggregator
{
    public function __construct(
        private readonly TaxCurrencyConverter $converter = new TaxCurrencyConverter(),
        private readonly DeclaracionD151Exporter $d151Exporter = new DeclaracionD151Exporter(),
    ) {
    }

    /**
     * Genera el tablero tributario anual consolidado en barrido único chunkById(500).
     *
     * @return array<string, mixed>
     */
    public function resumenAnualTributario(int $empresaId, int $anio): array
    {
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

                    $tc = $this->converter->resolverTipoCambio((string) ($comp->moneda ?? 'CRC'), $comp->tipo_cambio, $fecha->toDateString());
                    $ivaCrc = $this->converter->convertirACrc($comp->total_impuesto, $tc);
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

                    $tc = $this->converter->resolverTipoCambio((string) ($comp->moneda ?? 'CRC'), $comp->tipo_cambio ?? '1.00000', $fecha->toDateString());
                    $ivaTotalCrc = $this->converter->convertirACrc($comp->monto_impuesto ?? 0, $tc);
                    $ivaAcreditableCrc = $this->converter->calcularIvaAcreditableComprobanteRecibido($comp, $ivaTotalCrc, $tc);

                    if ($this->converter->esNotaCredito((string) ($comp->tipo_documento ?? ''))) {
                        $buckets[$mes]['credito_iva'] = bcsub($buckets[$mes]['credito_iva'], $ivaAcreditableCrc, 2);
                    } else {
                        $buckets[$mes]['credito_iva'] = bcadd($buckets[$mes]['credito_iva'], $ivaAcreditableCrc, 2);
                    }
                }
            });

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
            ->each(static function (DeclaracionTributaria $decl) use (&$saldosPreviosPorPeriodo): void {
                $saldosPreviosPorPeriodo[(string) $decl->periodo_fiscal] = BcMath::decimal($decl->monto_a_favor ?? 0);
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

        $d151 = $this->d151Exporter->generarD151($empresaId, $anio);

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
}
