<?php

declare(strict_types=1);

namespace App\Http\Controllers\API;

use App\Http\Controllers\Controller;
use App\Services\Observability\DeprecationTelemetryService;
use Illuminate\Http\JsonResponse;
use OpenApi\Attributes as OA;

/**
 * Controlador de diagnóstico Pre-Sunset para los 14 alias deprecados de ADR-002 (FASE 62.3 — TD-08).
 */
class DeprecationObservabilityController extends Controller
{
    public function __construct(
        private readonly DeprecationTelemetryService $deprecationTelemetry,
    ) {
    }

    #[OA\Get(
        path: '/api/observabilidad/deprecations',
        operationId: 'obtenerTelemetriaDeprecaciones',
        summary: 'Consultar telemetría pre-Sunset de alias deprecados (ADR-002)',
        description: 'Reporta los hits acumulados, inquilinos activos y días restantes hasta el apagado oficial (2027-03-14) de los 14 patrones de alias deprecados RFC 8594/9745.',
        security: [['sanctum' => []]],
        tags: ['Observabilidad'],
        responses: [
            new OA\Response(
                response: 200,
                description: 'Diagnóstico de alias deprecados obtenido exitosamente',
                content: new OA\JsonContent(
                    properties: [
                        new OA\Property(property: 'success', type: 'boolean', example: true),
                        new OA\Property(
                            property: 'data',
                            type: 'object',
                            properties: [
                                new OA\Property(property: 'sunset_date', type: 'string', format: 'date-time', example: '2027-03-14T23:59:59Z'),
                                new OA\Property(property: 'days_until_sunset', type: 'integer', example: 75),
                                new OA\Property(property: 'total_tracked_aliases', type: 'integer', example: 14),
                                new OA\Property(property: 'active_aliases_count', type: 'integer', example: 0),
                                new OA\Property(property: 'total_hits', type: 'integer', example: 0),
                                new OA\Property(property: 'ready_for_sunset', type: 'boolean', example: true),
                                new OA\Property(
                                    property: 'aliases',
                                    type: 'array',
                                    items: new OA\Items(
                                        type: 'object',
                                        properties: [
                                            new OA\Property(property: 'pattern', type: 'string', example: 'api/user'),
                                            new OA\Property(property: 'successor', type: 'string', example: '/api/me'),
                                            new OA\Property(property: 'hits', type: 'integer', example: 0),
                                            new OA\Property(property: 'active_tenants_count', type: 'integer', example: 0),
                                            new OA\Property(property: 'active_tenant_ids', type: 'array', items: new OA\Items(type: 'integer')),
                                            new OA\Property(property: 'last_hit_at', type: 'string', format: 'date-time', nullable: true),
                                        ]
                                    )
                                ),
                            ]
                        ),
                    ]
                )
            ),
            new OA\Response(response: 401, description: 'No autenticado'),
            new OA\Response(response: 403, description: 'Sin permiso ver-configuracion'),
        ]
    )]
    public function index(): JsonResponse
    {
        return $this->successResponse($this->deprecationTelemetry->getSummary());
    }
}
