<?php

declare(strict_types=1);

namespace App\Http\Controllers\API;

use App\Exceptions\DomainException;
use App\Http\Controllers\Controller;
use App\Services\Auth\OAuthProvisioningService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Laravel\Socialite\Facades\Socialite;
use OpenApi\Attributes as OA;

class GoogleAuthController extends Controller
{
    public function __construct(
        private readonly OAuthProvisioningService $provisioning,
    ) {
    }

    /**
     * Redirige al usuario a la página de consentimiento de Google.
     */
    #[OA\Get(
        path: '/api/google/redirect',
        operationId: 'redirectToGoogleOAuth',
        summary: 'Iniciar flujo OAuth 2.0 con Google',
        tags: ['Autenticación'],
        parameters: [
            new OA\Parameter(name: 'redirect_origin', in: 'query', required: false, schema: new OA\Schema(type: 'string', example: 'https://scisenselab.com')),
        ],
        responses: [
            new OA\Response(response: 302, description: 'Redirección hacia Google OAuth'),
            new OA\Response(response: 422, description: 'redirect_origin no autorizado'),
        ]
    )]
    public function redirectToGoogle(Request $request): RedirectResponse
    {
        $redirectOrigin = $this->provisioning->validateRedirectOrigin(
            $request->query('redirect_origin') !== null ? (string) $request->query('redirect_origin') : null
        );

        /** @var \Laravel\Socialite\Two\AbstractProvider $driver */
        $driver = Socialite::driver('google');

        return $driver
            ->stateless()
            ->with([
                'state' => encrypt([
                    'redirect_origin' => $redirectOrigin,
                ]),
            ])
            ->redirect();
    }

    /**
     * Maneja la respuesta del callback de Google.
     */
    #[OA\Get(
        path: '/api/google/callback',
        operationId: 'handleGoogleOAuthCallback',
        summary: 'Callback OAuth 2.0 de Google',
        description: 'Verifica email_verified de Google, provisiona/resuelve el usuario y redirige al origen autorizado con un código opaco de un solo uso (?oauth_code=...).',
        tags: ['Autenticación'],
        responses: [
            new OA\Response(response: 302, description: 'Redirección al frontend autorizado con código opaco ?oauth_code=...'),
        ]
    )]
    public function handleCallback(Request $request): RedirectResponse
    {
        $redirectOrigin = OAuthProvisioningService::DEFAULT_REDIRECT_ORIGIN;

        if ($request->filled('state')) {
            try {
                $state = decrypt((string) $request->input('state'));
                if (is_array($state) && isset($state['redirect_origin']) && is_string($state['redirect_origin'])) {
                    $redirectOrigin = $this->provisioning->safeFallbackOrigin($state['redirect_origin']);
                }
            } catch (\Throwable $e) {
                Log::warning('Error desencriptando state en Google OAuth callback', ['error' => $e->getMessage()]);
            }
        }

        try {
            /** @var \Laravel\Socialite\Two\AbstractProvider $driver */
            $driver = Socialite::driver('google');
            $googleUser = $driver->stateless()->user();

            $email = $googleUser->getEmail();
            if (!is_string($email) || trim($email) === '') {
                Log::warning('No se pudieron obtener datos de email desde Google.');
                return redirect()->away($this->provisioning->buildRedirectUrl($redirectOrigin, ['error' => 'oauth_failed']));
            }

            $rawProfile = method_exists($googleUser, 'getRaw') ? $googleUser->getRaw() : ($googleUser->user ?? []);
            if (is_array($rawProfile)) {
                $verifiedFlag = $rawProfile['email_verified'] ?? $rawProfile['verified_email'] ?? null;
                $isVerified = ($verifiedFlag === true || $verifiedFlag === 'true' || $verifiedFlag === 1 || $verifiedFlag === '1');
                if (!$isVerified) {
                    Log::warning('Intento de login Google con correo no verificado', ['email' => $email]);
                    return redirect()->away($this->provisioning->buildRedirectUrl($redirectOrigin, ['error' => 'email_not_verified']));
                }
            }

            $fullName = trim((string) ($googleUser->getName() ?: 'Usuario'));
            $parts = explode(' ', $fullName, 2);
            $nombre = $parts[0] !== '' ? $parts[0] : 'Usuario';
            $apellidos = $parts[1] ?? 'Google';

            $usuario = $this->provisioning->provisionOrResolveUser($email, $nombre, $apellidos, 'google');
            $oauthCode = $this->provisioning->issueExchangeCode($usuario, 'google');

            return redirect()->away($this->provisioning->buildRedirectUrl($redirectOrigin, [
                'oauth_code' => $oauthCode,
            ]));
        } catch (AuthorizationException $e) {
            Log::warning('Cuenta inactiva o bloqueada en Google OAuth callback', ['error' => $e->getMessage()]);

            return redirect()->away($this->provisioning->buildRedirectUrl($redirectOrigin, ['error' => 'account_inactive']));
        } catch (DomainException|AuthenticationException $e) {
            $status = $e instanceof DomainException ? $e->getHttpStatusCode() : 401;
            Log::warning('Autenticación Google rechazada por regla de dominio', [
                'status' => $status,
                'error' => $e->getMessage(),
            ]);

            $errorCode = $status === 403 ? 'account_inactive' : 'oauth_failed';

            return redirect()->away($this->provisioning->buildRedirectUrl($redirectOrigin, ['error' => $errorCode]));
        } catch (\Illuminate\Database\QueryException|\PDOException $e) {
            Log::error('Error de base de datos en proceso de autenticación de Google', ['error' => $e->getMessage()]);

            return redirect()->away($this->provisioning->buildRedirectUrl($redirectOrigin, ['error' => 'database_unavailable']));
        } catch (\Throwable $e) {
            Log::error('Error en el proceso de autenticación de Google', ['error' => $e->getMessage()]);

            return redirect()->away($this->provisioning->buildRedirectUrl($redirectOrigin, ['error' => 'oauth_exception']));
        }
    }
}
