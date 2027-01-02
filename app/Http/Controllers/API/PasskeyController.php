<?php

declare(strict_types=1);

namespace App\Http\Controllers\API;

use App\Http\Controllers\Controller;
use App\Http\Requests\PasskeyLoginOptionsRequest;
use App\Http\Requests\PasskeyLoginVerifyRequest;
use App\Http\Requests\PasskeyRegisterVerifyRequest;
use App\Http\Resources\UserPasskeyResource;
use App\Http\Resources\UsuarioResource;
use App\Models\Usuario;
use App\Services\Auth\WebAuthnService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use OpenApi\Attributes as OA;

/**
 * Controlador WebAuthn / Passkeys FIDO2 (FASE 70.3).
 */
class PasskeyController extends Controller
{
    public function __construct(
        private readonly WebAuthnService $webAuthnService,
    ) {
    }

    #[OA\Get(
        path: '/api/v5/tenant/security/passkeys',
        operationId: 'listUserPasskeys',
        summary: 'Listar Passkeys WebAuthn registradas del usuario',
        security: [['sanctum' => []]],
        tags: ['Seguridad'],
        responses: [
            new OA\Response(
                response: 200,
                description: 'Listado de passkeys activas del usuario autenticado',
                content: new OA\JsonContent(
                    properties: [
                        new OA\Property(property: 'success', type: 'boolean', example: true),
                        new OA\Property(property: 'data', type: 'array', items: new OA\Items(ref: '#/components/schemas/UserPasskey')),
                    ]
                )
            ),
            new OA\Response(response: 401, description: 'No autenticado'),
        ]
    )]
    public function index(Request $request): JsonResponse
    {
        /** @var Usuario $usuario */
        $usuario = $request->user();
        $passkeys = $this->webAuthnService->listForUser($usuario);

        return response()->json([
            'success' => true,
            'data' => UserPasskeyResource::collection($passkeys),
        ]);
    }

    #[OA\Post(
        path: '/api/v5/tenant/security/passkeys/register/options',
        operationId: 'passkeyRegisterOptions',
        summary: 'Generar opciones de registro WebAuthn (Passkey)',
        description: 'Genera un desafío CSPRNG de un solo uso y PublicKeyCredentialCreationOptions para enrolar una nueva Passkey FIDO2.',
        security: [['sanctum' => []]],
        tags: ['Seguridad'],
        responses: [
            new OA\Response(response: 200, description: 'Opciones WebAuthn generadas'),
            new OA\Response(response: 401, description: 'No autenticado'),
        ]
    )]
    public function registerOptions(Request $request): JsonResponse
    {
        /** @var Usuario $usuario */
        $usuario = $request->user();

        return response()->json([
            'success' => true,
            'data' => $this->webAuthnService->beginRegistration($usuario),
        ]);
    }

    #[OA\Post(
        path: '/api/v5/tenant/security/passkeys/register/verify',
        operationId: 'passkeyRegisterVerify',
        summary: 'Verificar y registrar nueva Passkey WebAuthn',
        description: 'Valida attestationObject CBOR, clientDataJSON (origin/challenge), rpIdHash y clave pública COSE (ES256/RS256) y persiste la Passkey.',
        security: [['sanctum' => []]],
        tags: ['Seguridad'],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['challenge_id', 'name', 'client_data_json', 'attestation_object'],
                properties: [
                    new OA\Property(property: 'challenge_id', type: 'string'),
                    new OA\Property(property: 'name', type: 'string', example: 'MacBook Pro Touch ID'),
                    new OA\Property(property: 'client_data_json', type: 'string'),
                    new OA\Property(property: 'attestation_object', type: 'string'),
                    new OA\Property(property: 'transports', type: 'array', items: new OA\Items(type: 'string')),
                ]
            )
        ),
        responses: [
            new OA\Response(
                response: 201,
                description: 'Passkey registrada exitosamente',
                content: new OA\JsonContent(
                    properties: [
                        new OA\Property(property: 'success', type: 'boolean', example: true),
                        new OA\Property(property: 'message', type: 'string'),
                        new OA\Property(property: 'data', ref: '#/components/schemas/UserPasskey'),
                    ]
                )
            ),
            new OA\Response(response: 401, description: 'No autenticado'),
            new OA\Response(response: 422, description: 'Atestiguación o desafío inválido'),
        ]
    )]
    public function registerVerify(PasskeyRegisterVerifyRequest $request): JsonResponse
    {
        /** @var Usuario $usuario */
        $usuario = $request->user();
        $passkey = $this->webAuthnService->verifyRegistration($usuario, $request->validated());

        return response()->json([
            'success' => true,
            'message' => 'Passkey registrada exitosamente.',
            'data' => new UserPasskeyResource($passkey),
        ], 201);
    }

    #[OA\Delete(
        path: '/api/v5/tenant/security/passkeys/{id}',
        operationId: 'deleteUserPasskey',
        summary: 'Eliminar una Passkey registrada del usuario',
        security: [['sanctum' => []]],
        tags: ['Seguridad'],
        parameters: [
            new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Passkey eliminada'),
            new OA\Response(response: 401, description: 'No autenticado'),
            new OA\Response(response: 404, description: 'Passkey no encontrada'),
        ]
    )]
    public function destroy(Request $request, int $id): JsonResponse
    {
        /** @var Usuario $usuario */
        $usuario = $request->user();

        if (! $this->webAuthnService->deleteForUser($usuario, $id)) {
            return response()->json([
                'success' => false,
                'message' => 'Passkey no encontrada.',
            ], 404);
        }

        return response()->json([
            'success' => true,
            'message' => 'Passkey eliminada correctamente.',
        ]);
    }

    #[OA\Post(
        path: '/api/auth/passkeys/login/options',
        operationId: 'passkeyLoginOptions',
        summary: 'Generar opciones de inicio de sesión con Passkey',
        description: 'Emite un desafío WebAuthn para autenticación sin contraseña (soporta email opcional o passkey descubrible).',
        tags: ['Autenticación'],
        requestBody: new OA\RequestBody(
            required: false,
            content: new OA\JsonContent(
                properties: [
                    new OA\Property(property: 'email', type: 'string', format: 'email', nullable: true),
                ]
            )
        ),
        responses: [
            new OA\Response(response: 200, description: 'Opciones de aserción WebAuthn emitidas'),
            new OA\Response(response: 429, description: 'Demasiados intentos'),
        ]
    )]
    public function loginOptions(PasskeyLoginOptionsRequest $request): JsonResponse
    {
        $email = $request->validated('email');

        return response()->json([
            'success' => true,
            'data' => $this->webAuthnService->beginAuthentication(is_string($email) ? $email : null, null, 'login'),
        ]);
    }

    #[OA\Post(
        path: '/api/auth/passkeys/login/verify',
        operationId: 'passkeyLoginVerify',
        summary: 'Autenticar mediante aserción Passkey WebAuthn',
        description: 'Verifica criptográficamente la firma WebAuthn, el rpIdHash, el origin y el contador anti-clonación signCount, y emite un token Sanctum multi-dispositivo.',
        tags: ['Autenticación'],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['challenge_id', 'credential_id', 'client_data_json', 'authenticator_data', 'signature'],
                properties: [
                    new OA\Property(property: 'challenge_id', type: 'string'),
                    new OA\Property(property: 'credential_id', type: 'string'),
                    new OA\Property(property: 'client_data_json', type: 'string'),
                    new OA\Property(property: 'authenticator_data', type: 'string'),
                    new OA\Property(property: 'signature', type: 'string'),
                    new OA\Property(property: 'device_name', type: 'string', nullable: true),
                ]
            )
        ),
        responses: [
            new OA\Response(response: 200, description: 'Autenticación Passkey exitosa'),
            new OA\Response(response: 422, description: 'Firma, desafío o contador signCount inválido'),
            new OA\Response(response: 429, description: 'Demasiados intentos'),
        ]
    )]
    public function loginVerify(PasskeyLoginVerifyRequest $request): JsonResponse
    {
        $validated = $request->validated();
        $deviceName = isset($validated['device_name']) && is_string($validated['device_name'])
            ? $validated['device_name']
            : null;

        $session = $this->webAuthnService->verifyAuthenticationAndIssueSession(
            payload: $validated,
            deviceName: $deviceName,
            ipAddress: $request->ip(),
            userAgent: $request->userAgent(),
        );

        return response()->json([
            'success' => true,
            'message' => 'Login con Passkey exitoso',
            'user' => new UsuarioResource($session['usuario']),
            'token' => $session['token'],
            'permissions' => $session['permissions'],
            'user_verified' => $session['user_verified'],
        ]);
    }
}
