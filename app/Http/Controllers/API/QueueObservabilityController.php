<?php

declare(strict_types=1);

namespace App\Http\Controllers\API;

use App\Http\Controllers\Controller;
use App\Http\Requests\RetryFailedJobsRequest;
use App\Services\QueueObservabilityService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use OpenApi\Attributes as OA;

/**
 * Controlador de observabilidad y operación de colas asíncronas (FASE 28).
 */
class QueueObservabilityController extends Controller
{
    public function __construct(
        private readonly QueueObservabilityService $queueService
    ) {
    }

    #[OA\Get(
        path: '/api/observabilidad/colas',
        operationId: 'obtenerEstadoColas',
        summary: 'Consultar profundidad de colas del ecosistema y jobs fallidos recientes',
        description: 'Retorna el estado operacional de las 7 colas de Senselab (hacienda, webhooks, emails, reports, imports, maintenance, default) y los últimos failed_jobs sanitizados.',
        security: [['sanctum' => []]],
        tags: ['Observabilidad'],
        parameters: [
            new OA\Parameter(name: 'limit', in: 'query', required: false, schema: new OA\Schema(type: 'integer', default: 20)),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Estado de colas obtenido exitosamente'),
            new OA\Response(response: 403, description: 'Sin permiso ver-configuracion'),
        ]
    )]
    public function index(Request $request): JsonResponse
    {
        $limit = (int) $request->query('limit', 20);

        return response()->json([
            'success' => true,
            'data' => $this->queueService->obtenerEstado($limit),
        ]);
    }

    #[OA\Post(
        path: '/api/observabilidad/colas/reintentar',
        operationId: 'reintentarJobsFallidos',
        summary: 'Reintentar uno o todos los jobs fallidos',
        security: [['sanctum' => []]],
        tags: ['Observabilidad'],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                properties: [
                    new OA\Property(property: 'uuid', type: 'string', nullable: true, example: '9d5c8a72-1f4e-4b3e-8d12-123456789abc'),
                    new OA\Property(property: 'all', type: 'boolean', nullable: true, example: false),
                ]
            )
        ),
        responses: [
            new OA\Response(response: 200, description: 'Reintento solicitado correctamente'),
            new OA\Response(response: 403, description: 'Sin permiso editar-configuracion'),
            new OA\Response(response: 422, description: 'Debe indicar uuid o all=true'),
        ]
    )]
    public function retry(RetryFailedJobsRequest $request): JsonResponse
    {
        $validated = $request->validated();
        $result = $this->queueService->reintentar(
            isset($validated['uuid']) ? (string) $validated['uuid'] : null,
            filter_var($validated['all'] ?? false, FILTER_VALIDATE_BOOL)
        );

        return response()->json([
            'success' => $result['exit_code'] === 0,
            'message' => $result['message'],
            'data' => $result,
        ]);
    }

    #[OA\Delete(
        path: '/api/observabilidad/colas/fallidos/{uuid}',
        operationId: 'eliminarJobFallido',
        summary: 'Descartar un job fallido específico por UUID',
        security: [['sanctum' => []]],
        tags: ['Observabilidad'],
        parameters: [
            new OA\Parameter(name: 'uuid', in: 'path', required: true, schema: new OA\Schema(type: 'string')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Job fallido eliminado'),
            new OA\Response(response: 404, description: 'Job fallido no encontrado'),
        ]
    )]
    public function forget(string $uuid): JsonResponse
    {
        if (! $this->queueService->eliminarFallido($uuid)) {
            return response()->json([
                'success' => false,
                'message' => "Job fallido {$uuid} no encontrado.",
            ], 404);
        }

        return response()->json([
            'success' => true,
            'message' => "Job fallido {$uuid} eliminado correctamente.",
        ]);
    }
}
