<?php

declare(strict_types=1);

namespace App\Http\Controllers\API\AI;

use App\Http\Controllers\Controller;
use App\Http\Requests\AI\BankReconciliationSuggestionRequest;
use App\Http\Resources\AiBatchJobResource;
use App\Models\Usuario;
use App\Services\AI\AiBatchJobService;
use App\Services\AI\AiFinOpsService;
use App\Services\AI\AiReconciliationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use OpenApi\Attributes as OA;

/**
 * Controlador de Plataforma IA Enterprise (FASE 71):
 * - FinOps durable (`GET /api/ai/finops/usage`)
 * - Polling de trabajos asíncronos (`GET /api/ai/jobs/{jobUuid}`)
 * - Auto-conciliación IA bancaria y categorización contable de FE recibidos
 */
#[OA\Tag(
    name: 'AI - Plataforma & FinOps',
    description: 'FinOps durable de IA, polling de trabajos asíncronos en lote y sugerencias IA de conciliación bancaria/FE'
)]
class AiPlatformController extends Controller
{
    public function __construct(
        private readonly AiFinOpsService $finOpsService,
        private readonly AiBatchJobService $batchJobService,
        private readonly AiReconciliationService $reconciliationService,
    ) {
    }

    #[OA\Get(
        path: '/api/ai/finops/usage',
        operationId: 'getAiFinOpsUsage',
        summary: 'Consultar consumo y costos FinOps de IA del inquilino',
        description: 'Retorna tokens consumidos, tasa de cache_hit, latencia promedio, costo USD estimado y desglose por módulo/modelo desde ai_usage_logs.',
        security: [['sanctum' => []]],
        tags: ['AI - Plataforma & FinOps'],
        parameters: [
            new OA\Parameter(name: 'month', in: 'query', required: false, description: 'Mes en formato YYYY-MM (por defecto mes actual)', schema: new OA\Schema(type: 'string', example: '2027-01')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Resumen FinOps mensual del inquilino'),
            new OA\Response(response: 401, description: 'No autenticado'),
            new OA\Response(response: 403, description: 'Sin permiso ver-ia'),
        ]
    )]
    public function finopsUsage(Request $request): JsonResponse
    {
        /** @var Usuario $user */
        $user = $request->user();
        $month = $request->query('month');

        $summary = $this->finOpsService->getTenantUsageSummary(
            (int) $user->empresa_id,
            is_string($month) ? $month : null
        );

        return $this->successResponse($summary);
    }

    #[OA\Get(
        path: '/api/ai/jobs/{jobUuid}',
        operationId: 'getAiBatchJobStatus',
        summary: 'Consultar estado y resultados de un lote IA asíncrono',
        security: [['sanctum' => []]],
        tags: ['AI - Plataforma & FinOps'],
        parameters: [
            new OA\Parameter(name: 'jobUuid', in: 'path', required: true, schema: new OA\Schema(type: 'string', format: 'uuid')),
        ],
        responses: [
            new OA\Response(
                response: 200,
                description: 'Estado del trabajo asíncrono IA',
                content: new OA\JsonContent(
                    properties: [
                        new OA\Property(property: 'success', type: 'boolean', example: true),
                        new OA\Property(property: 'data', ref: '#/components/schemas/AiBatchJob'),
                    ]
                )
            ),
            new OA\Response(response: 401, description: 'No autenticado'),
            new OA\Response(response: 404, description: 'Trabajo no encontrado'),
        ]
    )]
    public function showBatchJob(Request $request, string $jobUuid): JsonResponse
    {
        /** @var Usuario $user */
        $user = $request->user();
        $job = $this->batchJobService->findForTenant((int) $user->empresa_id, $jobUuid);

        if ($job === null) {
            return response()->json([
                'success' => false,
                'message' => 'Trabajo de lote IA no encontrado.',
            ], 404);
        }

        return response()->json([
            'success' => true,
            'data' => new AiBatchJobResource($job),
        ]);
    }

    #[OA\Post(
        path: '/api/ai/reconciliation/bank-suggestions',
        operationId: 'suggestAiBankReconciliation',
        summary: 'Sugerir cruces IA para conciliación bancaria',
        description: 'Cruza líneas pendientes de extractos_bancarios_lineas contra movimientos_bancarios mediante heurística determinista + Gemini Structured Output (sin mutar libros).',
        security: [['sanctum' => []]],
        tags: ['AI - Plataforma & FinOps'],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['cuenta_bancaria_id'],
                properties: [
                    new OA\Property(property: 'cuenta_bancaria_id', type: 'integer', example: 1),
                    new OA\Property(property: 'limit', type: 'integer', minimum: 1, maximum: 100, default: 30),
                    new OA\Property(property: 'use_ai', type: 'boolean', default: true),
                ]
            )
        ),
        responses: [
            new OA\Response(response: 200, description: 'Sugerencias de conciliación bancaria generadas'),
            new OA\Response(response: 401, description: 'No autenticado'),
            new OA\Response(response: 404, description: 'Cuenta bancaria no encontrada'),
            new OA\Response(response: 422, description: 'Validación fallida'),
        ]
    )]
    public function suggestBankReconciliation(BankReconciliationSuggestionRequest $request): JsonResponse
    {
        /** @var Usuario $user */
        $user = $request->user();
        $validated = $request->validated();

        $result = $this->reconciliationService->suggestBankMatches(
            empresaId: (int) $user->empresa_id,
            cuentaBancariaId: (int) $validated['cuenta_bancaria_id'],
            limit: (int) ($validated['limit'] ?? 30),
            useAi: (bool) ($validated['use_ai'] ?? true),
        );

        return $this->successResponse($result);
    }

    #[OA\Post(
        path: '/api/ai/reconciliation/fe-categorize/{comprobanteRecibidoId}',
        operationId: 'suggestAiFeCategorization',
        summary: 'Sugerir categorización contable IA para comprobante FE recibido',
        description: 'Sugiere la cuenta contable del catálogo del inquilino y la condición de impuesto DGT (01-05) para un comprobante electrónico recibido.',
        security: [['sanctum' => []]],
        tags: ['AI - Plataforma & FinOps'],
        parameters: [
            new OA\Parameter(name: 'comprobanteRecibidoId', in: 'path', required: true, schema: new OA\Schema(type: 'integer')),
        ],
        requestBody: new OA\RequestBody(
            required: false,
            content: new OA\JsonContent(
                properties: [
                    new OA\Property(property: 'use_ai', type: 'boolean', default: true),
                ]
            )
        ),
        responses: [
            new OA\Response(response: 200, description: 'Sugerencia contable generada'),
            new OA\Response(response: 401, description: 'No autenticado'),
            new OA\Response(response: 404, description: 'Comprobante recibido no encontrado'),
        ]
    )]
    public function suggestFeCategorization(Request $request, int $comprobanteRecibidoId): JsonResponse
    {
        /** @var Usuario $user */
        $user = $request->user();

        $result = $this->reconciliationService->suggestFeCategorization(
            empresaId: (int) $user->empresa_id,
            comprobanteRecibidoId: $comprobanteRecibidoId,
            useAi: $request->boolean('use_ai', true),
        );

        return $this->successResponse($result);
    }
}
