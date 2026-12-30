<?php

declare(strict_types=1);

namespace App\Services\AI\Prediction;

use App\Models\InventarioProducto;
use App\Models\Producto;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Calculador estadístico de pronóstico de demanda, tendencias por categoría e ingresos (FASE 61.3).
 */
class DemandForecastCalculator
{
    /**
     * @param array<string, mixed> $config
     * @return array<string, mixed>
     */
    public function predictProductDemand(int $empresaId, int $productoId, int $days, array $config): array
    {
        $cacheKey = "prediction:demand:{$empresaId}:{$productoId}:{$days}";

        /** @var array<string, mixed> $result */
        $result = Cache::remember($cacheKey, (int) $config['cache_ttl'], function () use ($empresaId, $productoId, $days, $config): array {
            $producto = Producto::where('id', $productoId)
                ->where('empresa_id', $empresaId)
                ->first();

            if (!$producto) {
                return [
                    'success' => false,
                    'error' => 'Producto no encontrado',
                ];
            }

            $salesHistory = $this->getSalesHistory($empresaId, $productoId, (int) $config['history_months']);

            if ($salesHistory->count() < (int) $config['min_sales_for_prediction']) {
                return [
                    'success' => false,
                    'error' => 'Historial de ventas insuficiente para predicción',
                    'min_required' => $config['min_sales_for_prediction'],
                    'current_sales' => $salesHistory->count(),
                ];
            }

            $stats = $this->calculateSalesStatistics($salesHistory);
            $prediction = $this->calculatePrediction($stats, $days);
            $currentStock = $this->getCurrentStock($empresaId, $productoId);

            $daysOfStock = $stats['daily_average'] > 0
                ? round($currentStock / $stats['daily_average'], 1)
                : 999;

            $reorderPoint = $this->calculateReorderPoint($stats);
            $urgency = $this->determineUrgency($currentStock, $reorderPoint, $daysOfStock);

            return [
                'success' => true,
                'producto' => [
                    'id' => $producto->id,
                    'codigo' => $producto->codigo,
                    'nombre' => $producto->nombre,
                    'unidad_medida' => $producto->getAttribute('unidad_medida'),
                ],
                'stock_actual' => $currentStock,
                'estadisticas' => [
                    'promedio_diario' => round($stats['daily_average'], 2),
                    'promedio_semanal' => round($stats['weekly_average'], 2),
                    'promedio_mensual' => round($stats['monthly_average'], 2),
                    'desviacion_estandar' => round($stats['std_deviation'], 2),
                    'tendencia' => $stats['trend'],
                    'coeficiente_variacion' => round($stats['coefficient_variation'], 2),
                ],
                'prediccion' => [
                    'dias' => $days,
                    'demanda_estimada' => round($prediction['estimated_demand'], 0),
                    'rango_minimo' => round($prediction['min_demand'], 0),
                    'rango_maximo' => round($prediction['max_demand'], 0),
                    'confianza' => $prediction['confidence'],
                ],
                'inventario' => [
                    'dias_stock_restante' => $daysOfStock,
                    'punto_reorden' => round($reorderPoint, 0),
                    'cantidad_sugerida_compra' => $this->calculateSuggestedOrder($stats, $currentStock, $reorderPoint),
                    'fecha_estimada_agotamiento' => $daysOfStock < 999
                        ? Carbon::now()->addDays((int) $daysOfStock)->format('Y-m-d')
                        : null,
                ],
                'alerta' => [
                    'nivel' => $urgency['level'],
                    'mensaje' => $urgency['message'],
                    'accion_recomendada' => $urgency['action'],
                ],
            ];
        });

        return $result;
    }

