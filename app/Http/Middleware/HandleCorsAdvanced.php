<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Illuminate\Support\Facades\Log;

/**
 * Middleware Personalizado de CORS con Logging y Auditoría
 *
 * Complementa el middleware nativo HandleCors de Laravel
 * proporcionando logging detallado, validación adicional de orígenes
 * y protección contra ataques CORS
 *
 * FASE 1.2: CORS + Security Headers
 * @see https://owasp.org/www-community/CORS_Misconfiguration
 */
class HandleCorsAdvanced
{
    /**
     * Handle an incoming CORS request.
     *
     * @param  \Illuminate\Http\Request  $request
     * @param  \Closure  $next
     * @return \Symfony\Component\HttpFoundation\Response
     */
    public function handle(Request $request, Closure $next): Response
    {
        // Obtener configuración CORS desde config/cors.php
        /** @var array<int, string> $allowedOrigins */
        $allowedOrigins = config('cors.allowed_origins', []);
        $requestOrigin = $request->header('Origin');

        // Log de solicitud CORS (útil para auditoría)
        if ($requestOrigin) {
            Log::channel('cors')->debug('CORS Request', [
                'origin' => $requestOrigin,
                'method' => $request->method(),
                'path' => $request->path(),
                'user_id' => $request->user()?->id,
                'ip' => $request->ip(),
                'timestamp' => now()->toIso8601String(),
            ]);
        }

        // Ejecutar el siguiente middleware (HandleCors nativo)
        $response = $next($request);

        // Validación adicional: Si el origen no está permitido, registrar advertencia
        /** @var array<int, string> $allowedPatterns */
        $allowedPatterns = config('cors.allowed_origins_patterns', []);
        if ($requestOrigin && !$this->isOriginAllowed($requestOrigin, $allowedOrigins, $allowedPatterns)) {
            Log::channel('cors')->warning('Blocked CORS Request', [
                'origin' => $requestOrigin,
                'method' => $request->method(),
                'path' => $request->path(),
                'reason' => 'Origin not in allowed list',
                'ip' => $request->ip(),
            ]);
        }

        // Agregar header X-Request-ID para correlacionar logs
        if (!$response->headers->has('X-Request-ID')) {
            $response->headers->set('X-Request-ID', (string) \Illuminate\Support\Str::uuid());
        }

        return $response;
    }

    /**
     * Verificar si un origen está permitido por lista exacta o por patrones regex (*.scisenselab.com).
     *
     * @param  string  $origin
     * @param  array<int, string>  $allowedOrigins
     * @param  array<int, string>  $allowedPatterns
     * @return bool
     */
    private function isOriginAllowed(string $origin, array $allowedOrigins, array $allowedPatterns = []): bool
    {
        foreach ($allowedOrigins as $allowed) {
            if ($allowed === $origin) {
                return true;
            }

            if ($allowed !== '' && str_contains($allowed, '*')) {
                $wildcardRegex = '#^' . str_replace('\*', '[a-zA-Z0-9-]+', preg_quote($allowed, '#')) . '$#';
                if (@preg_match($wildcardRegex, $origin) === 1) {
                    return true;
                }
            }
        }

        foreach ($allowedPatterns as $pattern) {
            $trimmed = trim($pattern);
            if ($trimmed === '') {
                continue;
            }

            $regex = ($trimmed[0] === '#' || $trimmed[0] === '/')
                ? $trimmed
                : '#\A' . str_replace('#', '\#', $trimmed) . '\z#';

            if (@preg_match($regex, $origin) === 1) {
                return true;
            }
        }

        return false;
    }
}
