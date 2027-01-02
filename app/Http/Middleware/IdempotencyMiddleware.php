<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Services\Http\IdempotencyService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Middleware `idempotency` (FASE 68.1): aplica semántica de `Idempotency-Key`
 * en mutaciones HTTP críticas (opt-in cuando el cliente envía la cabecera).
 */
class IdempotencyMiddleware
{
    public function __construct(
        private readonly IdempotencyService $idempotencyService
    ) {
    }

    /**
     * @param  \Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        if (! (bool) config('idempotency.enabled', true)) {
            return $next($request);
        }

        $headerName = (string) config('idempotency.header', 'Idempotency-Key');
        $rawKey = $request->header($headerName);
        if (! is_string($rawKey)) {
            return $next($request);
        }

        $key = trim($rawKey);
        if ($key === '') {
            return $next($request);
        }

        if (! $this->idempotencyService->isValidKey($key)) {
            return response()->json([
                'success' => false,
                'code' => 422,
                'error_code' => 'INVALID_IDEMPOTENCY_KEY',
                'message' => 'La cabecera Idempotency-Key debe tener entre 1 y 128 caracteres alfanuméricos (.-_: permitidos).',
            ], 422);
        }

        $empresaId = $this->idempotencyService->resolveTenantId($request);
        if ($empresaId === null) {
            return $next($request);
        }

        return $this->idempotencyService->execute($request, $key, $empresaId, $next);
    }
}