    /**
     * @param array<string, mixed> $config
     * @return array<string, mixed>
     */
    public function analyzeSalesTrends(int $empresaId, int $months, array $config): array
    {
        $cacheKey = "prediction:trends:{$empresaId}:{$months}";

        /** @var array<string, mixed> $result */
        $result = Cache::remember($cacheKey, (int) $config['cache_ttl'] * 2, function () use ($empresaId, $months): array {
            $startDate = Carbon::now()->subMonths($months);

            $rawRows = DB::table('ventas as v')
                ->join('detalle_ventas as dv', 'v.id', '=', 'dv.venta_id')
                ->join('productos as p', 'dv.producto_id', '=', 'p.id')
                ->leftJoin('categorias_productos as c', 'p.categoria_id', '=', 'c.id')
                ->where('v.empresa_id', $empresaId)
                ->where('v.eliminado', false)
                ->where('dv.eliminado', false)
                ->where('v.fecha_venta', '>=', $startDate)
                ->select([
                    'v.fecha_venta',
                    'c.id as categoria_id',
                    'c.nombre as categoria_nombre',
                    'dv.cantidad',
                    'dv.subtotal_linea',
                ])
                ->get();

            $trends = [];
            foreach ($rawRows as $row) {
                $catId = $row->categoria_id ?? 0;
                if (!isset($trends[$catId])) {
                    $trends[$catId] = [
                        'categoria' => $row->categoria_nombre ?? 'Sin categoría',
                        'meses' => [],
                        'total_unidades' => 0,
                        'total_ventas' => 0.0,
                    ];
                }

                $mesKey = Carbon::parse($row->fecha_venta)->format('Y-m');
                if (!isset($trends[$catId]['meses'][$mesKey])) {
                    $trends[$catId]['meses'][$mesKey] = [
                        'unidades' => 0,
                        'total' => 0.0,
                    ];
                }

                $unidades = (int) $row->cantidad;
                $subtotal = (float) $row->subtotal_linea;
                $trends[$catId]['meses'][$mesKey]['unidades'] += $unidades;
                $trends[$catId]['meses'][$mesKey]['total'] += $subtotal;
                $trends[$catId]['total_unidades'] += $unidades;
                $trends[$catId]['total_ventas'] += $subtotal;
            }

            foreach ($trends as &$trendMeses) {
                ksort($trendMeses['meses']);
            }
            unset($trendMeses);

            foreach ($trends as &$trend) {
                $values = array_column($trend['meses'], 'total');
                if (count($values) >= 2) {
                    $firstHalf = array_sum(array_slice($values, 0, (int) (count($values) / 2)));
                    $secondHalf = array_sum(array_slice($values, (int) (count($values) / 2)));

                    if ($firstHalf > 0) {
                        $change = (($secondHalf - $firstHalf) / $firstHalf) * 100;
                        $trend['tendencia'] = round($change, 1);
                        $trend['direccion'] = $change > 5 ? 'crecimiento' : ($change < -5 ? 'decrecimiento' : 'estable');
                    } else {
                        $trend['tendencia'] = 0;
                        $trend['direccion'] = 'estable';
                    }
                } else {
                    $trend['tendencia'] = 0;
                    $trend['direccion'] = 'datos_insuficientes';
                }
            }
            unset($trend);

            uasort($trends, static fn ($a, $b) => $b['total_ventas'] <=> $a['total_ventas']);

            return [
                'success' => true,
                'periodo' => [
                    'inicio' => $startDate->format('Y-m-d'),
                    'fin' => Carbon::now()->format('Y-m-d'),
                    'meses' => $months,
                ],
                'categorias' => array_values($trends),
                'top_crecimiento' => $this->getTopByTrend($trends, 'crecimiento'),
                'top_decrecimiento' => $this->getTopByTrend($trends, 'decrecimiento'),
            ];
        });

        return $result;
    }

