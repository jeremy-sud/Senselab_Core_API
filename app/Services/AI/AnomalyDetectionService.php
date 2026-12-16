<?php

declare(strict_types=1);

namespace App\Services\AI;

use App\Models\Venta;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Servicio de Detección de Anomalías Financieras
 *
 * Detecta automáticamente:
 * - Transacciones sospechosas
 * - Patrones de fraude potencial
 * - Errores contables
 * - Descuentos excesivos
 * - Movimientos de caja atípicos
 *
 * Usa análisis estadístico (Z-Score, IQR) + IA para explicaciones
 *
 * Desarrollado por Senselab
 */
class AnomalyDetectionService
{
    protected AIServiceInterface $aiService;
    protected ?int $empresaId = null;

    /**
     * Umbrales de detección
     * @var array<string, float|int>
     */
    protected array $thresholds = [
        'z_score' => 3.0,           // Desviaciones estándar para considerar anomalía
        'iqr_multiplier' => 1.5,    // Multiplicador IQR para outliers
        'min_samples' => 30,        // Mínimo de muestras para análisis estadístico
        'discount_max_percent' => 30, // Descuento máximo normal (%)
        'unusual_hour_start' => 22,  // Hora inicio inusual
        'unusual_hour_end' => 6,     // Hora fin inusual
    ];

    public function __construct(?AIServiceInterface $aiService = null)
    {
        if ($aiService) {
            $this->aiService = $aiService;
        } elseif (!empty(config('gemini.api_key'))) {
            $this->aiService = app(GeminiService::class);
        } else {
            $this->aiService = app(OpenAIService::class);
        }
    }

    public function setEmpresa(int $empresaId): self
    {
        $this->empresaId = $empresaId;
        return $this;
    }

    public function resetEmpresa(): void
    {
        $this->empresaId = null;
    }

    /**
     * Análisis completo de anomalías
     *
     * @return array<string, mixed>
     */
    public function runFullAnalysis(int $days = 30): array
    {
        $startDate = Carbon::now()->subDays($days);

        $anomalies = [
            'ventas' => $this->detectSalesAnomalies($startDate),
            'descuentos' => $this->detectDiscountAnomalies($startDate),
            'caja_chica' => $this->detectCashAnomalies($startDate),
            'horarios' => $this->detectUnusualHours($startDate),
            'patrones' => $this->detectSuspiciousPatterns($startDate),
        ];

        // Calcular resumen
        $totalAnomalies = 0;
        $criticalCount = 0;
        $allAnomalies = [];

        foreach ($anomalies as $category => $data) {
            if (isset($data['anomalies'])) {
                foreach ($data['anomalies'] as $anomaly) {
                    $totalAnomalies++;
                    $allAnomalies[] = array_merge($anomaly, ['categoria' => $category]);
                    if (($anomaly['severidad'] ?? '') === 'critica') {
                        $criticalCount++;
                    }
                }
            }
        }

        // Ordenar por severidad
        usort($allAnomalies, function ($a, $b) {
            $order = ['critica' => 1, 'alta' => 2, 'media' => 3, 'baja' => 4];
            return ($order[$a['severidad'] ?? 'baja'] ?? 5) <=> ($order[$b['severidad'] ?? 'baja'] ?? 5);
        });

        return [
            'success' => true,
            'periodo' => [
                'inicio' => $startDate->format('Y-m-d'),
                'fin' => Carbon::now()->format('Y-m-d'),
                'dias' => $days,
            ],
            'resumen' => [
                'total_anomalias' => $totalAnomalies,
                'criticas' => $criticalCount,
                'por_categoria' => [
                    'ventas' => count($anomalies['ventas']['anomalies'] ?? []),
                    'descuentos' => count($anomalies['descuentos']['anomalies'] ?? []),
                    'caja_chica' => count($anomalies['caja_chica']['anomalies'] ?? []),
                    'horarios' => count($anomalies['horarios']['anomalies'] ?? []),
                    'patrones' => count($anomalies['patrones']['anomalies'] ?? []),
                ],
            ],
            'anomalias' => array_slice($allAnomalies, 0, 50), // Top 50
            'detalles_por_categoria' => $anomalies,
            'generado_en' => Carbon::now()->toIso8601String(),
        ];
    }

