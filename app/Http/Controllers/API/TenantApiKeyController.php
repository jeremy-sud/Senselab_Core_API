<?php

declare(strict_types=1);

namespace App\Http\Controllers\API;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreTenantApiKeyRequest;
use App\Models\ApiKey;
use App\Models\Usuario;
use App\Services\TenantApiKeyService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use OpenApi\Attributes as OA;

/**
 * Controlador de llaves de API por inquilino (B2B Developer Portal).
 */
class TenantApiKeyController extends Controller
{
    public function __construct(
        private readonly TenantApiKeyService $apiKeyService
    ) {
    }

    /**
     * Lista todas las llaves de API activas del inquilino autenticado.
     */
    #[OA\Get(
        path: '/api/v5/tenant/api-keys',
        operationId: 'listTenantApiKeys',
        summary: 'Listar llaves de API activas del inquilino',
        security: [['sanctum' => []]],
        tags: ['Portal B2B'],
        responses: [
            new OA\Response(response: 200, description: 'Listado de llaves activas (enmascaradas)'),
            new OA\Response(response: 401, description: 'No autenticado'),
            new OA\Response(response: 403, description: 'Sin permiso ver-configuracion'),
        ]
    )]
    public function index(Request $request): JsonResponse
    {
        /** @var Usuario $user */
        $user = $request->user();

        return response()->json(
            $this->apiKeyService->listarPorEmpresa((int) $user->empresa_id)
        );
    }

    /**
     * Genera una nueva llave de API segura (`sl_live_` o `sl_sandbox_`).
     */
    #[OA\Post(
        path: '/api/v5/tenant/api-keys',
        operationId: 'storeTenantApiKey',
        summary: 'Generar nueva llave de API para el inquilino',
        security: [['sanctum' => []]],
        tags: ['Portal B2B'],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['name'],
                properties: [
                    new OA\Property(property: 'name', type: 'string', maxLength: 100, example: 'Facturador Web Principal'),
                    new OA\Property(property: 'environment', type: 'string', enum: ['live', 'sandbox'], nullable: true, example: 'live'),
                    new OA\Property(property: 'scopes', type: 'array', items: new OA\Items(type: 'string', example: 'invoices:read'), nullable: true),
                ]
            )
        ),
        responses: [
            new OA\Response(response: 201, description: 'Llave creada (token completo visible una sola vez)'),
            new OA\Response(response: 401, description: 'No autenticado'),
            new OA\Response(response: 403, description: 'Sin permiso editar-configuracion'),
            new OA\Response(response: 422, description: 'Datos inválidos'),
        ]
    )]
    public function store(StoreTenantApiKeyRequest $request): JsonResponse
    {
        /** @var array{name: string, environment?: string|null, scopes?: list<string>} $validated */
        $validated = $request->validated();

        /** @var Usuario $user */
        $user = $request->user();

        $created = $this->apiKeyService->generar(
            (int) $user->empresa_id,
            $validated['name'],
            $validated['environment'] ?? null,
            $validated['scopes'] ?? null
        );

        return response()->json($created, 201);
    }

    /**
     * Revoca (desactiva) una llave de API del inquilino.
     */
    #[OA\Post(
        path: '/api/v5/tenant/api-keys/{id}/revoke',
        operationId: 'revokeTenantApiKey',
        summary: 'Revocar una llave de API activa',
        security: [['sanctum' => []]],
        tags: ['Portal B2B'],
        parameters: [
            new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Llave revocada con éxito'),
            new OA\Response(response: 403, description: 'Sin permiso editar-configuracion'),
            new OA\Response(response: 404, description: 'Llave no encontrada'),
        ]
    )]
    public function revoke(Request $request, string $id): JsonResponse
    {
        /** @var Usuario $user */
        $user = $request->user();

        if (! $this->apiKeyService->revocar((int) $user->empresa_id, (int) $id)) {
            return response()->json([
                'success' => false,
                'message' => 'Llave de API no encontrada o no pertenece a su cuenta.',
            ], 404);
        }

        return response()->json([
            'success' => true,
            'message' => 'Llave de API revocada con éxito.',
        ]);
    }

    /**
     * Verifica la validez de una credencial `X-API-Key` y devuelve el contexto del inquilino.
     */
    #[OA\Get(
        path: '/api/v5/api-keys/verify',
        operationId: 'verifyApiKey',
        summary: 'Verificar llave X-API-Key y contexto multi-inquilino',
        security: [['apiKey' => []]],
        tags: ['Portal B2B'],
        parameters: [
            new OA\Parameter(name: 'X-API-Key', in: 'header', required: true, schema: new OA\Schema(type: 'string', example: 'sl_live_...')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Llave válida y tenant autenticado'),
            new OA\Response(response: 401, description: 'Llave inválida o revocada'),
        ]
    )]
    public function verify(Request $request): JsonResponse
    {
        /** @var ApiKey $apiKey */
        $apiKey = $request->attributes->get('api_key');

        return response()->json([
            'success' => true,
            'data' => [
                'api_key_id' => (string) $apiKey->id,
                'name' => $apiKey->name,
                'environment' => $apiKey->environment,
                'empresa_id' => (int) $apiKey->empresa_id,
                'empresa_nombre' => $apiKey->empresa?->nombre,
                'last_used_at' => $apiKey->last_used_at?->toISOString(),
            ],
        ]);
    }
}