    /**
     * @param array<string, mixed> $config
     * @return array<string, mixed>
     */
    public function predictRevenue(int $empresaId, int $days, array $config): array
    {
        $cacheKey = "prediction:revenue:{$empresaId}:{$days}";

        /** @var array<string, mixed> $result */
        $result = Cache::remember($cacheKey, (int) $config['cache_ttl'], function () use ($empresaId, $days): array {
            $startDate = Carbon::now()->subMonths(6);

            $dailySales = DB::table('ventas')
                ->where('empresa_id', $empresaId)
                ->where('fecha_venta', '>=', $startDate)
                ->groupBy('fecha_venta')
                ->select([
                    'fecha_venta',
                    DB::raw('SUM(monto_total_venta) as total'),
                    DB::raw('COUNT(*) as num_ventas'),
                ])
                ->orderBy('fecha_venta')
                ->get();

            if ($dailySales->count() < 30) {
                return [
                    'success' => false,
                    'error' => 'Historial insuficiente para predicción de ingresos',
                    'dias_requeridos' => 30,
                    'dias_disponibles' => $dailySales->count(),
                ];
            }

            /** @var list<float|int> $totals */
            $totals = array_map(static fn (mixed $v): float => (float) $v, $dailySales->pluck('total')->all());
            $average = array_sum($totals) / count($totals);
            $stdDev = $this->standardDeviation($totals);
            $trend = $this->calculateLinearTrend($totals);

            $lastTotal = end($totals);
            $projectedDaily = (float) $lastTotal + ($trend['slope'] * ($days / 2));
            $projectedTotal = $projectedDaily * $days;

            $confidence = 0.95;
            $zScore = 1.96;
            $margin = $zScore * ($stdDev / sqrt(count($totals))) * $days;

            $byDayOfWeek = [];
            foreach ($dailySales as $sale) {
                $dayOfWeek = Carbon::parse($sale->fecha_venta)->dayOfWeek;
                $byDayOfWeek[$dayOfWeek][] = (float) $sale->total;
            }

            $weekdayAnalysis = [];
            $dayNames = ['Domingo', 'Lunes', 'Martes', 'Miércoles', 'Jueves', 'Viernes', 'Sábado'];
            foreach ($byDayOfWeek as $day => $sales) {
                $weekdayAnalysis[] = [
                    'dia' => $dayNames[$day],
                    'promedio' => round(array_sum($sales) / count($sales), 2),
                    'mejor_dia' => false,
                ];
            }

            usort($weekdayAnalysis, static fn ($a, $b) => $b['promedio'] <=> $a['promedio']);
            if ($weekdayAnalysis !== []) {
                $weekdayAnalysis[0]['mejor_dia'] = true;
            }

            return [
                'success' => true,
                'periodo_historico' => [
                    'dias' => $dailySales->count(),
                    'inicio' => $startDate->format('Y-m-d'),
                    'fin' => Carbon::now()->format('Y-m-d'),
                ],
                'estadisticas' => [
                    'promedio_diario' => round($average, 2),
                    'desviacion_estandar' => round($stdDev, 2),
                    'tendencia_diaria' => round($trend['slope'], 2),
                    'direccion' => $trend['slope'] > 0 ? 'crecimiento' : ($trend['slope'] < 0 ? 'decrecimiento' : 'estable'),
                ],
                'prediccion' => [
                    'dias' => $days,
                    'ingreso_estimado' => round($projectedTotal, 2),
                    'rango_minimo' => round(max(0, $projectedTotal - $margin), 2),
                    'rango_maximo' => round($projectedTotal + $margin, 2),
                    'confianza' => ($confidence * 100) . '%',
                    'promedio_diario_proyectado' => round($projectedDaily, 2),
                ],
                'analisis_semanal' => $weekdayAnalysis,
                'moneda' => 'CRC',
            ];
        });

        return $result;
    }