    /**
     * Detectar anomalías en ventas (montos inusuales)
     *
     * @return array<string, mixed>
     */
    public function detectSalesAnomalies(Carbon $startDate): array
    {
        /** @var object{total_count: int|string|null, avg_val: string|int|float|null, avg_sq: string|int|float|null, min_val: string|int|float|null, max_val: string|int|float|null}|null $agg */
        $agg = DB::table('ventas')
            ->where('empresa_id', $this->empresaId)
            ->where('fecha_venta', '>=', $startDate)
            ->where('eliminado', false)
            ->selectRaw(
                'COUNT(*) as total_count, '
                . 'AVG(monto_total_venta) as avg_val, '
                . 'AVG(monto_total_venta * monto_total_venta) as avg_sq, '
                . 'MIN(monto_total_venta) as min_val, '
                . 'MAX(monto_total_venta) as max_val'
            )
            ->first();

        $totalVentas = (int) ($agg->total_count ?? 0);
        if ($totalVentas < $this->thresholds['min_samples']) {
            return [
                'success' => true,
                'anomalies' => [],
                'message' => 'Datos insuficientes para análisis estadístico',
            ];
        }

        $mean = (float) ($agg->avg_val ?? 0.0);
        $variance = max(0.0, (float) ($agg->avg_sq ?? 0.0) - ($mean * $mean));
        $std = sqrt($variance);
        $min = (float) ($agg->min_val ?? 0.0);
        $max = (float) ($agg->max_val ?? 0.0);
        $anomalies = [];

        if ($std > 0.0) {
            $zLimit = (float) $this->thresholds['z_score'];
            $upperBound = $mean + ($zLimit * $std);
            $lowerBound = $mean - ($zLimit * $std);

            $outliers = DB::table('ventas')
                ->where('empresa_id', $this->empresaId)
                ->where('fecha_venta', '>=', $startDate)
                ->where('eliminado', false)
                ->where(static function ($q) use ($upperBound, $lowerBound): void {
                    $q->where('monto_total_venta', '>=', $upperBound)
                        ->orWhere('monto_total_venta', '<=', $lowerBound);
                })
                ->select([
                    'id',
                    'fecha_venta as fecha',
                    'monto_total_venta as total',
                    'cliente_id',
                    'usuario_id',
                    'creado_en',
                ])
                ->orderByDesc('monto_total_venta')
                ->limit(100)
                ->get();

            foreach ($outliers as $venta) {
                $total = (float) $venta->total;
                $zScore = $this->calculateZScore($total, $mean, $std);

                if (abs($zScore) >= $zLimit) {
                    $severidad = abs($zScore) >= 4 ? 'critica' : (abs($zScore) >= 3.5 ? 'alta' : 'media');

                    $anomalies[] = [
                        'tipo' => 'venta_monto_inusual',
                        'entidad' => 'venta',
                        'entidad_id' => $venta->id,
                        'fecha' => $venta->fecha,
                        'valor' => $total,
                        'valor_esperado' => round($mean, 2),
                        'desviacion' => round($zScore, 2),
                        'severidad' => $severidad,
                        'descripcion' => $zScore > 0
                            ? 'Venta inusualmente alta: ₡' . number_format($total, 2) . ' (promedio: ₡' . number_format($mean, 2) . ')'
                            : 'Venta inusualmente baja: ₡' . number_format($total, 2) . ' (promedio: ₡' . number_format($mean, 2) . ')',
                        'usuario_id' => $venta->usuario_id,
                    ];
                }
            }
        }

        return [
            'success' => true,
            'estadisticas' => [
                'promedio' => round($mean, 2),
                'desviacion_estandar' => round($std, 2),
                'minimo' => $min,
                'maximo' => $max,
                'total_ventas' => $totalVentas,
            ],
            'anomalies' => $anomalies,
        ];
    }

