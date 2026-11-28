<?php

declare(strict_types=1);

namespace App\Http\Controllers\API;

use App\Http\Controllers\Controller;
use App\Models\Usuario;
use App\Services\TenantPortalService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use OpenApi\Attributes as OA;

/**
 * Controlador del Portal B2B del Inquilino (portal.scisenselab.com).
 *
 * Delega el 100% de la lógica de negocio a `TenantPortalService` con datos
 * persistidos reales (cero mocks, cero closures en rutas).
 */
class TenantPortalController extends Controller
{
    public function __construct(
        private readonly TenantPortalService $portalService
    ) {}

    #[OA\Get(
        path: '/api/v5/tenant/webhooks',
        operationId: 'portalListTenantWebhooks',
        summary: 'Listar webhooks del inquilino',
        security: [['sanctum' => []]],
        tags: ['Portal B2B'],
        responses: [
            new OA\Response(response: 200, description: 'Lista de webhooks del inquilino'),
            new OA\Response(response: 401, description: 'No autenticado'),
        ]
    )]
    public function listWebhooks(Request $request): JsonResponse
    {
        /** @var Usuario $user */
        $user = $request->user();

        return response()->json($this->portalService->listWebhooks((int) $user->empresa_id));
    }

    #[OA\Post(
        path: '/api/v5/tenant/webhooks',
        operationId: 'portalCreateTenantWebhook',
        summary: 'Registrar un nuevo webhook para el inquilino',
        security: [['sanctum' => []]],
        tags: ['Portal B2B'],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['url', 'events'],
                properties: [
                    new OA\Property(property: 'name', type: 'string', maxLength: 100, nullable: true),
                    new OA\Property(property: 'url', type: 'string', format: 'uri', example: 'https://miempresa.com/webhooks/senselab'),
                    new OA\Property(property: 'events', type: 'array', items: new OA\Items(type: 'string', example: 'venta.creada')),
                    new OA\Property(property: 'active', type: 'boolean', example: true),
                ]
            )
        ),
        responses: [
            new OA\Response(response: 201, description: 'Webhook creado (incluye secret una sola vez)'),
            new OA\Response(response: 422, description: 'Datos inválidos'),
        ]
    )]
    public function storeWebhook(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['nullable', 'string', 'max:100'],
            'url' => ['required', 'url', 'max:500'],
            'events' => ['required', 'array', 'min:1'],
            'events.*' => ['required', 'string', 'max:100'],
            'active' => ['sometimes', 'boolean'],
        ]);

        /** @var Usuario $user */
        $user = $request->user();

        $created = $this->portalService->createWebhook((int) $user->empresa_id, $validated);

        return response()->json($created, 201);
    }

    #[OA\Put(
        path: '/api/v5/tenant/webhooks/{id}',
        operationId: 'portalUpdateTenantWebhook',
        summary: 'Actualizar un webhook del inquilino',
        security: [['sanctum' => []]],
        tags: ['Portal B2B'],
        parameters: [
            new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Webhook actualizado'),
            new OA\Response(response: 404, description: 'Webhook no encontrado'),
        ]
    )]
    public function updateWebhook(Request $request, string $id): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['sometimes', 'string', 'max:100'],
            'url' => ['sometimes', 'url', 'max:500'],
            'events' => ['sometimes', 'array', 'min:1'],
            'events.*' => ['required', 'string', 'max:100'],
            'active' => ['sometimes', 'boolean'],
        ]);

        /** @var Usuario $user */
        $user = $request->user();

        $updated = $this->portalService->updateWebhook((int) $user->empresa_id, (int) $id, $validated);
        if (! $updated) {
            return response()->json(['success' => false, 'message' => 'Webhook no encontrado.'], 404);
        }

        return response()->json([
            'success' => true,
            'message' => 'Webhook actualizado correctamente.',
            'data' => $updated,
        ]);
    }

    #[OA\Delete(
        path: '/api/v5/tenant/webhooks/{id}',
        operationId: 'portalDeleteTenantWebhook',
        summary: 'Eliminar un webhook del inquilino',
        security: [['sanctum' => []]],
        tags: ['Portal B2B'],
        parameters: [
            new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Webhook eliminado'),
            new OA\Response(response: 404, description: 'Webhook no encontrado'),
        ]
    )]
    public function destroyWebhook(Request $request, string $id): JsonResponse
    {
        /** @var Usuario $user */
        $user = $request->user();

        if (! $this->portalService->deleteWebhook((int) $user->empresa_id, (int) $id)) {
            return response()->json(['success' => false, 'message' => 'Webhook no encontrado.'], 404);
        }

        return response()->json(['success' => true, 'message' => 'Webhook eliminado correctamente.']);
    }

    #[OA\Post(
        path: '/api/v5/tenant/webhooks/{id}/test',
        operationId: 'portalTestTenantWebhook',
        summary: 'Enviar evento de prueba real al webhook',
        security: [['sanctum' => []]],
        tags: ['Portal B2B'],
        parameters: [
            new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Resultado de la prueba de conectividad'),
            new OA\Response(response: 404, description: 'Webhook no encontrado'),
        ]
    )]
    public function testWebhook(Request $request, string $id): JsonResponse
    {
        /** @var Usuario $user */
        $user = $request->user();

        $outcome = $this->portalService->testWebhook((int) $user->empresa_id, (int) $id);
        if (! $outcome['found']) {
            return response()->json(['success' => false, 'message' => 'Webhook no encontrado.'], 404);
        }

        $result = $outcome['result'] ?? ['exitoso' => false, 'codigo_respuesta' => null, 'latencia_ms' => null, 'error' => null];

        return response()->json([
            'success' => $result['exitoso'],
            'message' => $result['exitoso']
                ? 'Evento de prueba entregado correctamente.'
                : ('Fallo al entregar el evento de prueba: ' . ($result['error'] ?? 'error desconocido')),
            'data' => $result,
        ]);
    }

    #[OA\Get(
        path: '/api/v5/tenant/sessions',
        operationId: 'portalListTenantSessions',
        summary: 'Listar sesiones y tokens activos del usuario autenticado',
        security: [['sanctum' => []]],
        tags: ['Portal B2B'],
        responses: [
            new OA\Response(response: 200, description: 'Sesiones activas del usuario'),
            new OA\Response(response: 401, description: 'No autenticado'),
        ]
    )]
    public function listSessions(Request $request): JsonResponse
    {
        /** @var Usuario $user */
        $user = $request->user();
        $currentToken = $user->currentAccessToken();
        $currentTokenId = is_object($currentToken) && isset($currentToken->id) ? (int) $currentToken->id : null;

        return response()->json(
            $this->portalService->listSessions($user, $currentTokenId, $request->ip())
        );
    }

    #[OA\Post(
        path: '/api/v5/tenant/sessions/{id}/revoke',
        operationId: 'portalRevokeTenantSession',
        summary: 'Revocar una sesión o token activo del usuario',
        security: [['sanctum' => []]],
        tags: ['Portal B2B'],
        parameters: [
            new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'string', example: 'token_12')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Sesión revocada'),
            new OA\Response(response: 404, description: 'Sesión no encontrada'),
        ]
    )]
    public function revokeSession(Request $request, string $id): JsonResponse
    {
        /** @var Usuario $user */
        $user = $request->user();

        if (! $this->portalService->revokeSession($user, $id)) {
            return response()->json(['success' => false, 'message' => 'Sesión no encontrada.'], 404);
        }

        return response()->json(['success' => true, 'message' => "Sesión {$id} revocada correctamente."]);
    }

    #[OA\Get(
        path: '/api/v5/tenant/security-logs',
        operationId: 'portalListSecurityLogs',
        summary: 'Listar bitácora de auditoría y seguridad del inquilino',
        security: [['sanctum' => []]],
        tags: ['Portal B2B'],
        parameters: [
            new OA\Parameter(name: 'limit', in: 'query', required: false, schema: new OA\Schema(type: 'integer', default: 50)),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Registros de auditoría filtrados por inquilino'),
            new OA\Response(response: 401, description: 'No autenticado'),
        ]
    )]
    public function listSecurityLogs(Request $request): JsonResponse
    {
        /** @var Usuario $user */
        $user = $request->user();
        $limit = (int) $request->query('limit', 50);

        return response()->json($this->portalService->listSecurityLogs((int) $user->empresa_id, $limit));
    }

    #[OA\Get(
        path: '/api/v5/tenant/branding',
        operationId: 'portalGetTenantBranding',
        summary: 'Obtener configuración de marca y datos fiscales del inquilino',
        security: [['sanctum' => []]],
        tags: ['Portal B2B'],
        responses: [
            new OA\Response(response: 200, description: 'Configuración de branding actual'),
            new OA\Response(response: 401, description: 'No autenticado'),
        ]
    )]
    public function getBranding(Request $request): JsonResponse
    {
        /** @var Usuario $user */
        $user = $request->user();

        return response()->json($this->portalService->getBranding($user));
    }

    #[OA\Post(
        path: '/api/v5/tenant/branding',
        operationId: 'portalUpdateTenantBranding',
        summary: 'Actualizar branding y datos corporativos del inquilino',
        security: [['sanctum' => []]],
        tags: ['Portal B2B'],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['company_name', 'identificacion', 'actividad_economica', 'direccion'],
                properties: [
                    new OA\Property(property: 'company_name', type: 'string', maxLength: 255),
                    new OA\Property(property: 'identificacion', type: 'string', maxLength: 100),
                    new OA\Property(property: 'actividad_economica', type: 'string', maxLength: 255),
                    new OA\Property(property: 'direccion', type: 'string', maxLength: 500),
                    new OA\Property(property: 'primary_color', type: 'string', maxLength: 20, nullable: true),
                    new OA\Property(property: 'logo_url', type: 'string', maxLength: 2048, nullable: true),
                ]
            )
        ),
        responses: [
            new OA\Response(response: 200, description: 'Branding actualizado'),
            new OA\Response(response: 403, description: 'Sin permiso editar-empresas'),
            new OA\Response(response: 422, description: 'Validación fallida'),
        ]
    )]
    public function updateBranding(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'company_name' => ['required', 'string', 'max:255'],
            'identificacion' => ['required', 'string', 'max:100'],
            'actividad_economica' => ['required', 'string', 'max:255'],
            'direccion' => ['required', 'string', 'max:500'],
            'primary_color' => ['nullable', 'string', 'max:20'],
            'logo_url' => ['nullable', 'string', 'max:2048'],
        ]);

        /** @var Usuario $user */
        $user = $request->user();

        return response()->json($this->portalService->updateBranding($user, $validated));
    }

    #[OA\Get(
        path: '/api/v5/tenant/invoices',
        operationId: 'portalListTenantInvoices',
        summary: 'Listar facturas/ventas emitidas del inquilino con paginación',
        security: [['sanctum' => []]],
        tags: ['Portal B2B'],
        parameters: [
            new OA\Parameter(name: 'per_page', in: 'query', required: false, schema: new OA\Schema(type: 'integer', default: 15)),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Listado paginado de facturas del inquilino'),
            new OA\Response(response: 401, description: 'No autenticado'),
        ]
    )]
    public function listInvoices(Request $request): JsonResponse
    {
        /** @var Usuario $user */
        $user = $request->user();
        $perPage = (int) $request->query('per_page', 15);

        return response()->json($this->portalService->listInvoices((int) $user->empresa_id, $perPage));
    }
}