    /**
     * @return Collection<int, \stdClass>
     */
    private function getSalesHistory(int $empresaId, int $productoId, int $historyMonths): Collection
    {
        $startDate = Carbon::now()->subMonths($historyMonths);

        return DB::table('detalle_ventas as dv')
            ->join('ventas as v', 'dv.venta_id', '=', 'v.id')
            ->where('dv.producto_id', $productoId)
            ->where('v.empresa_id', $empresaId)
            ->where('v.eliminado', false)
            ->where('dv.eliminado', false)
            ->whereNotIn('v.estado_venta', ['anulada', 'Anulada'])
            ->where('v.fecha_venta', '>=', $startDate)
            ->select([
                'v.fecha_venta',
                'dv.cantidad',
                'dv.precio_unitario',
                'dv.subtotal_linea',
            ])
            ->orderBy('v.fecha_venta')
            ->get();
    }

    /**
     * @param Collection<int, \stdClass> $salesHistory
     * @return array<string, mixed>
     */
    private function calculateSalesStatistics(Collection $salesHistory): array
    {
        /** @var list<float|int> $quantities */
        $quantities = array_map(static fn (mixed $v): float => (float) $v, $salesHistory->pluck('cantidad')->all());
        $totalQuantity = array_sum($quantities);
        $first = $salesHistory->first();
        $last = $salesHistory->last();
        $days = ($first !== null && $last !== null)
            ? max(1, Carbon::parse($first->fecha_venta)->diffInDays(Carbon::parse($last->fecha_venta)))
            : 1;

        $dailyAverage = $totalQuantity / max(1, $days);
        $weeklyAverage = $dailyAverage * 7;
        $monthlyAverage = $dailyAverage * 30;

        $stdDev = $this->standardDeviation($quantities);
        $coefficientVariation = $dailyAverage > 0 ? ($stdDev / $dailyAverage) * 100 : 0;
        $trend = $this->calculateLinearTrend($quantities);

        return [
            'total_quantity' => $totalQuantity,
            'total_sales' => $salesHistory->count(),
            'days_analyzed' => $days,
            'daily_average' => $dailyAverage,
            'weekly_average' => $weeklyAverage,
            'monthly_average' => $monthlyAverage,
            'std_deviation' => $stdDev,
            'coefficient_variation' => $coefficientVariation,
            'trend' => $trend['slope'] > 0.1 ? 'creciente' : ($trend['slope'] < -0.1 ? 'decreciente' : 'estable'),
            'trend_slope' => $trend['slope'],
        ];
    }

    /**
     * @param array<string, mixed> $stats
     * @return array<string, mixed>
     */
    private function calculatePrediction(array $stats, int $days): array
    {
        $basePrediction = $stats['daily_average'] * $days;
        $trendAdjustment = $stats['trend_slope'] * $days;
        $estimatedDemand = $basePrediction + $trendAdjustment;
        $margin = $stats['std_deviation'] * sqrt($days) * 1.96;

        $confidence = 'alta';
        if ($stats['coefficient_variation'] > 50) {
            $confidence = 'baja';
        } elseif ($stats['coefficient_variation'] > 25) {
            $confidence = 'media';
        }

        return [
            'estimated_demand' => max(0, $estimatedDemand),
            'min_demand' => max(0, $estimatedDemand - $margin),
            'max_demand' => $estimatedDemand + $margin,
            'confidence' => $confidence,
        ];
    }

    private function getCurrentStock(int $empresaId, int $productoId): float
    {
        $stockTotal = InventarioProducto::whereHas('almacen', static function ($query) use ($empresaId): void {
            $query->where('empresa_id', $empresaId);
        })
            ->where('producto_id', $productoId)
            ->where('eliminado', false)
            ->sum('stock_actual');

        return (float) $stockTotal;
    }

    /**
     * @param array<string, mixed> $stats
     */
    private function calculateReorderPoint(array $stats): float
    {
        $leadTimeDays = 7;
        $demandDuringLeadTime = $stats['daily_average'] * $leadTimeDays;
        $safetyStock = $stats['std_deviation'] * sqrt($leadTimeDays) * 1.65;

        return $demandDuringLeadTime + $safetyStock;
    }