    /**
     * Detectar descuentos excesivos (filtrado en SQL + tope acotado)
     *
     * @return array<string, mixed>
     */
    public function detectDiscountAnomalies(Carbon $startDate): array
    {
        $baseQuery = DB::table('detalle_ventas as dv')
            ->join('ventas as v', 'dv.venta_id', '=', 'v.id')
            ->where('v.empresa_id', $this->empresaId)
            ->where('v.eliminado', false)
            ->where('dv.eliminado', false)
            ->where('v.fecha_venta', '>=', $startDate)
            ->whereNotNull('dv.monto_descuento')
            ->where('dv.monto_descuento', '>', 0);

        $totalConDescuento = (clone $baseQuery)->count();
        $maxPercent = (float) $this->thresholds['discount_max_percent'];

        $detalles = (clone $baseQuery)
            ->whereRaw('(dv.precio_unitario * dv.cantidad) > 0')
            ->whereRaw('(dv.monto_descuento * 100.0) > ((dv.precio_unitario * dv.cantidad) * ?)', [$maxPercent])
            ->select([
                'dv.id',
                'dv.venta_id',
                'dv.producto_id',
                'dv.cantidad',
                'dv.precio_unitario',
                'dv.monto_descuento as descuento',
                'dv.subtotal_linea as subtotal',
                'v.fecha_venta as fecha',
                'v.usuario_id',
            ])
            ->orderByDesc('dv.monto_descuento')
            ->limit(100)
            ->get();

        $anomalies = [];

        foreach ($detalles as $detalle) {
            $precioSinDescuento = (float) $detalle->precio_unitario * (float) $detalle->cantidad;
            $descuento = (float) $detalle->descuento;

            if ($precioSinDescuento > 0) {
                $porcentajeDescuento = ($descuento / $precioSinDescuento) * 100;

                if ($porcentajeDescuento > $maxPercent) {
                    $severidad = $porcentajeDescuento > 50 ? 'critica' : ($porcentajeDescuento > 40 ? 'alta' : 'media');

                    $anomalies[] = [
                        'tipo' => 'descuento_excesivo',
                        'entidad' => 'detalle_venta',
                        'entidad_id' => $detalle->id,
                        'venta_id' => $detalle->venta_id,
                        'producto_id' => $detalle->producto_id,
                        'fecha' => $detalle->fecha,
                        'valor' => round($porcentajeDescuento, 2),
                        'valor_esperado' => $maxPercent,
                        'monto_descuento' => $descuento,
                        'severidad' => $severidad,
                        'descripcion' => 'Descuento del ' . round($porcentajeDescuento, 1) . "% (máximo esperado: {$maxPercent}%)",
                        'usuario_id' => $detalle->usuario_id,
                    ];
                }
            }
        }

        return [
            'success' => true,
            'total_con_descuento' => $totalConDescuento,
            'anomalies' => $anomalies,
        ];
    }

    /**
     * Detectar movimientos de caja chica atípicos (agregación SQL + outliers acotados)
     *
     * @return array<string, mixed>
     */
    public function detectCashAnomalies(Carbon $startDate): array
    {
        /** @var object{total_count: int|string|null, avg_val: string|int|float|null, avg_sq: string|int|float|null}|null $agg */
        $agg = DB::table('movimientos_caja_chica as mcc')
            ->join('caja_chica as cc', 'mcc.caja_chica_id', '=', 'cc.id')
            ->where('cc.empresa_id', $this->empresaId)
            ->where('mcc.eliminado', false)
            ->where('mcc.fecha_movimiento', '>=', $startDate)
            ->selectRaw(
                'COUNT(*) as total_count, '
                . 'AVG(ABS(mcc.monto)) as avg_val, '
                . 'AVG(ABS(mcc.monto) * ABS(mcc.monto)) as avg_sq'
            )
            ->first();

        $totalMovimientos = (int) ($agg->total_count ?? 0);
        if ($totalMovimientos < 10) {
            return [
                'success' => true,
                'anomalies' => [],
                'message' => 'Datos insuficientes',
            ];
        }

        $mean = (float) ($agg->avg_val ?? 0.0);
        $variance = max(0.0, (float) ($agg->avg_sq ?? 0.0) - ($mean * $mean));
        $std = sqrt($variance);
        $anomalies = [];

        if ($std > 0.0) {
            $zLimit = (float) $this->thresholds['z_score'];
            $upperBound = $mean + ($zLimit * $std);
            $lowerBound = max(0.0, $mean - ($zLimit * $std));

            $movimientos = DB::table('movimientos_caja_chica as mcc')
                ->join('caja_chica as cc', 'mcc.caja_chica_id', '=', 'cc.id')
                ->where('cc.empresa_id', $this->empresaId)
                ->where('mcc.eliminado', false)
                ->where('mcc.fecha_movimiento', '>=', $startDate)
                ->whereRaw('(ABS(mcc.monto) >= ? OR ABS(mcc.monto) <= ?)', [$upperBound, $lowerBound])
                ->select([
                    'mcc.id',
                    'mcc.fecha_movimiento as fecha',
                    'mcc.monto',
                    'mcc.tipo_movimiento as tipo',
                    'mcc.concepto',
                    'cc.responsable_id as usuario_id',
                ])
                ->orderByDesc('mcc.monto')
                ->limit(100)
                ->get();

            foreach ($movimientos as $mov) {
                $monto = abs((float) $mov->monto);
                $zScore = $this->calculateZScore($monto, $mean, $std);

                if (abs($zScore) >= $zLimit) {
                    $anomalies[] = [
                        'tipo' => 'caja_chica_monto_inusual',
                        'entidad' => 'movimiento_caja_chica',
                        'entidad_id' => $mov->id,
                        'fecha' => $mov->fecha,
                        'valor' => $monto,
                        'valor_esperado' => round($mean, 2),
                        'desviacion' => round($zScore, 2),
                        'severidad' => abs($zScore) >= 4 ? 'alta' : 'media',
                        'descripcion' => 'Movimiento de caja chica inusual: ₡' . number_format($monto, 2),
                        'concepto' => $mov->concepto,
                        'usuario_id' => $mov->usuario_id,
                    ];
                }
            }
        }

        return [
            'success' => true,
            'estadisticas' => [
                'promedio' => round($mean, 2),
                'total_movimientos' => $totalMovimientos,
            ],
            'anomalies' => $anomalies,
        ];
    }

