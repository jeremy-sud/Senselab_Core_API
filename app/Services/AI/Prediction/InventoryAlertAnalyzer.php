<?php

declare(strict_types=1);

namespace App\Services\AI\Prediction;

use App\Services\AI\OpenAIService;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Analizador de alertas de bajo stock y recomendaciones de compra asistidas por IA (FASE 61.3).
 */
class InventoryAlertAnalyzer
{
    /**
     * @param array<string, mixed> $config
     * @return array<string, mixed>
     */
    public function getLowStockAlerts(int $empresaId, int $limit, array $config): array
    {
        $cacheKey = "prediction:alerts:{$empresaId}";

        /** @var array<string, mixed> $result */
        $result = Cache::remember($cacheKey, (int) $config['cache_ttl'], function () use ($empresaId, $limit, $config): array {
            $productosBase = DB::table('productos')
                ->where('empresa_id', $empresaId)
                ->where('activo', true)
                ->where('eliminado', false)
                ->select(['id', 'codigo', 'nombre', 'stock_minimo'])
                ->get();

            $stockPorProducto = DB::table('inventario_productos as ip')
                ->join('almacenes as a', 'ip.almacen_id', '=', 'a.id')
                ->where('a.empresa_id', $empresaId)
                ->where('ip.eliminado', false)
                ->groupBy('ip.producto_id')
                ->select(['ip.producto_id', DB::raw('COALESCE(SUM(ip.stock_actual), 0) as stock_actual')])
                ->pluck('stock_actual', 'producto_id');

            $ventasPorProducto = DB::table('detalle_ventas as dv')
                ->join('ventas as v', 'dv.venta_id', '=', 'v.id')
                ->where('v.empresa_id', $empresaId)
                ->where('v.eliminado', false)
                ->where('dv.eliminado', false)
                ->where('v.fecha_venta', '>=', Carbon::now()->subMonths(3))
                ->groupBy('dv.producto_id')
                ->select(['dv.producto_id', DB::raw('COALESCE(SUM(dv.cantidad), 0) as total_vendido')])
                ->pluck('total_vendido', 'producto_id');

            $safetyDays = (float) $config['safety_stock_days'];
            $productos = $productosBase->map(static function (object $p) use ($stockPorProducto, $ventasPorProducto): object {
                $stock = (float) ($stockPorProducto[$p->id] ?? 0);
                $vendido = (float) ($ventasPorProducto[$p->id] ?? 0);
                $promedio = $vendido / 90.0;

                return (object) [
                    'id' => $p->id,
                    'codigo' => $p->codigo,
                    'nombre' => $p->nombre,
                    'stock_minimo' => $p->stock_minimo,
                    'stock_actual' => $stock,
                    'total_vendido' => $vendido,
                    'promedio_diario' => $promedio,
                    'dias_estimados' => $promedio > 0 ? $stock / $promedio : ($stock > 0 ? 999.0 : 0.0),
                ];
            })->filter(static function (object $p) use ($safetyDays): bool {
                $stockMinimo = (float) ($p->stock_minimo ?? 0);

                return $p->stock_actual <= ($stockMinimo * 1.5) || $p->dias_estimados <= $safetyDays;
            })->sortBy('dias_estimados')->take($limit)->values();

            $alerts = [];

            foreach ($productos as $producto) {
                $promedioDiario = (float) $producto->promedio_diario;
                $stockActual = (float) $producto->stock_actual;
                $stockMinimo = (float) ($producto->stock_minimo ?? 0);

                $diasStock = $promedioDiario > 0
                    ? round($stockActual / $promedioDiario, 1)
                    : ($stockActual > 0 ? 999 : 0);

                if ($diasStock <= 0 || $stockActual <= 0) {
                    $nivel = 'critico';
                    $mensaje = 'Sin stock disponible';
                } elseif ($diasStock <= 3) {
                    $nivel = 'critico';
                    $mensaje = "Stock para {$diasStock} días";
                } elseif ($diasStock <= 7) {
                    $nivel = 'alto';
                    $mensaje = "Stock para {$diasStock} días";
                } elseif ($stockActual <= $stockMinimo) {
                    $nivel = 'medio';
                    $mensaje = 'Stock por debajo del mínimo';
                } else {
                    $nivel = 'bajo';
                    $mensaje = 'Stock bajo pero suficiente';
                }

                $alerts[] = [
                    'producto_id' => $producto->id,
                    'codigo' => $producto->codigo,
                    'nombre' => $producto->nombre,
                    'stock_actual' => (int) $stockActual,
                    'stock_minimo' => (int) $stockMinimo,
                    'promedio_diario' => round($promedioDiario, 2),
                    'dias_stock' => $diasStock,
                    'nivel_alerta' => $nivel,
                    'mensaje' => $mensaje,
                    'cantidad_sugerida' => (int) max(0, ($promedioDiario * 30) - $stockActual + ($stockMinimo * 0.5)),
                ];
            }

            $order = ['critico' => 1, 'alto' => 2, 'medio' => 3, 'bajo' => 4];
            usort($alerts, static fn ($a, $b) => $order[$a['nivel_alerta']] <=> $order[$b['nivel_alerta']]);

            return [
                'success' => true,
                'total_alertas' => count($alerts),
                'resumen' => [
                    'critico' => count(array_filter($alerts, static fn ($a) => $a['nivel_alerta'] === 'critico')),
                    'alto' => count(array_filter($alerts, static fn ($a) => $a['nivel_alerta'] === 'alto')),
                    'medio' => count(array_filter($alerts, static fn ($a) => $a['nivel_alerta'] === 'medio')),
                    'bajo' => count(array_filter($alerts, static fn ($a) => $a['nivel_alerta'] === 'bajo')),
                ],
                'alertas' => $alerts,
                'generado_en' => Carbon::now()->toIso8601String(),
            ];
        });

        return $result;
    }

