<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Models\ApiKey;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Middleware `apikey.scope:*` (FASE 69.1): aplica principio de mínimo privilegio
 * verificando que la `ApiKey` autenticada posea el scope requerido.
 */
class CheckApiKeyScope
{
    /**
     * @param  \Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next, string ...$requiredScopes): Response
    {
        $apiKey = $request->attributes->get('api_key');
        if (! $apiKey instanceof ApiKey) {
            return response()->json([
                'success' => false,
                'code' => 401,
                'error_code' => 'API_KEY_MISSING',
                'message' => 'Autenticación X-API-Key requerida.',
            ], 401);
        }

        foreach ($requiredScopes as $scope) {
            if (! $apiKey->hasScope($scope)) {
                return response()->json([
                    'success' => false,
                    'code' => 403,
                    'error_code' => 'INSUFFICIENT_API_KEY_SCOPE',
                    'message' => "La llave de API carece del scope requerido: {$scope}.",
                    'required_scopes' => $requiredScopes,
                ], 403);
            }
        }

        return $next($request);
    }
}
