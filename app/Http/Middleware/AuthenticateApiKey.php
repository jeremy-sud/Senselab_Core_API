<?php

declare(strict_types=1);

namespace App\Http\Middleware;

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
 * como tenant actual de la petición y registra el uso en `last_used_at`.
 */
class AuthenticateApiKey
{
    public function __construct(
        private readonly TenantApiKeyService $apiKeyService
    ) {
    }

    /**
     * Handle an incoming request.
     *
     * @param  \Closure(\Illuminate\Http\Request): (\Symfony\Component\HttpFoundation\Response)  $next
     */
    public function handle(Request $request, Closure $next, ?string $requiredEnvironment = null): Response
    {
        $rawKey = $this->extractKey($request);
        if ($rawKey === null) {
            return response()->json([
                'success' => false,
                'code' => 401,
                'message' => 'Cabecera X-API-Key requerida para autenticación B2B.',
            ], 401);
        }

        $apiKey = $this->apiKeyService->autenticar($rawKey, $requiredEnvironment);
        $empresa = $apiKey?->empresa;
        if (! $apiKey || ! $empresa instanceof Empresa) {
            return response()->json([
                'success' => false,
                'code' => 401,
                'message' => 'Llave de API inválida, revocada o no autorizada para este entorno.',
            ], 401);
        }

        // Establecer el inquilino actual de forma aislada y limpiar siempre en finally (seguro para workers/Octane)
        $empresa->makeCurrent();

        try {
            $request->attributes->set('api_key', $apiKey);
            $request->attributes->set('api_key_environment', $apiKey->environment);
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
