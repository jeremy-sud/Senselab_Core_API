<?php

declare(strict_types=1);

namespace App\Http\Controllers\API;

use App\Http\Controllers\Controller;
use App\Http\Requests\OverrideTenantPlanRequest;
use App\Models\Usuario;
use App\Services\PlatformAdminService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use OpenApi\Attributes as OA;

/**
 * Controlador de la consola global de plataforma para Super Administradores.
 *
 * Usa el prefijo `/api/v5/platform/*` para evitar falsos bloqueos WAF sobre `/admin`.
 */
class PlatformAdminController extends Controller
{
    public function __construct(
        private readonly PlatformAdminService $platformAdminService
    ) {
    }

    #[OA\Get(
        path: '/api/v5/platform/users',
        operationId: 'platformListUsers',
        summary: 'Listar directorio global de inquilinos y usuarios (Super Administrador)',
        security: [['sanctum' => []]],
        tags: ['Plataforma'],
        responses: [
            new OA\Response(response: 200, description: 'Listado de usuarios e inquilinos del ecosistema'),
            new OA\Response(response: 401, description: 'No autenticado'),
            new OA\Response(response: 403, description: 'Requiere rol Super Administrador'),
        ]
    )]
    public function listUsers(Request $request): JsonResponse
    {
        /** @var Usuario $actor */
        $actor = $request->user();

        return response()->json($this->platformAdminService->listUsers($actor));
    }

    #[OA\Get(
        path: '/api/v5/platform/activity',
        operationId: 'platformListActivity',
        summary: 'Listar bitácora global de actividad del ecosistema (Super Administrador)',
        security: [['sanctum' => []]],
        tags: ['Plataforma'],
        parameters: [
            new OA\Parameter(name: 'limit', in: 'query', required: false, schema: new OA\Schema(type: 'integer', default: 50)),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Eventos recientes de auditoría del ecosistema'),
            new OA\Response(response: 401, description: 'No autenticado'),
            new OA\Response(response: 403, description: 'Requiere rol Super Administrador'),
        ]
    )]
    public function listActivity(Request $request): JsonResponse
    {
        /** @var Usuario $actor */
        $actor = $request->user();
        $limit = (int) $request->query('limit', 50);

        return response()->json($this->platformAdminService->listActivity($actor, $limit));
    }

    #[OA\Post(
        path: '/api/v5/platform/users/{tenantId}/override',
        operationId: 'platformOverrideTenantPlan',
        summary: 'Modificar plan o estado de un inquilino (Super Administrador)',
        security: [['sanctum' => []]],
        tags: ['Plataforma'],
        parameters: [
            new OA\Parameter(name: 'tenantId', in: 'path', required: true, schema: new OA\Schema(type: 'string', example: 'sl_tenant_000002')),
        ],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['plan', 'plan_status'],
                properties: [
                    new OA\Property(property: 'plan', type: 'string', enum: ['free', 'starter', 'pro', 'business', 'enterprise'], example: 'pro'),
                    new OA\Property(property: 'plan_status', type: 'string', enum: ['active', 'suspended'], example: 'active'),
                ]
            )
        ),
        responses: [
            new OA\Response(response: 200, description: 'Plan/estado actualizado; retorna listado actualizado'),
            new OA\Response(response: 401, description: 'No autenticado'),
            new OA\Response(response: 403, description: 'Requiere rol Super Administrador'),
            new OA\Response(response: 404, description: 'Inquilino no encontrado'),
            new OA\Response(response: 422, description: 'Datos inválidos o intento de suspender cuenta fundadora'),
        ]
    )]
    public function overrideTenantPlan(OverrideTenantPlanRequest $request, string $tenantId): JsonResponse
    {
        /** @var array{plan: string, plan_status: string} $validated */
        $validated = $request->validated();

        /** @var Usuario $actor */
        $actor = $request->user();

        return response()->json(
            $this->platformAdminService->overrideTenantPlan(
                $actor,
                $tenantId,
                $validated['plan'],
                $validated['plan_status'],
                $request->ip()
            )
        );
    }
}
