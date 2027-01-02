<?php

declare(strict_types=1);

namespace App\Http\Controllers\API;

use App\Http\Controllers\Controller;
use App\Http\Requests\MfaChallengeRequest;
use App\Http\Requests\MfaConfirmRequest;
use App\Http\Requests\MfaDisableRequest;
use App\Http\Requests\VerifyStepUpMfaRequest;
use App\Http\Resources\UsuarioResource;
use App\Models\Usuario;
use App\Services\Auth\AuthService;
use App\Services\Auth\MfaService;
use App\Services\Auth\StepUpAuthService;
use App\Services\Auth\WebAuthnService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use OpenApi\Attributes as OA;

class MfaController extends Controller
{
    public function __construct(
        private readonly AuthService $authService,
        private readonly MfaService $mfaService,
        private readonly StepUpAuthService $stepUpService,
        private readonly WebAuthnService $webAuthnService,
    ) {
    }

    #[OA\Post(
        path: '/api/login/mfa',
        operationId: 'loginMfa',
        summary: 'Completar el inicio de sesión con doble factor',
        description: 'Segundo paso del login. Recibe el mfa_token devuelto por /api/login y un código TOTP de 6 dígitos o un código de recuperación. El desafío expira a los 5 minutos y se invalida tras 5 códigos incorrectos.',
        tags: ['Autenticación'],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['mfa_token', 'code'],
                properties: [
                    new OA\Property(property: 'mfa_token', type: 'string', minLength: 64, maxLength: 64),
                    new OA\Property(property: 'code', type: 'string', example: '123456'),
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
                        new OA\Property(property: 'permissions', type: 'array', items: new OA\Items(type: 'string')),
                    ]
                )
            ),
            new OA\Response(response: 422, description: 'Desafío expirado o código incorrecto'),
            new OA\Response(response: 429, description: 'Demasiados intentos'),
        ]
    )]
    public function challenge(MfaChallengeRequest $request): JsonResponse
    {
        $session = $this->authService->completeMfaLogin(
            (string) $request->input('mfa_token'),
            (string) $request->input('code'),
        );

        return response()->json([
            'success' => true,
            'message' => 'Login exitoso',
            'user' => new UsuarioResource($session['usuario']),
            'token' => $session['token'],
            'permissions' => $session['permissions'],
        ]);
    }

    #[OA\Post(
        path: '/api/v5/tenant/security/mfa-setup',
        operationId: 'mfaSetup',
        summary: 'Iniciar la configuración del doble factor',
        description: 'Genera un secreto TOTP pendiente para el usuario autenticado. No exige MFA hasta confirmarlo con /mfa-confirm.',
        security: [['sanctum' => []]],
        tags: ['Seguridad'],
        responses: [
            new OA\Response(
                response: 200,
                description: 'Secreto generado',
                content: new OA\JsonContent(
                    properties: [
                        new OA\Property(property: 'secret', type: 'string', example: 'JBSWY3DPEHPK3PXP'),
                        new OA\Property(property: 'otpauth_url', type: 'string', example: 'otpauth://totp/Senselab:usuario%40correo.com?secret=...'),
                        new OA\Property(property: 'otpauth_uri', type: 'string', example: 'otpauth://totp/Senselab:usuario%40correo.com?secret=...'),
                    ]
                )
            ),
            new OA\Response(response: 401, description: 'No autenticado'),
            new OA\Response(response: 422, description: 'El doble factor ya está activo'),
        ]
    )]
    public function setup(Request $request): JsonResponse
    {
        /** @var Usuario $usuario */
        $usuario = $request->user();

        return response()->json($this->mfaService->beginEnrollment($usuario));
    }

    #[OA\Post(
        path: '/api/v5/tenant/security/mfa-confirm',
        operationId: 'mfaConfirm',
        summary: 'Confirmar y activar el doble factor',
        description: 'Valida un código generado por la app autenticadora contra el secreto guardado en el servidor y activa el MFA. Devuelve los códigos de recuperación una sola vez.',
        security: [['sanctum' => []]],
        tags: ['Seguridad'],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                properties: [
                    new OA\Property(property: 'code', type: 'string', example: '123456'),
                ]
            )
        ),
        responses: [
            new OA\Response(
                response: 200,
                description: 'Doble factor activado',
                content: new OA\JsonContent(
                    properties: [
                        new OA\Property(property: 'success', type: 'boolean', example: true),
                        new OA\Property(property: 'message', type: 'string', example: '2FA activado exitosamente.'),
                        new OA\Property(property: 'recovery_codes', type: 'array', items: new OA\Items(type: 'string', example: 'A1B2C-D3E4F')),
                    ]
                )
            ),
            new OA\Response(response: 401, description: 'No autenticado'),
            new OA\Response(response: 422, description: 'Código inválido'),
        ]
    )]
    public function confirm(MfaConfirmRequest $request): JsonResponse
    {
        /** @var Usuario $usuario */
        $usuario = $request->user();

        $recoveryCodes = $this->mfaService->confirmEnrollment($usuario, $request->verificationCode());

        return response()->json([
            'success' => true,
            'message' => '2FA activado exitosamente.',
            'recovery_codes' => $recoveryCodes,
        ]);
    }

    #[OA\Post(
        path: '/api/v5/tenant/security/mfa-disable',
        operationId: 'mfaDisable',
        summary: 'Desactivar el doble factor',
        description: 'Exige la contraseña actual y un código TOTP o de recuperación válido.',
        security: [['sanctum' => []]],
        tags: ['Seguridad'],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['password', 'code'],
                properties: [
                    new OA\Property(property: 'password', type: 'string', format: 'password'),
                    new OA\Property(property: 'code', type: 'string', example: '123456'),
                ]
            )
        ),
        responses: [
            new OA\Response(
                response: 200,
                description: 'Doble factor desactivado',
                content: new OA\JsonContent(
                    properties: [
                        new OA\Property(property: 'success', type: 'boolean', example: true),
                        new OA\Property(property: 'message', type: 'string', example: '2FA desactivado.'),
                    ]
                )
            ),
            new OA\Response(response: 401, description: 'No autenticado'),
            new OA\Response(response: 422, description: 'Contraseña o código incorrectos'),
        ]
    )]
    public function disable(MfaDisableRequest $request): JsonResponse
    {
        /** @var Usuario $usuario */
        $usuario = $request->user();

        $this->mfaService->disable(
            $usuario,
            (string) $request->input('password'),
            (string) $request->input('code'),
        );

        return response()->json([
            'success' => true,
            'message' => '2FA desactivado.',
        ]);
    }

    #[OA\Get(
        path: '/api/v5/tenant/security/step-up/status',
        operationId: 'stepUpStatus',
        summary: 'Consultar vigencia de verificación Step-Up MFA de la sesión actual',
        security: [['sanctum' => []]],
        tags: ['Seguridad'],
        responses: [
            new OA\Response(response: 200, description: 'Estado Step-Up actual'),
            new OA\Response(response: 401, description: 'No autenticado'),
        ]
    )]
    public function stepUpStatus(Request $request): JsonResponse
    {
        /** @var Usuario $usuario */
        $usuario = $request->user();

        return response()->json([
            'success' => true,
            'data' => $this->stepUpService->status($usuario),
        ]);
    }

    #[OA\Post(
        path: '/api/v5/tenant/security/step-up/passkey-options',
        operationId: 'stepUpPasskeyOptions',
        summary: 'Generar desafío WebAuthn para verificación Step-Up con Passkey',
        security: [['sanctum' => []]],
        tags: ['Seguridad'],
        responses: [
            new OA\Response(response: 200, description: 'Desafío WebAuthn para Step-Up generado'),
            new OA\Response(response: 401, description: 'No autenticado'),
        ]
    )]
    public function stepUpPasskeyOptions(Request $request): JsonResponse
    {
        /** @var Usuario $usuario */
        $usuario = $request->user();

        return response()->json([
            'success' => true,
            'data' => $this->webAuthnService->beginAuthentication(null, $usuario, 'step_up'),
        ]);
    }

    #[OA\Post(
        path: '/api/v5/tenant/security/step-up/verify',
        operationId: 'stepUpVerify',
        summary: 'Completar re-verificación Step-Up MFA (< 5 min)',
        description: 'Re-valida la identidad del usuario autenticado mediante código TOTP/recuperación o aserción WebAuthn Passkey y habilita operaciones críticas por 5 minutos.',
        security: [['sanctum' => []]],
        tags: ['Seguridad'],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                properties: [
                    new OA\Property(property: 'code', type: 'string', example: '123456', nullable: true),
                    new OA\Property(property: 'challenge_id', type: 'string', nullable: true),
                    new OA\Property(property: 'credential_id', type: 'string', nullable: true),
                    new OA\Property(property: 'client_data_json', type: 'string', nullable: true),
                    new OA\Property(property: 'authenticator_data', type: 'string', nullable: true),
                    new OA\Property(property: 'signature', type: 'string', nullable: true),
                ]
            )
        ),
        responses: [
            new OA\Response(response: 200, description: 'Verificación Step-Up aprobada'),
            new OA\Response(response: 401, description: 'No autenticado'),
            new OA\Response(response: 422, description: 'Código o aserción Passkey inválida'),
        ]
    )]
    public function stepUpVerify(VerifyStepUpMfaRequest $request): JsonResponse
    {
        /** @var Usuario $usuario */
        $usuario = $request->user();
        $result = $this->stepUpService->verify($usuario, $request->validated());

        return response()->json([
            'success' => true,
            'message' => 'Verificación Step-Up completada.',
            'data' => $result,
        ]);
    }
}