    /**
     * Detectar transacciones en horarios inusuales (streaming acotado vía chunkById)
     *
     * @return array<string, mixed>
     */
    public function detectUnusualHours(Carbon $startDate): array
    {
        $anomalies = [];
        $startHour = (int) $this->thresholds['unusual_hour_start'];
        $endHour = (int) $this->thresholds['unusual_hour_end'];

        DB::table('ventas')
            ->where('empresa_id', $this->empresaId)
            ->where('eliminado', false)
            ->where('fecha_venta', '>=', $startDate)
            ->whereNotNull('creado_en')
            ->select([
                'id',
                'fecha_venta as fecha',
                'monto_total_venta as total',
                'usuario_id',
                'creado_en',
            ])
            ->orderBy('id')
            ->chunkById(500, static function ($ventas) use (&$anomalies, $startHour, $endHour): bool {
                foreach ($ventas as $venta) {
                    if (empty($venta->creado_en)) {
                        continue;
                    }
                    $creado = Carbon::parse($venta->creado_en);
                    $hour = (int) $creado->hour;
                    if ($hour < $startHour && $hour >= $endHour) {
                        continue;
                    }

                    $hora = $creado->format('H:i');

                    $anomalies[] = [
                        'tipo' => 'horario_inusual',
                        'entidad' => 'venta',
                        'entidad_id' => $venta->id,
                        'fecha' => $venta->fecha,
                        'hora' => $hora,
                        'valor' => (float) $venta->total,
                        'severidad' => 'media',
                        'descripcion' => "Venta registrada a las {$hora} (fuera de horario normal)",
                        'usuario_id' => $venta->usuario_id,
                    ];

                    if (count($anomalies) >= 100) {
                        return false;
                    }
                }

                return true;
            }, 'id');

        return [
            'success' => true,
            'horario_inusual' => "{$startHour}:00 - {$endHour}:00",
            'anomalies' => $anomalies,
        ];
    }

