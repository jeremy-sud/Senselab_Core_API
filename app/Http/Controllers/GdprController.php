<?php

namespace App\Http\Controllers;

use App\Http\Requests\RejectGdprDeletionRequest;
use App\Http\Requests\StoreGdprDeletionRequest;
use App\Http\Requests\VerifyGdprIdentityRequest;
use App\Models\GdprDeletionRequest;
use App\Models\AuditLog;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Carbon\Carbon;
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
        $validated = $request->validated();

        try {
            $user = Auth::user();

            $gdprRequest = GdprDeletionRequest::create([
                'user_id' => $user->id,
                'email' => $user->email,
                'request_type' => $validated['request_type'],
                'status' => 'pending',
                'reason' => $validated['reason'] ?? null,
                'scope' => $validated['scope'] ?? ['all_personal_data'],
                'ip_address' => $request->ip(),
            ]);

            // Registrar en auditoría
            AuditLog::create([
                'user_id' => $user->id,
                'user_email' => $user->email,
                'user_name' => $user->name,
                'auditable_type' => GdprDeletionRequest::class,
                'auditable_id' => $gdprRequest->id,
                'action' => 'created',
                'new_values' => $gdprRequest->toArray(),
                'ip_address' => $request->ip(),
                'request_method' => 'POST',
                'request_path' => 'api/gdpr/requests',
                'involves_sensitive_data' => true,
                'change_reason' => 'Nueva solicitud de derecho al olvido GDPR',
            ]);

            // Generar código de verificación y guardarlo en caché por 15 minutos
            $verificationCode = str_pad((string)random_int(0, 999999), 6, '0', STR_PAD_LEFT);
            \Illuminate\Support\Facades\Cache::put(
                'gdpr_verification_' . $gdprRequest->id,
                $verificationCode,
                now()->addMinutes(15)
            );

            // Enviar código de verificación por email al usuario
            try {
                \Illuminate\Support\Facades\Mail::raw(
                    "Su código de verificación GDPR es: {$verificationCode}\n\nEste código expira en 15 minutos.",
                    function ($message) use ($user) {
                        $message->to($user->email)
                                ->subject('Código de verificación GDPR - Senselab Core');
                    }
                );
            } catch (\Exception $mailException) {
            if ($mailException instanceof \App\Exceptions\DomainException || $mailException instanceof \Illuminate\Validation\ValidationException || $mailException instanceof \Illuminate\Auth\Access\AuthorizationException || $mailException instanceof \Illuminate\Auth\AuthenticationException || $mailException instanceof \Illuminate\Database\Eloquent\ModelNotFoundException || $mailException instanceof \Symfony\Component\HttpKernel\Exception\HttpExceptionInterface) {
                throw $mailException;
            }
                \Illuminate\Support\Facades\Log::warning('No se pudo enviar email de verificación GDPR', [
                    'user_id' => $user->id,
                    'error' => $mailException->getMessage(),
                ]);
            }

            return response()->json([
                'success' => true,
                'message' => 'Solicitud creada exitosamente. Por favor verifica tu identidad con el código enviado a tu correo.',
                'request_id' => $gdprRequest->generateGdprRequestId(),
                'status' => 'pending',
                'next_step' => 'verify_identity',
                // 'debug_code' => $verificationCode // Solo para desarrollo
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
            $gdprRequest = GdprDeletionRequest::where('gdpr_request_id', $id)
                                              ->orWhere('id', $id)
                                              ->firstOrFail();

            // Verificar que es el usuario dueño
            if ($gdprRequest->user_id !== Auth::id()) {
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
            $gdprRequest = GdprDeletionRequest::where('gdpr_request_id', $id)
                                              ->orWhere('id', $id)
                                              ->firstOrFail();

            // Verificar permisos
            if ($gdprRequest->user_id !== Auth::id()) {
                return response()->json(['error' => 'No autorizado'], 403);
            }

            // Verificar que no haya sido verificada ya
            if ($gdprRequest->verified_identity) {
                return response()->json([
                    'success' => false,
                    'message' => 'Identidad ya fue verificada',
                ], 400);
            }

            // Lógica real de verificación con caché
            $cachedCode = \Illuminate\Support\Facades\Cache::get('gdpr_verification_' . $gdprRequest->id);
            
            if (!$cachedCode) {
                return response()->json([
                    'success' => false,
                    'message' => 'El código de verificación ha expirado o no existe. Solicite uno nuevo.',
                ], 400);
            }

            if ($cachedCode !== $validated['verification_code']) {
                return response()->json([
                    'success' => false,
                    'message' => 'Código de verificación incorrecto.',
                ], 400);
            }

            // Limpiar caché tras verificación exitosa
            \Illuminate\Support\Facades\Cache::forget('gdpr_verification_' . $gdprRequest->id);

            // Marcar como verificada
            $gdprRequest->verifyIdentity($validated['method']);

            return response()->json([
                'success' => true,
                'message' => 'Identidad verificada exitosamente',
                'status' => 'verified',
                'next_step' => 'wait_approval',
            ]);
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
        // Verificar que es admin
        if (!Auth::user()?->hasRole('admin')) {
            return response()->json(['error' => 'No autorizado'], 403);
        }

        try {
            $gdprRequest = GdprDeletionRequest::where('gdpr_request_id', $id)
                                              ->orWhere('id', $id)
                                              ->firstOrFail();

            if (!$gdprRequest->verified_identity) {
                return response()->json([
                    'success' => false,
                    'message' => 'Usuario aún no ha verificado identidad',
                ], 400);
            }

            $gdprRequest->approve(Auth::id());

            // Registrar aprobación en auditoría
            AuditLog::create([
                'user_id' => Auth::id(),
                'user_email' => Auth::user()->email,
                'user_name' => Auth::user()->name,
                'auditable_type' => GdprDeletionRequest::class,
                'auditable_id' => $gdprRequest->id,
                'action' => 'updated',
                'old_values' => ['status' => 'pending'],
                'new_values' => ['status' => 'approved'],
                'ip_address' => $request->ip(),
                'request_method' => 'POST',
                'request_path' => "api/gdpr/requests/{$id}/approve",
                'involves_sensitive_data' => true,
                'change_reason' => 'Admin aprobó solicitud GDPR',
            ]);

            return response()->json([
                'success' => true,
                'message' => 'Solicitud aprobada',
                'status' => 'approved',
                'deadline' => $gdprRequest->delete_after?->toIso8601String(),
            ]);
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
        if (!Auth::user()?->hasRole('admin')) {
            return response()->json(['error' => 'No autorizado'], 403);
        }

        $validated = $request->validated();

        try {
            $gdprRequest = GdprDeletionRequest::where('gdpr_request_id', $id)
                                              ->orWhere('id', $id)
                                              ->firstOrFail();

            $gdprRequest->reject(Auth::id(), $validated['reason']);

            AuditLog::create([
                'user_id' => Auth::id(),
                'user_email' => Auth::user()->email,
                'user_name' => Auth::user()->name,
                'auditable_type' => GdprDeletionRequest::class,
                'auditable_id' => $gdprRequest->id,
                'action' => 'updated',
                'old_values' => ['status' => 'pending'],
                'new_values' => ['status' => 'rejected'],
                'ip_address' => $request->ip(),
                'request_method' => 'POST',
                'request_path' => "api/gdpr/requests/{$id}/reject",
                'involves_sensitive_data' => true,
                'change_reason' => 'Admin rechazó solicitud GDPR',
            ]);

            return response()->json([
                'success' => true,
                'message' => 'Solicitud rechazada',
                'status' => 'rejected',
            ]);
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
            $user = Auth::user();

            $requests = GdprDeletionRequest::where('user_id', $user->id)
                                          ->latest()
                                          ->paginate(10);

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
        if (!Auth::user()?->hasRole('admin')) {
            return response()->json(['error' => 'No autorizado'], 403);
        }

        try {
            $now = Carbon::now();
            $thirtyDaysAgo = $now->copy()->subDays(30);

            $stats = [
                'total_requests' => GdprDeletionRequest::count(),
                'pending_requests' => GdprDeletionRequest::where('status', 'pending')->count(),
                'approved_requests' => GdprDeletionRequest::where('status', 'approved')->count(),
                'completed_requests' => GdprDeletionRequest::where('status', 'completed')->count(),
                'failed_requests' => GdprDeletionRequest::where('status', 'failed')->count(),
                'rejected_requests' => GdprDeletionRequest::where('status', 'rejected')->count(),
                'requests_last_30_days' => GdprDeletionRequest::whereBetween('created_at', [$thirtyDaysAgo, $now])
                                                               ->count(),
                'due_today' => GdprDeletionRequest::dueToday()->count(),
                'no_identity_verified' => GdprDeletionRequest::where('verified_identity', false)->count(),
            ];

            return response()->json([
                'success' => true,
                'stats' => $stats,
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
