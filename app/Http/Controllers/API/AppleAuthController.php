<?php

declare(strict_types=1);

namespace App\Http\Controllers\API;

use App\Exceptions\DomainException;
use App\Http\Controllers\Controller;
use App\Services\Auth\AppleOAuthService;
use App\Services\Auth\OAuthProvisioningService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use OpenApi\Attributes as OA;

class AppleAuthController extends Controller
{
    public function __construct(
        private readonly AppleOAuthService $appleOAuth,
        private readonly OAuthProvisioningService $provisioning,
    ) {
    }

    /**
     * Redirige al usuario a la página de consentimiento de Apple.
     */
    #[OA\Get(
        path: '/api/apple/redirect',
        operationId: 'redirectToAppleOAuth',
        summary: 'Iniciar flujo Sign in with Apple',
        tags: ['Autenticación'],
        parameters: [
            new OA\Parameter(name: 'redirect_origin', in: 'query', required: false, schema: new OA\Schema(type: 'string', example: 'https://scisenselab.com')),
        ],
        responses: [
            new OA\Response(response: 302, description: 'Redirección hacia Apple ID'),
            new OA\Response(response: 422, description: 'redirect_origin no autorizado'),
        ]
    )]
    public function redirectToApple(Request $request): RedirectResponse
    {
        $redirectOrigin = $this->provisioning->validateRedirectOrigin(
            $request->query('redirect_origin') !== null ? (string) $request->query('redirect_origin') : null
        );

        $state = encrypt(['redirect_origin' => $redirectOrigin]);

        $query = http_build_query([
            'client_id' => config('services.apple.client_id'),
            'redirect_uri' => config('services.apple.redirect_uri'),
            'response_type' => 'code id_token',
            'response_mode' => 'form_post',
            'scope' => 'name email',
            'state' => $state,
        ]);

        return redirect()->away('https://appleid.apple.com/auth/authorize?' . $query);
    }

    /**
     * Maneja la respuesta del callback de Apple (POST debido a form_post).
     */
    #[OA\Post(
        path: '/api/apple/callback',
        operationId: 'handleAppleOAuthCallback',
        summary: 'Callback form_post de Sign in with Apple',
        description: 'Verifica criptográficamente el id_token contra el JWKS de Apple usando la lista blanca configurable de algoritmos asimétricos (services.apple.allowed_algorithms) y redirige al frontend autorizado con un código opaco de un solo uso (?oauth_code=...).',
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
                Log::warning('Error desencriptando state en Apple OAuth callback', ['error' => $e->getMessage()]);
            }
        }

        $idToken = $request->input('id_token');
        if (!is_string($idToken) || trim($idToken) === '') {
            Log::warning('No se recibió id_token en Apple OAuth callback.');
            return redirect()->away($this->provisioning->buildRedirectUrl($redirectOrigin, ['error' => 'apple_token_missing']));
        }

        try {
            $claims = $this->appleOAuth->verifyIdToken($idToken);

            $nombre = 'Usuario';
            $apellidos = 'Apple';
            $rawUser = $request->input('user');
            if (is_string($rawUser) && $rawUser !== '') {
                $appleUser = json_decode($rawUser, true);
                if (is_array($appleUser) && isset($appleUser['name']) && is_array($appleUser['name'])) {
                    $nombre = is_string($appleUser['name']['firstName'] ?? null) ? $appleUser['name']['firstName'] : 'Usuario';
                    $apellidos = is_string($appleUser['name']['lastName'] ?? null) ? $appleUser['name']['lastName'] : 'Apple';
                }
            }

            $usuario = $this->provisioning->provisionOrResolveUser($claims['email'], $nombre, $apellidos, 'apple');
            $oauthCode = $this->provisioning->issueExchangeCode($usuario, 'apple');

            return redirect()->away($this->provisioning->buildRedirectUrl($redirectOrigin, [
                'oauth_code' => $oauthCode,
            ]));
        } catch (AuthorizationException $e) {
            Log::warning('Cuenta inactiva o bloqueada en Apple OAuth callback', ['error' => $e->getMessage()]);

            return redirect()->away($this->provisioning->buildRedirectUrl($redirectOrigin, ['error' => 'account_inactive']));
        } catch (DomainException|AuthenticationException $e) {
            $status = $e instanceof DomainException ? $e->getHttpStatusCode() : 401;
            Log::warning('Validación rechazada en Apple OAuth callback', [
                'status' => $status,
                'error' => $e->getMessage(),
            ]);

            $errorCode = $status === 403 ? 'account_inactive' : 'apple_invalid_token';

            return redirect()->away($this->provisioning->buildRedirectUrl($redirectOrigin, ['error' => $errorCode]));
        } catch (\Throwable $e) {
            Log::error('Error en el proceso de autenticación de Apple', ['error' => $e->getMessage()]);

            return redirect()->away($this->provisioning->buildRedirectUrl($redirectOrigin, ['error' => 'oauth_exception']));
        }
    }
}