    /**
     * Detectar patrones sospechosos
     *
     * @return array<string, mixed>
     */
    public function detectSuspiciousPatterns(Carbon $startDate): array
    {
        $anomalies = [];

        // Patrón 1: Ventas duplicadas (mismo cliente, mismo monto, mismo día)
        $duplicadas = DB::table('ventas')
            ->where('empresa_id', $this->empresaId)
            ->where('eliminado', false)
            ->where('fecha_venta', '>=', $startDate)
            ->whereNotNull('cliente_id')
            ->groupBy('cliente_id', 'fecha_venta', 'monto_total_venta')
            ->havingRaw('COUNT(*) > 1')
            ->select([
                'cliente_id',
                'fecha_venta as fecha',
                'monto_total_venta as total',
                DB::raw('COUNT(*) as cantidad'),
            ])
            ->get();

        foreach ($duplicadas as $dup) {
            $anomalies[] = [
                'tipo' => 'ventas_duplicadas',
                'entidad' => 'venta',
                'cliente_id' => $dup->cliente_id,
                'fecha' => $dup->fecha,
                'valor' => (float)$dup->total,
                'cantidad' => $dup->cantidad,
                'severidad' => $dup->cantidad > 3 ? 'alta' : 'media',
                'descripcion' => "{$dup->cantidad} ventas idénticas al mismo cliente (₡" . number_format((float)$dup->total, 2) . ")",
            ];
        }

        // Patrón 2: Anulaciones frecuentes por usuario
        $anulaciones = DB::table('ventas')
            ->where('empresa_id', $this->empresaId)
            ->where('eliminado', false)
            ->where('fecha_venta', '>=', $startDate)
            ->whereIn('estado_venta', ['anulada', 'Anulada'])
            ->groupBy('usuario_id')
            ->havingRaw('COUNT(*) > 5')
            ->select(['usuario_id', DB::raw('COUNT(*) as total_anulaciones')])
            ->get();

        foreach ($anulaciones as $anul) {
            $anomalies[] = [
                'tipo' => 'anulaciones_frecuentes',
                'entidad' => 'usuario',
                'usuario_id' => $anul->usuario_id,
                'valor' => $anul->total_anulaciones,
                'severidad' => $anul->total_anulaciones > 10 ? 'alta' : 'media',
                'descripcion' => "Usuario con {$anul->total_anulaciones} ventas anuladas en el período",
            ];
        }

        // Patrón 3: Secuencias de montos redondos (posible fraude — multi-DB compatible)
        $ventasPositivas = DB::table('ventas')
            ->where('empresa_id', $this->empresaId)
            ->where('eliminado', false)
            ->where('fecha_venta', '>=', $startDate)
            ->where('monto_total_venta', '>', 0)
            ->select(['usuario_id', 'monto_total_venta'])
            ->get();

        $conteoRedondosPorUsuario = [];
        foreach ($ventasPositivas as $ventaRow) {
            $monto = (float) $ventaRow->monto_total_venta;
            if (fmod($monto, 1000.0) === 0.0) {
                $uid = $ventaRow->usuario_id;
                $conteoRedondosPorUsuario[$uid] = ($conteoRedondosPorUsuario[$uid] ?? 0) + 1;
            }
        }

        foreach ($conteoRedondosPorUsuario as $usuarioId => $cantidadRedondos) {
            if ($cantidadRedondos > 10) {
                $anomalies[] = [
                    'tipo' => 'montos_redondos_frecuentes',
                    'entidad' => 'usuario',
                    'usuario_id' => $usuarioId,
                    'valor' => $cantidadRedondos,
                    'severidad' => 'media',
                    'descripcion' => "Usuario con {$cantidadRedondos} ventas de montos redondos (múltiplos de ₡1000)",
                ];
            }
        }

        return [
            'success' => true,
            'anomalies' => $anomalies,
        ];
    }

    /**
     * Obtener explicación IA para una anomalía
     *
     * @param array<string, mixed> $anomaly
     * @return array<string, mixed>
     */
    public function explainAnomaly(array $anomaly): array
    {
        $prompt = <<<PROMPT
Eres un auditor financiero experto. Analiza la siguiente anomalía detectada en un sistema ERP de Costa Rica y proporciona:

1. Posibles causas legítimas
2. Indicadores de alerta (red flags)
3. Acciones recomendadas
4. Nivel de urgencia de investigación

Anomalía detectada:
- Tipo: {$anomaly['tipo']}
- Descripción: {$anomaly['descripcion']}
- Valor: {$anomaly['valor']}
- Severidad: {$anomaly['severidad']}
- Fecha: {$anomaly['fecha']}

Responde en formato estructurado y conciso.
PROMPT;

        $result = $this->aiService->chat($prompt, [], [
            'temperature' => 0.3,
            'max_tokens' => 1024,
        ]);

        if (!$result['success']) {
            return [
                'success' => false,
                'error' => $result['error'] ?? 'Error al generar explicación',
            ];
        }

        return [
            'success' => true,
            'anomalia' => $anomaly,
            'explicacion' => $result['content'] ?? $result['message'] ?? '',
            'provider' => $result['provider'] ?? 'unknown',
        ];
    }

    // ========== MÉTODOS AUXILIARES ==========

    /**
     * @param array<int, float|int> $values
     * @return array<string, float|int>
     */
    protected function calculateStats(array $values): array
    {
        $count = count($values);
        if ($count === 0) {
            return ['mean' => 0, 'std' => 0, 'min' => 0, 'max' => 0];
        }

        $mean = array_sum($values) / $count;
        $variance = array_sum(array_map(fn($x) => pow($x - $mean, 2), $values)) / $count;
        $std = sqrt($variance);

        return [
            'mean' => $mean,
            'std' => $std,
            'min' => min($values),
            'max' => max($values),
            'count' => $count,
        ];
    }

    protected function calculateZScore(float $value, float $mean, float $std): float
    {
        if ($std == 0) {
            return 0;
        }
        return ($value - $mean) / $std;
    }
}

