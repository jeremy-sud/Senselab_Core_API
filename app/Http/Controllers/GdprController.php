<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Requests\RejectGdprDeletionRequest;
use App\Http\Requests\StoreGdprDeletionRequest;
use App\Http\Requests\VerifyGdprIdentityRequest;
use App\Services\GdprComplianceService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use OpenApi\Attributes as OA;

/**
 * Controller: GdprController - Solicitudes de Derecho al Olvido GDPR
 */
#[OA\Tag(
    name: 'GDPR',
    description: 'Gestión de solicitudes de derecho al olvido y eliminación de datos conforme GDPR'
)]
class GdprController extends Controller
{
    public function __construct(
        private readonly GdprComplianceService $gdprService
    ) {
    }
    #[OA\Post(
        path: '/api/gdpr/requests',
        operationId: 'createGdprRequest',
        summary: 'Crear solicitud de eliminación GDPR',
        description: 'Crea una nueva solicitud de eliminación de datos personales y envía código de verificación por email',
        security: [['sanctum' => []]],
        tags: ['GDPR'],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['request_type'],
                properties: [
                    new OA\Property(property: 'request_type', type: 'string', enum: ['account', 'data', 'all'], example: 'data'),
                    new OA\Property(property: 'reason', type: 'string', maxLength: 1000, example: 'Deseo eliminar mis datos personales'),
                    new OA\Property(property: 'scope', type: 'array', items: new OA\Items(type: 'string'), example: ['personal_data', 'invoices']),
                ]
            )
        ),
        responses: [
            new OA\Response(response: 201, description: 'Solicitud creada exitosamente'),
            new OA\Response(response: 401, description: 'No autenticado'),
            new OA\Response(response: 422, description: 'Datos de validación inválidos'),
            new OA\Response(response: 500, description: 'Error interno del servidor'),
        ]
    )]
    public function createRequest(StoreGdprDeletionRequest $request): JsonResponse
    {
        try {
            /** @var \App\Models\Usuario $user */
            $user = Auth::user();
            $gdprRequest = $this->gdprService->createRequest($user, $request->validated(), $request->ip());

            return response()->json([
                'success' => true,
                'message' => 'Solicitud creada exitosamente. Por favor verifica tu identidad con el código enviado a tu correo.',
                'request_id' => $gdprRequest->generateGdprRequestId(),
                'status' => 'pending',
                'next_step' => 'verify_identity',
            ], 201);
        } catch (\Exception $e) {
            if ($e instanceof \App\Exceptions\DomainException || $e instanceof \Illuminate\Validation\ValidationException || $e instanceof \Illuminate\Auth\Access\AuthorizationException || $e instanceof \Illuminate\Auth\AuthenticationException || $e instanceof \Illuminate\Database\Eloquent\ModelNotFoundException || $e instanceof \Symfony\Component\HttpKernel\Exception\HttpExceptionInterface) {
                throw $e;
            }
            return response()->json([
                'success' => false,
                'message' => config('app.debug') ? 'Error creando solicitud: ' . $e->getMessage() : 'Error creando solicitud',
            ], 500);
        }
    }

    #[OA\Get(
        path: '/api/gdpr/requests/{id}',
        operationId: 'getGdprRequest',
        summary: 'Ver estado de solicitud GDPR',
        description: 'Obtiene el estado y detalles de una solicitud de eliminación GDPR',
        security: [['sanctum' => []]],
        tags: ['GDPR'],
        parameters: [
            new OA\Parameter(name: 'id', in: 'path', required: true, description: 'ID de la solicitud GDPR', schema: new OA\Schema(type: 'string')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Solicitud encontrada'),
            new OA\Response(response: 401, description: 'No autenticado'),
            new OA\Response(response: 403, description: 'No autorizado'),
            new OA\Response(response: 404, description: 'Solicitud no encontrada'),
        ]
    )]
    public function getRequest(string $id): JsonResponse
    {
        try {
            /** @var \App\Models\Usuario $user */
            $user = Auth::user();
            $gdprRequest = $this->gdprService->findRequest($id, $user);

            if ((int) $gdprRequest->user_id !== (int) $user->id && !$this->gdprService->canManageTenantGdpr($user)) {
                return response()->json(['error' => 'No autorizado'], 403);
            }

            return response()->json([
                'success' => true,
                'request' => $gdprRequest->toApiResponse(),
                'details' => [
                    'created_at' => $gdprRequest->created_at?->toIso8601String(),
                    'updated_at' => $gdprRequest->updated_at?->toIso8601String(),
                    'deadline' => $gdprRequest->delete_after?->toIso8601String(),
                    'action_log' => $gdprRequest->action_log,
                ],
            ]);
        } catch (\Exception $e) {
            if ($e instanceof \App\Exceptions\DomainException || $e instanceof \Illuminate\Validation\ValidationException || $e instanceof \Illuminate\Auth\Access\AuthorizationException || $e instanceof \Illuminate\Auth\AuthenticationException || $e instanceof \Illuminate\Database\Eloquent\ModelNotFoundException || $e instanceof \Symfony\Component\HttpKernel\Exception\HttpExceptionInterface) {
                throw $e;
            }
            return response()->json(['error' => 'Solicitud no encontrada'], 404);
        }
    }

    #[OA\Post(
        path: '/api/gdpr/requests/{id}/verify',
        operationId: 'verifyGdprIdentity',
        summary: 'Verificar identidad del usuario',
        description: 'Verifica la identidad del solicitante mediante código enviado por email antes de aprobación',
        security: [['sanctum' => []]],
        tags: ['GDPR'],
        parameters: [
            new OA\Parameter(name: 'id', in: 'path', required: true, description: 'ID de la solicitud GDPR', schema: new OA\Schema(type: 'string')),
        ],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['verification_code', 'method'],
                properties: [
                    new OA\Property(property: 'verification_code', type: 'string', example: '123456'),
                    new OA\Property(property: 'method', type: 'string', enum: ['email', '2fa', 'security_questions'], example: 'email'),
                ]
            )
        ),
        responses: [
            new OA\Response(response: 200, description: 'Identidad verificada'),
            new OA\Response(response: 400, description: 'Código expirado, incorrecto o ya verificado'),
            new OA\Response(response: 401, description: 'No autenticado'),
            new OA\Response(response: 403, description: 'No autorizado'),
            new OA\Response(response: 500, description: 'Error interno del servidor'),
        ]
    )]
    public function verifyIdentity(string $id, VerifyGdprIdentityRequest $request): JsonResponse
    {
        $validated = $request->validated();

        try {
            /** @var \App\Models\Usuario $user */
            $user = Auth::user();
            $result = $this->gdprService->verifyIdentity(
                $id,
                $user,
                (string) $validated['verification_code'],
                (string) $validated['method']
            );

            return response()->json($result['payload'], $result['status']);
        } catch (\Exception $e) {
            if ($e instanceof \App\Exceptions\DomainException || $e instanceof \Illuminate\Validation\ValidationException || $e instanceof \Illuminate\Auth\Access\AuthorizationException || $e instanceof \Illuminate\Auth\AuthenticationException || $e instanceof \Illuminate\Database\Eloquent\ModelNotFoundException || $e instanceof \Symfony\Component\HttpKernel\Exception\HttpExceptionInterface) {
                throw $e;
            }
            return response()->json([
                'success' => false,
                'message' => config('app.debug') ? 'Error verificando identidad: ' . $e->getMessage() : 'Error verificando identidad',
            ], 500);
        }
    }

    #[OA\Post(
        path: '/api/gdpr/requests/{id}/approve',
        operationId: 'approveGdprRequest',
        summary: 'Aprobar solicitud GDPR (Admin)',
        description: 'Aprueba una solicitud de eliminación GDPR. Solo administradores. Requiere identidad verificada',
        security: [['sanctum' => []]],
        tags: ['GDPR'],
        parameters: [
            new OA\Parameter(name: 'id', in: 'path', required: true, description: 'ID de la solicitud GDPR', schema: new OA\Schema(type: 'string')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Solicitud aprobada'),
            new OA\Response(response: 400, description: 'Identidad no verificada'),
            new OA\Response(response: 401, description: 'No autenticado'),
            new OA\Response(response: 403, description: 'Solo administradores'),
            new OA\Response(response: 404, description: 'Solicitud no encontrada'),
            new OA\Response(response: 500, description: 'Error interno del servidor'),
        ]
    )]
    public function approveRequest(string $id, Request $request): JsonResponse
    {
        try {
            /** @var \App\Models\Usuario $user */
            $user = Auth::user();
            $result = $this->gdprService->approveRequest($id, $user, $request->ip());

            return response()->json($result['payload'], $result['status']);
        } catch (\Exception $e) {
            if ($e instanceof \App\Exceptions\DomainException || $e instanceof \Illuminate\Validation\ValidationException || $e instanceof \Illuminate\Auth\Access\AuthorizationException || $e instanceof \Illuminate\Auth\AuthenticationException || $e instanceof \Illuminate\Database\Eloquent\ModelNotFoundException || $e instanceof \Symfony\Component\HttpKernel\Exception\HttpExceptionInterface) {
                throw $e;
            }
            return response()->json([
                'success' => false,
                'message' => config('app.debug') ? 'Error aprobando solicitud: ' . $e->getMessage() : 'Error aprobando solicitud',
            ], 500);
        }
    }

    #[OA\Post(
        path: '/api/gdpr/requests/{id}/reject',
        operationId: 'rejectGdprRequest',
        summary: 'Rechazar solicitud GDPR (Admin)',
        description: 'Rechaza una solicitud de eliminación GDPR con razón obligatoria. Solo administradores',
        security: [['sanctum' => []]],
        tags: ['GDPR'],
        parameters: [
            new OA\Parameter(name: 'id', in: 'path', required: true, description: 'ID de la solicitud GDPR', schema: new OA\Schema(type: 'string')),
        ],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['reason'],
                properties: [
                    new OA\Property(property: 'reason', type: 'string', maxLength: 500, example: 'Datos requeridos por regulación tributaria'),
                ]
            )
        ),
        responses: [
            new OA\Response(response: 200, description: 'Solicitud rechazada'),
            new OA\Response(response: 401, description: 'No autenticado'),
            new OA\Response(response: 403, description: 'Solo administradores'),
            new OA\Response(response: 404, description: 'Solicitud no encontrada'),
            new OA\Response(response: 422, description: 'Razón requerida'),
            new OA\Response(response: 500, description: 'Error interno del servidor'),
        ]
    )]
    public function rejectRequest(string $id, RejectGdprDeletionRequest $request): JsonResponse
    {
        try {
            /** @var \App\Models\Usuario $user */
            $user = Auth::user();
            $result = $this->gdprService->rejectRequest(
                $id,
                $user,
                (string) $request->validated('reason'),
                $request->ip()
            );

            return response()->json($result['payload'], $result['status']);
        } catch (\Exception $e) {
            if ($e instanceof \App\Exceptions\DomainException || $e instanceof \Illuminate\Validation\ValidationException || $e instanceof \Illuminate\Auth\Access\AuthorizationException || $e instanceof \Illuminate\Auth\AuthenticationException || $e instanceof \Illuminate\Database\Eloquent\ModelNotFoundException || $e instanceof \Symfony\Component\HttpKernel\Exception\HttpExceptionInterface) {
                throw $e;
            }
            return response()->json([
                'success' => false,
                'message' => config('app.debug') ? 'Error rechazando solicitud: ' . $e->getMessage() : 'Error rechazando solicitud',
            ], 500);
        }
    }

    #[OA\Get(
        path: '/api/gdpr/requests',
        operationId: 'listGdprRequests',
        summary: 'Listar solicitudes GDPR del usuario',
        description: 'Lista las solicitudes de eliminación GDPR del usuario autenticado',
        security: [['sanctum' => []]],
        tags: ['GDPR'],
        responses: [
            new OA\Response(response: 200, description: 'Solicitudes listadas'),
            new OA\Response(response: 401, description: 'No autenticado'),
            new OA\Response(response: 500, description: 'Error interno del servidor'),
        ]
    )]
    public function listRequests(Request $request): JsonResponse
    {
        try {
            /** @var \App\Models\Usuario $user */
            $user = Auth::user();
            $requests = $this->gdprService->listUserRequests($user, 10);

            return response()->json([
                'success' => true,
                'data' => $requests->items(),
                'pagination' => [
                    'total' => $requests->total(),
                    'per_page' => $requests->perPage(),
                    'current_page' => $requests->currentPage(),
                    'last_page' => $requests->lastPage(),
                ],
            ]);
        } catch (\Exception $e) {
            if ($e instanceof \App\Exceptions\DomainException || $e instanceof \Illuminate\Validation\ValidationException || $e instanceof \Illuminate\Auth\Access\AuthorizationException || $e instanceof \Illuminate\Auth\AuthenticationException || $e instanceof \Illuminate\Database\Eloquent\ModelNotFoundException || $e instanceof \Symfony\Component\HttpKernel\Exception\HttpExceptionInterface) {
                throw $e;
            }
            return response()->json([
                'success' => false,
                'message' => config('app.debug') ? 'Error listando solicitudes: ' . $e->getMessage() : 'Error listando solicitudes',
            ], 500);
        }
    }

    #[OA\Get(
        path: '/api/gdpr/requests/admin/stats',
        operationId: 'getGdprStats',
        summary: 'Estadísticas GDPR (Admin)',
        description: 'Obtiene estadísticas globales de solicitudes GDPR. Solo administradores',
        security: [['sanctum' => []]],
        tags: ['GDPR'],
        responses: [
            new OA\Response(response: 200, description: 'Estadísticas obtenidas'),
            new OA\Response(response: 401, description: 'No autenticado'),
            new OA\Response(response: 403, description: 'Solo administradores'),
            new OA\Response(response: 500, description: 'Error interno del servidor'),
        ]
    )]
    public function getStats(Request $request): JsonResponse
    {
        /** @var \App\Models\Usuario|null $user */
        $user = Auth::user();
        if ($user === null || !$this->gdprService->canManageTenantGdpr($user)) {
            return response()->json(['error' => 'No autorizado'], 403);
        }

        try {
            return response()->json([
                'success' => true,
                'stats' => $this->gdprService->getStats($user),
            ]);
        } catch (\Exception $e) {
            if ($e instanceof \App\Exceptions\DomainException || $e instanceof \Illuminate\Validation\ValidationException || $e instanceof \Illuminate\Auth\Access\AuthorizationException || $e instanceof \Illuminate\Auth\AuthenticationException || $e instanceof \Illuminate\Database\Eloquent\ModelNotFoundException || $e instanceof \Symfony\Component\HttpKernel\Exception\HttpExceptionInterface) {
                throw $e;
            }
            return response()->json([
                'success' => false,
                'message' => config('app.debug') ? 'Error obteniendo estadísticas: ' . $e->getMessage() : 'Error obteniendo estadísticas',
            ], 500);
        }
    }
}
