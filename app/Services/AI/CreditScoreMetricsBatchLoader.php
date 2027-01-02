<?php

declare(strict_types=1);

namespace App\Services\AI;

use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Cargador en lote de métricas crediticias en 3 consultas SQL agregadas
 * (usado por `CreditScoringService::calculateAllScores()` — FASE 71.3: 5N → 4 queries totales).
 */
class CreditScoreMetricsBatchLoader
{
    /**
     * Carga métricas crediticias para un conjunto de clientes del mismo inquilino en 3 queries SQL.
     *
     * @param  list<int>  $clienteIds
     * @return array<int, array<string, mixed>>
     */
    public function loadBatchMetrics(int $empresaId, array $clienteIds): array
    {
        if ($clienteIds === []) {
            return [];
        }

        $ahora = Carbon::now();
        $hace6Meses = $ahora->copy()->subMonths(6)->toDateTimeString();

        // Query 1 del lote (Query 2 total): ventas agregadas por cliente
        $ventasPorCliente = DB::table('ventas')
            ->where('empresa_id', $empresaId)
            ->whereIn('cliente_id', $clienteIds)
            ->groupBy('cliente_id')
            ->selectRaw('
                cliente_id,
                MIN(fecha_venta) as primera_compra,
                SUM(CASE WHEN eliminado = 0 THEN 1 ELSE 0 END) as total_compras,
                COALESCE(SUM(CASE WHEN eliminado = 0 THEN monto_total_venta ELSE 0 END), 0) as monto_total,
                SUM(CASE WHEN eliminado = 0 AND fecha_venta >= ? THEN 1 ELSE 0 END) as compras_6_meses
            ', [$hace6Meses])
            ->get()
            ->keyBy('cliente_id');

        // Query 2 del lote (Query 3 total): cuentas por cobrar abiertas del lote
        $cuentasPorCliente = DB::table('cuentas_por_cobrar')
            ->where('empresa_id', $empresaId)
            ->where('eliminado', false)
            ->whereIn('cliente_id', $clienteIds)
            ->select(['cliente_id', 'monto_pendiente', 'fecha_vencimiento'])
            ->get()
            ->groupBy('cliente_id');

        // Query 3 del lote (Query 4 total): puntualidad de pagos agrupada por cliente
        $pagosPorCliente = DB::table('pagos_cuentas_cobrar as pcc')
            ->join('cuentas_por_cobrar as cc', 'pcc.cuenta_por_cobrar_id', '=', 'cc.id')
            ->where('cc.empresa_id', $empresaId)
            ->where('pcc.eliminado', false)
            ->whereIn('cc.cliente_id', $clienteIds)
            ->groupBy('cc.cliente_id')
            ->selectRaw('
                cc.cliente_id,
                COUNT(*) as total_pagos,
                SUM(CASE WHEN pcc.fecha_pago <= cc.fecha_vencimiento THEN 1 ELSE 0 END) as pagos_puntuales
            ')
            ->get()
            ->keyBy('cliente_id');

        $metricsByClient = [];
        foreach ($clienteIds as $clienteId) {
            $ventaRow = $ventasPorCliente->get($clienteId);
            $diasCliente = $ventaRow && ! empty($ventaRow->primera_compra)
                ? (int) Carbon::parse((string) $ventaRow->primera_compra)->diffInDays($ahora)
                : 0;
            $totalCompras = (int) ($ventaRow->total_compras ?? 0);
            $montoTotal = (float) ($ventaRow->monto_total ?? 0);
            $comprasRecientes = (int) ($ventaRow->compras_6_meses ?? 0);

            $deudaActual = 0.0;
            $facturasVencidas = 0;
            $sumaDiasMora = 0.0;
            $conteoMora = 0;

            foreach ($cuentasPorCliente->get($clienteId, collect()) as $cuentaRow) {
                $pendiente = (float) ($cuentaRow->monto_pendiente ?? 0);
                $deudaActual += $pendiente;
                if (! empty($cuentaRow->fecha_vencimiento)) {
                    $vencimiento = Carbon::parse((string) $cuentaRow->fecha_vencimiento);
                    if ($vencimiento->lt($ahora)) {
                        $sumaDiasMora += abs((float) $vencimiento->diffInDays($ahora));
                        $conteoMora++;
                        if ($pendiente > 0) {
                            $facturasVencidas++;
                        }
                    }
                }
            }

            $pagoRow = $pagosPorCliente->get($clienteId);
            $totalPagos = (int) ($pagoRow->total_pagos ?? 0);
            $pagosPuntuales = (int) ($pagoRow->pagos_puntuales ?? 0);

            $metricsByClient[$clienteId] = [
                'dias_cliente' => $diasCliente,
                'total_compras' => $totalCompras,
                'monto_total' => $montoTotal,
                'promedio_compra' => $totalCompras > 0 ? ($montoTotal / $totalCompras) : 0.0,
                'compras_6_meses' => $comprasRecientes,
                'deuda_actual' => $deudaActual,
                'facturas_vencidas' => $facturasVencidas,
                'dias_mora_promedio' => $conteoMora > 0 ? ($sumaDiasMora / $conteoMora) : 0.0,
                'total_pagos' => $totalPagos,
                'pagos_puntuales' => $pagosPuntuales,
                'pct_pagos_puntuales' => $totalPagos > 0 ? (($pagosPuntuales / $totalPagos) * 100) : 100.0,
            ];
        }

        return $metricsByClient;
    }
}