    /**
     * @param array<string, mixed> $stats
     */
    private function calculateSuggestedOrder(array $stats, float $currentStock, float $reorderPoint): int
    {
        if ($currentStock >= $reorderPoint) {
            return 0;
        }

        $monthlyDemand = $stats['monthly_average'];
        $suggestedQuantity = ($monthlyDemand * 1.5) - $currentStock;

        return (int) max(0, ceil($suggestedQuantity));
    }

    /**
     * @return array<string, string>
     */
    private function determineUrgency(float $currentStock, float $reorderPoint, float $daysOfStock): array
    {
        if ($currentStock <= 0) {
            return [
                'level' => 'critico',
                'message' => 'Sin stock. Se requiere reabastecimiento inmediato.',
                'action' => 'Realizar orden de compra urgente',
            ];
        }

        if ($daysOfStock <= 3) {
            return [
                'level' => 'critico',
                'message' => "Stock crítico. Solo quedan {$daysOfStock} días de inventario.",
                'action' => 'Realizar orden de compra inmediata',
            ];
        }

        if ($daysOfStock <= 7 || $currentStock <= $reorderPoint) {
            return [
                'level' => 'alto',
                'message' => 'Stock bajo. Se recomienda reabastecer pronto.',
                'action' => 'Programar orden de compra esta semana',
            ];
        }

        if ($daysOfStock <= 14) {
            return [
                'level' => 'medio',
                'message' => 'Stock moderado. Planificar reabastecimiento.',
                'action' => 'Incluir en próxima orden de compra',
            ];
        }

        return [
            'level' => 'bajo',
            'message' => 'Stock suficiente.',
            'action' => 'Monitorear normalmente',
        ];
    }

    /**
     * @param array<int, float|int> $values
     */
    private function standardDeviation(array $values): float
    {
        $count = count($values);
        if ($count < 2) {
            return 0;
        }

        $mean = array_sum($values) / $count;
        $sumSquaredDiff = 0;

        foreach ($values as $value) {
            $sumSquaredDiff += pow($value - $mean, 2);
        }

        return sqrt($sumSquaredDiff / ($count - 1));
    }

    /**
     * @param array<int, float|int> $values
     * @return array<string, float>
     */
    private function calculateLinearTrend(array $values): array
    {
        $n = count($values);
        if ($n < 2) {
            return ['slope' => 0, 'intercept' => (float) ($values[0] ?? 0)];
        }

        $sumX = 0;
        $sumY = 0;
        $sumXY = 0;
        $sumX2 = 0;

        for ($i = 0; $i < $n; $i++) {
            $sumX += $i;
            $sumY += $values[$i];
            $sumXY += $i * $values[$i];
            $sumX2 += $i * $i;
        }

        $denominator = ($n * $sumX2) - ($sumX * $sumX);
        if ($denominator == 0) {
            return ['slope' => 0, 'intercept' => $sumY / $n];
        }

        $slope = (($n * $sumXY) - ($sumX * $sumY)) / $denominator;
        $intercept = ($sumY - ($slope * $sumX)) / $n;

        return [
            'slope' => $slope,
            'intercept' => $intercept,
        ];
    }

    /**
     * @param array<int, array<string, mixed>> $trends
     * @return array<int, array<string, mixed>>
     */
    private function getTopByTrend(array $trends, string $direction, int $limit = 3): array
    {
        $filtered = array_filter($trends, static fn ($t) => $t['direccion'] === $direction);

        if ($direction === 'crecimiento') {
            uasort($filtered, static fn ($a, $b) => $b['tendencia'] <=> $a['tendencia']);
        } else {
            uasort($filtered, static fn ($a, $b) => $a['tendencia'] <=> $b['tendencia']);
        }

        return array_slice(array_values($filtered), 0, $limit);
    }
}
