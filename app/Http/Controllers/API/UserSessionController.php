<?php

declare(strict_types=1);

namespace App\Http\Controllers\API;

use App\Http\Controllers\Controller;
use App\Models\Usuario;
use App\Services\Auth\SessionManagementService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use OpenApi\Attributes as OA;

/**
 * Controlador de Sesiones Multi-Dispositivo (FASE 70.3).
 *
 * Permite a cualquier usuario autenticado consultar sus dispositivos activos
 * y revocar selectivamente cualquier sesión o todas las demás sesiones.
 */
class UserSessionController extends Controller
{
    public function __construct(
        private readonly SessionManagementService $sessionService,
    ) {
    }

    #[OA\Get(
        path: '/api/sessions',
        operationId: 'listOwnSessions',
        summary: 'Listar dispositivos y sesiones activas del usuario autenticado',
        security: [['sanctum' => []]],
        tags: ['Autenticación'],
        responses: [
            new OA\Response(response: 200, description: 'Sesiones activas del usuario'),
            new OA\Response(response: 401, description: 'No autenticado'),
        ]
    )]
    public function index(Request $request): JsonResponse
    {
        /** @var Usuario $usuario */
        $usuario = $request->user();

        return response()->json([
            'success' => true,
            'data' => $this->sessionService->listForUser($usuario, $request->ip()),
        ]);
    }

    #[OA\Delete(
        path: '/api/sessions/{id}',
        operationId: 'revokeOwnSession',
        summary: 'Revocar una sesión específica del usuario autenticado',
        security: [['sanctum' => []]],
        tags: ['Autenticación'],
        parameters: [
            new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Sesión revocada correctamente'),
            new OA\Response(response: 401, description: 'No autenticado'),
            new OA\Response(response: 404, description: 'Sesión no encontrada'),
        ]
    )]
    public function destroy(Request $request, int $id): JsonResponse
    {
        /** @var Usuario $usuario */
        $usuario = $request->user();

        if (! $this->sessionService->revokeSession($usuario, $id)) {
            return response()->json([
                'success' => false,
                'message' => 'Sesión no encontrada.',
            ], 404);
        }

        return response()->json([
            'success' => true,
            'message' => 'Sesión revocada correctamente.',
        ]);
    }

    #[OA\Delete(
        path: '/api/sessions',
        operationId: 'revokeOtherOwnSessions',
        summary: 'Revocar todas las demás sesiones activas del usuario',
        description: 'Por defecto revoca todas las sesiones excepto la actual. Enviar include_current=true para cerrar sesión en todos los dispositivos.',
        security: [['sanctum' => []]],
        tags: ['Autenticación'],
        parameters: [
            new OA\Parameter(name: 'include_current', in: 'query', required: false, schema: new OA\Schema(type: 'boolean', default: false)),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Sesiones revocadas'),
            new OA\Response(response: 401, description: 'No autenticado'),
        ]
    )]
    public function destroyOthers(Request $request): JsonResponse
    {
        /** @var Usuario $usuario */
        $usuario = $request->user();
        $includeCurrent = $request->boolean('include_current', false);
        $revoked = $this->sessionService->revokeOtherSessions($usuario, $includeCurrent);

        return response()->json([
            'success' => true,
            'message' => $includeCurrent
                ? 'Todas las sesiones fueron revocadas.'
                : 'Todas las demás sesiones fueron revocadas.',
            'revoked_count' => $revoked,
        ]);
    }
}
