<?php

declare(strict_types=1);

namespace App\Http\Controllers\API\AI;

use App\Http\Controllers\Controller;
use App\Services\AI\PredictionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use OpenApi\Attributes as OA;

#[OA\Tag(
    name: 'AI - Predicciones',
    description: 'Endpoints para predicción de demanda e inventario usando IA'
)]
class PredictionController extends Controller
{
    public function __construct(
        private PredictionService $predictionService
    ) {
    }

    #[OA\Get(
        path: '/api/ai/predictions/product/{productoId}',
        operationId: 'predictProductDemand',
        summary: 'Predicción de demanda para un producto',
        description: 'Genera predicción de demanda basada en historial de ventas',
        security: [['sanctum' => []]],
        tags: ['AI - Predicciones'],
        parameters: [
            new OA\Parameter(name: 'productoId', in: 'path', required: true, description: 'ID del producto', schema: new OA\Schema(type: 'integer')),
            new OA\Parameter(name: 'days', in: 'query', required: false, description: 'Días a predecir (default: 30)', schema: new OA\Schema(type: 'integer', default: 30)),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Predicción generada exitosamente'),
            new OA\Response(response: 401, description: 'No autenticado'),
            new OA\Response(response: 404, description: 'Producto no encontrado'),
            new OA\Response(response: 422, description: 'Datos insuficientes para predicción'),
        ]
    )]
    public function predictProduct(Request $request, int $productoId): JsonResponse
    {
        $user = $this->authenticatedUser($request);
        $days = (int)$request->input('days', 30);

        if ($days < 1 || $days > 365) {
            return response()->json([
                'success' => false,
                'error' => 'El rango de días debe estar entre 1 y 365',
            ], 422);
        }

        $prediction = $this->predictionService
            ->setEmpresa($user->empresa_id)
            ->predictProductDemand($productoId, $days);

        if (!$prediction['success']) {
            $statusCode = isset($prediction['error']) && str_contains($prediction['error'], 'no encontrado')
                ? 404
                : 422;
            return response()->json($prediction, $statusCode);
        }

        return response()->json($prediction);
    }

    #[OA\Get(
        path: '/api/ai/predictions/alerts',
        operationId: 'getLowStockAlerts',
        summary: 'Alertas de stock bajo',
        description: 'Lista productos con stock bajo que requieren reabastecimiento',
        security: [['sanctum' => []]],
        tags: ['AI - Predicciones'],
        parameters: [
            new OA\Parameter(name: 'limit', in: 'query', required: false, description: 'Número máximo de alertas (default: 20)', schema: new OA\Schema(type: 'integer', default: 20)),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Alertas obtenidas exitosamente'),
            new OA\Response(response: 401, description: 'No autenticado'),
        ]
    )]
    public function alerts(Request $request): JsonResponse
    {
        $user = $this->authenticatedUser($request);
        $limit = (int)$request->input('limit', 20);

        $limit = max(1, min(100, $limit));

        $alerts = $this->predictionService
            ->setEmpresa($user->empresa_id)
            ->getLowStockAlerts($limit);

        return response()->json($alerts);
    }

    #[OA\Get(
        path: '/api/ai/predictions/recommendations',
        operationId: 'getPurchaseRecommendations',
        summary: 'Recomendaciones de compra',
        description: 'Genera recomendaciones de compra priorizadas usando IA',
        security: [['sanctum' => []]],
        tags: ['AI - Predicciones'],
        responses: [
            new OA\Response(response: 200, description: 'Recomendaciones generadas exitosamente'),
            new OA\Response(response: 401, description: 'No autenticado'),
        ]
    )]
    public function recommendations(Request $request): JsonResponse
    {
        $user = $this->authenticatedUser($request);

        $recommendations = $this->predictionService
            ->setEmpresa($user->empresa_id)
            ->generatePurchaseRecommendations();

        return response()->json($recommendations);
    }

    #[OA\Get(
        path: '/api/ai/predictions/trends',
        operationId: 'getSalesTrends',
        summary: 'Análisis de tendencias de ventas',
        description: 'Analiza tendencias de ventas por categoría',
        security: [['sanctum' => []]],
        tags: ['AI - Predicciones'],
        parameters: [
            new OA\Parameter(name: 'months', in: 'query', required: false, description: 'Meses de historial a analizar (default: 6)', schema: new OA\Schema(type: 'integer', default: 6)),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Tendencias analizadas exitosamente'),
            new OA\Response(response: 401, description: 'No autenticado'),
        ]
    )]
    public function trends(Request $request): JsonResponse
    {
        $user = $this->authenticatedUser($request);
        $months = (int)$request->input('months', 6);

        $months = max(1, min(24, $months));

        $trends = $this->predictionService
            ->setEmpresa($user->empresa_id)
            ->analyzeSalesTrends($months);

        return response()->json($trends);
    }

    #[OA\Get(
        path: '/api/ai/predictions/revenue',
        operationId: 'predictRevenue',
        summary: 'Predicción de ingresos',
        description: 'Predice ingresos para el próximo período',
        security: [['sanctum' => []]],
        tags: ['AI - Predicciones'],
        parameters: [
            new OA\Parameter(name: 'days', in: 'query', required: false, description: 'Días a predecir (default: 30)', schema: new OA\Schema(type: 'integer', default: 30)),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Predicción generada exitosamente'),
            new OA\Response(response: 401, description: 'No autenticado'),
            new OA\Response(response: 422, description: 'Historial insuficiente'),
        ]
    )]
    public function revenue(Request $request): JsonResponse
    {
        $user = $this->authenticatedUser($request);
        $days = (int)$request->input('days', 30);

        $days = max(1, min(365, $days));

        $prediction = $this->predictionService
            ->setEmpresa($user->empresa_id)
            ->predictRevenue($days);

        if (!$prediction['success']) {
            return response()->json($prediction, 422);
        }

        return response()->json($prediction);
    }

    #[OA\Get(
        path: '/api/ai/predictions/dashboard',
        operationId: 'getPredictionsDashboard',
        summary: 'Dashboard de predicciones',
        description: 'Resumen ejecutivo con todas las métricas de predicción',
        security: [['sanctum' => []]],
        tags: ['AI - Predicciones'],
        responses: [
            new OA\Response(response: 200, description: 'Dashboard generado exitosamente'),
            new OA\Response(response: 401, description: 'No autenticado'),
        ]
    )]
    public function dashboard(Request $request): JsonResponse
    {
        $user = $this->authenticatedUser($request);

        $service = $this->predictionService->setEmpresa($user->empresa_id);

        // Obtener todas las métricas en paralelo conceptualmente
        $alerts = $service->getLowStockAlerts(10);
        $revenue = $service->predictRevenue(30);
        $trends = $service->analyzeSalesTrends(3);

        return response()->json([
            'success' => true,
            'alertas_inventario' => [
                'total' => $alerts['total_alertas'] ?? 0,
                'resumen' => $alerts['resumen'] ?? [],
                'productos_criticos' => array_slice(
                    array_filter($alerts['alertas'] ?? [], fn ($a) => $a['nivel_alerta'] === 'critico'),
                    0,
                    5
                ),
            ],
            'prediccion_ingresos' => $revenue['success'] ? [
                'estimado_30_dias' => $revenue['prediccion']['ingreso_estimado'] ?? 0,
                'tendencia' => $revenue['estadisticas']['direccion'] ?? 'desconocida',
                'mejor_dia' => (\Illuminate\Support\Arr::first(
                    is_array($revenue['analisis_semanal'] ?? null) ? $revenue['analisis_semanal'] : [],
                    static fn (mixed $item): bool => is_array($item) && ($item['mejor_dia'] ?? false) === true
                ))['dia'] ?? null,
            ] : [
                'mensaje' => $revenue['error'] ?? 'No disponible',
            ],
            'tendencias_categorias' => [
                'periodo_meses' => 3,
                'top_crecimiento' => $trends['top_crecimiento'] ?? [],
                'top_decrecimiento' => $trends['top_decrecimiento'] ?? [],
            ],
            'generado_en' => now()->toIso8601String(),
        ]);
    }
}