    /**
     * @param array<string, mixed> $config
     * @return array<string, mixed>
     */
    public function generatePurchaseRecommendations(int $empresaId, OpenAIService $openAI, array $config): array
    {
        try {
            $alerts = $this->getLowStockAlerts($empresaId, 50, $config);

            if (!$alerts['success'] || empty($alerts['alertas'])) {
                return [
                    'success' => true,
                    'mensaje' => 'No hay productos que requieran reabastecimiento urgente',
                    'recomendaciones' => [],
                ];
            }

            $context = $this->buildPurchaseContext($alerts['alertas']);

            $prompt = <<<PROMPT
Eres un experto en gestión de inventarios y compras para empresas en Costa Rica.
Analiza los siguientes productos con bajo stock y genera recomendaciones de compra priorizadas.

Considera:
1. Urgencia basada en días de stock restante
2. Volumen de ventas histórico
3. Optimización de costos (consolidar pedidos a mismo proveedor si es posible)
4. Temporada actual (estamos en {$context['mes_actual']})

Productos con bajo stock:
{$context['productos_texto']}

Genera un plan de compras priorizado en formato JSON con la siguiente estructura:
{
    "prioridad_inmediata": [productos para comprar hoy],
    "proximos_7_dias": [productos para comprar esta semana],
    "proximos_30_dias": [productos para planificar],
    "recomendaciones_generales": ["recomendación 1", "recomendación 2"]
}

Cada producto debe incluir: codigo, nombre, cantidad_sugerida, razon.
PROMPT;

            $response = $openAI->chat($prompt, [
                'role' => 'inventory_analyst',
                'response_format' => 'json',
            ]);

            $recommendations = json_decode($response['content'], true);

            if (!$recommendations) {
                return $this->fallbackRecommendations($alerts['alertas']);
            }

            return [
                'success' => true,
                'generado_por' => 'ia',
                'fecha' => Carbon::now()->toIso8601String(),
                'recomendaciones' => $recommendations,
                'resumen_alertas' => $alerts['resumen'],
            ];
        } catch (\Exception $e) {
            Log::warning('Error generando recomendaciones con IA, usando fallback', [
                'error' => $e->getMessage(),
            ]);

            $alerts = $this->getLowStockAlerts($empresaId, 50, $config);

            return $this->fallbackRecommendations($alerts['alertas'] ?? []);
        }
    }

    /**
     * @param array<int, array<string, mixed>> $alerts
     * @return array<string, mixed>
     */
    private function buildPurchaseContext(array $alerts): array
    {
        $productosTexto = '';
        foreach ($alerts as $alert) {
            $productosTexto .= "- {$alert['codigo']}: {$alert['nombre']} | Stock: {$alert['stock_actual']} | ";
            $productosTexto .= "Promedio diario: {$alert['promedio_diario']} | Días stock: {$alert['dias_stock']} | ";
            $productosTexto .= "Nivel: {$alert['nivel_alerta']}\n";
        }

        $date = Carbon::now();
        $date->setLocale('es');

        return [
            'mes_actual' => $date->monthName,
            'productos_texto' => $productosTexto,
            'total_productos' => count($alerts),
        ];
    }

    /**
     * @param array<int, array<string, mixed>> $alerts
     * @return array<string, mixed>
     */
    private function fallbackRecommendations(array $alerts): array
    {
        $prioridadInmediata = [];
        $proximos7Dias = [];
        $proximos30Dias = [];

        foreach ($alerts as $alert) {
            $item = [
                'codigo' => $alert['codigo'],
                'nombre' => $alert['nombre'],
                'cantidad_sugerida' => $alert['cantidad_sugerida'],
                'razon' => $alert['mensaje'],
            ];

            switch ($alert['nivel_alerta']) {
                case 'critico':
                    $prioridadInmediata[] = $item;
                    break;
                case 'alto':
                    $proximos7Dias[] = $item;
                    break;
                default:
                    $proximos30Dias[] = $item;
            }
        }

        return [
            'success' => true,
            'generado_por' => 'reglas',
            'fecha' => Carbon::now()->toIso8601String(),
            'recomendaciones' => [
                'prioridad_inmediata' => $prioridadInmediata,
                'proximos_7_dias' => $proximos7Dias,
                'proximos_30_dias' => $proximos30Dias,
                'recomendaciones_generales' => [
                    'Revisar proveedores para productos críticos',
                    'Considerar establecer stock mínimo para productos sin configurar',
                    'Analizar patrones de venta estacionales',
                ],
            ],
        ];
    }
}
