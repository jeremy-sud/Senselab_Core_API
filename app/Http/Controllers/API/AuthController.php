<?php

declare(strict_types=1);

namespace App\Http\Controllers\API;

use App\Http\Controllers\Controller;
use App\Http\Requests\ExchangeOAuthCodeRequest;
use App\Http\Requests\LoginRequest;
use App\Http\Resources\UsuarioResource;
use App\Models\Usuario;
use App\Services\Auth\AuthService;
use App\Services\Auth\OAuthProvisioningService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use OpenApi\Attributes as OA;

class AuthController extends Controller
{
    public function __construct(
        private readonly AuthService $authService,
        private readonly OAuthProvisioningService $oauthProvisioning,
    ) {
    }

    /**
     * Login de usuario
     */
    #[OA\Post(
        path: '/api/login',
        operationId: 'login',
        summary: 'Iniciar sesión',
        description: 'Autentica un usuario con email y contraseña. Si el usuario no tiene doble factor devuelve un token Bearer. Si lo tiene, NO devuelve token: responde mfa_required=true con un mfa_token que debe completarse en POST /api/login/mfa.',
        tags: ['Autenticación'],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['email', 'password'],
                properties: [
                    new OA\Property(property: 'email', type: 'string', format: 'email', example: 'admin@scisenselab.com'),
                    new OA\Property(property: 'password', type: 'string', format: 'password', example: 'admin123')
                ]
            )
        ),
        responses: [
            new OA\Response(
                response: 200,
                description: 'Login exitoso',
                content: new OA\JsonContent(
                    properties: [
                        new OA\Property(property: 'success', type: 'boolean', example: true),
                        new OA\Property(property: 'message', type: 'string', example: 'Login exitoso'),
                        new OA\Property(property: 'user', ref: '#/components/schemas/Usuario'),
                        new OA\Property(property: 'token', type: 'string', example: '1|abcdef123456...'),
                        new OA\Property(
                            property: 'permissions',
                            type: 'array',
                            items: new OA\Items(type: 'string', example: 'ver-productos')
                        ),
                        new OA\Property(property: 'mfa_required', type: 'boolean', example: false, description: 'true cuando falta el segundo factor; en ese caso no se incluyen user, token ni permissions.'),
                        new OA\Property(property: 'mfa_token', type: 'string', description: 'Token de desafío de un solo uso (5 min) para POST /api/login/mfa.'),
                        new OA\Property(property: 'expires_in', type: 'integer', example: 300),
                    ]
                )
            ),
            new OA\Response(
                response: 422,
                description: 'Credenciales incorrectas',
                content: new OA\JsonContent(
                    properties: [
                        new OA\Property(property: 'message', type: 'string', example: 'Las credenciales son incorrectas.'),
                        new OA\Property(
                            property: 'errors',
                            properties: [
                                new OA\Property(
                                    property: 'email',
                                    type: 'array',
                                    items: new OA\Items(type: 'string', example: 'Las credenciales son incorrectas.')
                                )
                            ]
                        )
                    ]
                )
            ),
            new OA\Response(
                response: 503,
                description: 'Servicio de base de datos no disponible',
                content: new OA\JsonContent(
                    properties: [
                        new OA\Property(property: 'success', type: 'boolean', example: false),
                        new OA\Property(property: 'message', type: 'string', example: 'El servicio de base de datos no está disponible. Asegúrese de que el servicio o contenedor de base de datos MySQL esté iniciado.')
                    ]
                )
            )
        ]
    )]
    public function login(LoginRequest $request): JsonResponse
    {
        try {
            $result = $this->authService->attempt($request->email, $request->password);
        } catch (\Throwable $e) {
            if ($e instanceof \Illuminate\Database\QueryException || $e instanceof \PDOException) {
                Log::error('Fallo de conexión a base de datos en login: ' . $e->getMessage());
                return response()->json([
                    'success' => false,
                    'message' => 'El servicio de base de datos no está disponible. Asegúrese de que el servicio o contenedor de base de datos MySQL esté iniciado.',
                ], 503);
            }
            throw $e;
        }

        if ($result['mfa_required']) {
            return response()->json([
                'success' => true,
                'mfa_required' => true,
                'mfa_token' => $result['mfa_token'],
                'expires_in' => $result['expires_in'],
                'message' => 'Se requiere el código de verificación en dos pasos.',
            ]);
        }

        return response()->json([
            'success' => true,
            'message' => 'Login exitoso',
            'user' => new UsuarioResource($result['usuario']),
            'token' => $result['token'],
            'permissions' => $result['permissions'],
        ]);
    }

    /**
     * Intercambiar código opaco OAuth de un solo uso por sesión Sanctum o desafío MFA.
     */
    #[OA\Post(
        path: '/api/oauth/exchange',
        operationId: 'exchangeOAuthCode',
        summary: 'Intercambiar código opaco OAuth por sesión',
        description: 'Canjea un código opaco de un solo uso (TTL 60s) emitido tras el callback de Google o Apple por un token Bearer Sanctum, o retorna un desafío MFA si el usuario tiene 2FA activo.',
        tags: ['Autenticación'],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['code'],
                properties: [
                    new OA\Property(property: 'code', type: 'string', minLength: 128, maxLength: 128, example: 'a1b2c3...'),
                ]
            )
        ),
        responses: [
            new OA\Response(response: 200, description: 'Sesión emitida o desafío MFA requerido'),
            new OA\Response(response: 401, description: 'Código inválido, expirado o ya utilizado'),
            new OA\Response(response: 403, description: 'Usuario o empresa inactiva'),
            new OA\Response(response: 422, description: 'Formato de código inválido'),
        ]
    )]
    public function exchangeOAuthCode(ExchangeOAuthCodeRequest $request): JsonResponse
    {
        $result = $this->oauthProvisioning->exchangeCode((string) $request->validated('code'));

        if ($result['mfa_required']) {
            return response()->json([
                'success' => true,
                'mfa_required' => true,
                'mfa_token' => $result['mfa_token'],
                'expires_in' => $result['expires_in'],
                'message' => 'Se requiere el código de verificación en dos pasos.',
            ]);
        }

        return response()->json([
            'success' => true,
            'message' => 'Autenticación OAuth exitosa',
            'user' => new UsuarioResource($result['usuario']),
            'token' => $result['token'],
            'permissions' => $result['permissions'],
            'plan' => $result['plan'],
        ]);
    }

    /**
     * Logout de usuario
     */
    #[OA\Post(
        path: '/api/logout',
        operationId: 'logout',
        summary: 'Cerrar sesión',
        description: 'Revoca el token actual del usuario autenticado',
        security: [['sanctum' => []]],
        tags: ['Autenticación'],
        responses: [
            new OA\Response(
                response: 200,
                description: 'Logout exitoso',
                content: new OA\JsonContent(
                    properties: [
                        new OA\Property(property: 'success', type: 'boolean', example: true),
                        new OA\Property(property: 'message', type: 'string', example: 'Logout exitoso')
                    ]
                )
            ),
            new OA\Response(
                response: 401,
                description: 'No autenticado',
                content: new OA\JsonContent(
                    properties: [
                        new OA\Property(property: 'message', type: 'string', example: 'Unauthenticated.')
                    ]
                )
            )
        ]
    )]
    public function logout(Request $request): JsonResponse
    {
        $this->authService->logout($request->user());

        return response()->json([
            'message' => 'Sesión cerrada exitosamente'
        ]);
    }

    /**
     * Obtener usuario autenticado
     */
    #[OA\Get(
        path: '/api/me',
        operationId: 'getCurrentUser',
        summary: 'Obtener usuario autenticado',
        description: 'Devuelve la información del usuario autenticado incluyendo sus roles, permisos, empresa y cargo',
        security: [['sanctum' => []]],
        tags: ['Autenticación'],
        responses: [
            new OA\Response(
                response: 200,
                description: 'Usuario obtenido exitosamente',
                content: new OA\JsonContent(
                    properties: [
                        new OA\Property(property: 'success', type: 'boolean', example: true),
                        new OA\Property(
                            property: 'data',
                            properties: [
                                new OA\Property(property: 'usuario', ref: '#/components/schemas/Usuario'),
                                new OA\Property(
                                    property: 'permisos',
                                    type: 'array',
                                    items: new OA\Items(type: 'string', example: 'productos.ver')
                                )
                            ]
                        )
                    ]
                )
            ),
            new OA\Response(
                response: 401,
                description: 'No autenticado',
                content: new OA\JsonContent(
                    properties: [
                        new OA\Property(property: 'message', type: 'string', example: 'Unauthenticated.')
                    ]
                )
            )
        ]
    )]
    public function me(Request $request): UsuarioResource
    {
        $usuario = $request->user();
        if (! $usuario instanceof Usuario) {
            abort(401, 'Unauthenticated.');
        }

        $usuario->load(['roles.permisos', 'empresa', 'cargo']);

        return new UsuarioResource($usuario);
    }

    /**
     * Obtener los permisos efectivos del usuario autenticado.
     */
    #[OA\Get(
        path: '/api/user/permissions',
        operationId: 'getCurrentUserPermissions',
        summary: 'Obtener permisos efectivos del usuario autenticado',
        security: [['sanctum' => []]],
        tags: ['Autenticación'],
        responses: [
            new OA\Response(
                response: 200,
                description: 'Listado de permisos efectivos',
                content: new OA\JsonContent(
                    properties: [
                        new OA\Property(
                            property: 'permissions',
                            type: 'array',
                            items: new OA\Items(type: 'string', example: 'ver-productos')
                        ),
                    ]
                )
            ),
            new OA\Response(response: 401, description: 'No autenticado'),
        ]
    )]
    public function permissions(Request $request): JsonResponse
    {
        $usuario = $request->user();
        if (! $usuario instanceof Usuario) {
            abort(401, 'Unauthenticated.');
        }

        return response()->json([
            'permissions' => $usuario->getAllPermissions(),
        ]);
    }
}
