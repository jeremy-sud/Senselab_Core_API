<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Models\ApiKey;
use App\Models\Empresa;
use App\Services\TenantApiKeyService;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;

/**
 * Middleware de autenticación máquina-a-máquina mediante cabecera `X-API-Key`
 * (o `Authorization: ApiKey <llave>`).
 *
 * Aísla el contexto multi-inquilino vinculando la `Empresa` propietaria de la llave
 * como tenant actual de la petición, valida expiración/gracia/allowlist IP y registra `last_used_at`.
 */
class AuthenticateApiKey
{
    public function __construct(
        private readonly TenantApiKeyService $apiKeyService
    ) {
    }

    /**
     * @param  \Closure(\Illuminate\Http\Request): (\Symfony\Component\HttpFoundation\Response)  $next
     */
    public function handle(Request $request, Closure $next, ?string $requiredEnvironment = null): Response
    {
        $rawKey = $this->extractKey($request);
        if ($rawKey === null) {
            return response()->json([
                'success' => false,
                'code' => 401,
                'error_code' => 'API_KEY_MISSING',
                'message' => 'Cabecera X-API-Key requerida para autenticación B2B.',
            ], 401);
        }

        $auth = $this->apiKeyService->autenticarConDetalle($rawKey, $requiredEnvironment, $request->ip());
        $apiKey = $auth['api_key'];
        $empresa = $apiKey?->empresa;

        if (! $apiKey instanceof ApiKey || ! $empresa instanceof Empresa) {
            return response()->json([
                'success' => false,
                'code' => $auth['status'],
                'error_code' => $auth['error_code'],
                'message' => $auth['message'] ?? 'Llave de API inválida, revocada o no autorizada para este entorno.',
            ], $auth['status']);
        }

        // Establecer el inquilino actual de forma aislada y limpiar siempre en finally (seguro para workers/Octane)
        $empresa->makeCurrent();

        try {
            $request->attributes->set('api_key', $apiKey);
            $request->attributes->set('api_key_environment', $apiKey->environment);
            $request->attributes->set('api_key_scopes', is_array($apiKey->scopes) ? $apiKey->scopes : []);
            $request->attributes->set('tenant_empresa_id', (int) $apiKey->empresa_id);

            Log::withContext([
                'empresa_id' => (int) $apiKey->empresa_id,
                'api_key_id' => (int) $apiKey->id,
                'api_key_env' => $apiKey->environment,
            ]);

            return $next($request);
        } finally {
            Empresa::forgetCurrent();
        }
    }

    private function extractKey(Request $request): ?string
    {
        $headerKey = $request->header('X-API-Key');
        if (is_string($headerKey) && trim($headerKey) !== '') {
            return trim($headerKey);
        }

        $authHeader = $request->header('Authorization');
        if (is_string($authHeader) && str_starts_with($authHeader, 'ApiKey ')) {
            $token = trim(substr($authHeader, 7));

            return $token !== '' ? $token : null;
        }

        return null;
    }
}
