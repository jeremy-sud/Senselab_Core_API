<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;

/**
 * Middleware de Logging Estructurado Post-Auth (FASE 54 — DT-11).
 *
 * - Reutiliza el único `trace_id` generado por TracingMiddleware (cero cabeceras duplicadas).
 * - Registra `user_id` y `empresa_id` reales en `terminate()` (post-`auth:sanctum`).
 * - Redacta query parameters sensibles (`token`, `code`, `api_key`, `password`, `email`, `secret`, `authorization`).
 * - Emite JSON estructurado hacia `php://stderr` (`stderr_json`) en contenedores/producción
 *   (configurable vía `LOG_REQUEST_CHANNEL`) y limpia `Log::flushSharedContext()` al finalizar.
 */
class LogRequest
{
    /**
     * Parámetros de query string que deben redactarse antes de escribir logs.
     *
     * @var list<string>
     */
    private const array SENSITIVE_QUERY_KEYS = [
        'token',
        'access_token',
        'refresh_token',
        'code',
        'otp',
        'api_key',
        'apikey',
        'key',
        'password',
        'passwd',
        'secret',
        'email',
        'correo',
        'authorization',
        'signature',
        'cedula',
        'iban',
    ];

    /**
     * @param  \Closure(\Illuminate\Http\Request): (\Symfony\Component\HttpFoundation\Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $startTime = microtime(true);
        $request->attributes->set('_log_request_start', $startTime);

        // Reutilizar el trace_id único establecido por TracingMiddleware (sin generar uno competidor)
        $traceId = $this->resolveTraceId($request);
        $request->attributes->set('trace_id', $traceId);

        try {
            $response = $next($request);

            // Asegurar cabecera única consistente con TracingMiddleware
            if (!$response->headers->has('X-Trace-Id')) {
                $response->headers->set('X-Trace-Id', $traceId);
            }

            return $response;
        } catch (\Throwable $exception) {
            $durationMs = (microtime(true) - $startTime) * 1000;
            $user = $request->user() ?? auth('sanctum')->user();

            $this->requestChannel()->error('http.request.failed', [
                'trace_id' => $traceId,
                'user_id' => $user?->getAuthIdentifier(),
                'empresa_id' => $user !== null && isset($user->empresa_id) ? (int) $user->empresa_id : null,
                'method' => $request->method(),
                'route' => $request->route()?->uri() ?? $request->path(),
                'query' => self::redactQueryParams($request->query()),
                'exception' => $exception::class,
                'exception_message' => $exception->getMessage(),
                'duration_ms' => round($durationMs, 2),
                'ip' => $request->ip(),
                'timestamp' => now()->toIso8601String(),
            ]);

            Log::flushSharedContext();

            throw $exception;
        }
    }

    /**
     * Logging estructurado post-auth (tras ejecución de auth:sanctum / auth.apikey)
     * y limpieza de contexto compartido para seguridad en FrankenPHP/Octane.
     */
    public function terminate(Request $request, Response $response): void
    {
        try {
            $startTime = $request->attributes->get('_log_request_start');
            $durationMs = is_float($startTime) ? max(0.0, (microtime(true) - $startTime) * 1000) : 0.0;

            $traceId = $this->resolveTraceId($request);
            $user = $request->user() ?? auth('sanctum')->user();
            $userId = $user?->getAuthIdentifier();
            $empresaId = $user !== null && isset($user->empresa_id) ? (int) $user->empresa_id : null;

            $statusCode = $response->getStatusCode();
            $route = $request->route()?->uri() ?? $request->path();
            $sanitizedQuery = self::redactQueryParams($request->query());

            $payload = [
                'trace_id' => $traceId,
                'user_id' => $userId,
                'empresa_id' => $empresaId,
                'ip' => $request->ip(),
                'method' => $request->method(),
                'route' => $route,
                'query' => $sanitizedQuery,
                'status_code' => $statusCode,
                'duration_ms' => round($durationMs, 2),
                'user_agent' => substr((string) ($request->userAgent() ?? ''), 0, 150),
                'timestamp' => now()->toIso8601String(),
            ];

            if ($statusCode >= 500) {
                $this->requestChannel()->error('http.request.completed', $payload);
            } elseif ($statusCode >= 400) {
                $this->requestChannel()->warning('http.request.completed', $payload);
            } else {
                $this->requestChannel()->info('http.request.completed', $payload);
            }

            if ($durationMs > 1000.0) {
                Log::channel('performance')->warning('slow_request', [
                    'trace_id' => $traceId,
                    'route' => $route,
                    'method' => $request->method(),
                    'duration_ms' => round($durationMs, 2),
                    'user_id' => $userId,
                    'empresa_id' => $empresaId,
                    'status_code' => $statusCode,
                    'threshold_ms' => 1000,
                ]);
            }
        } finally {
            Log::flushSharedContext();
        }
    }

    /**
     * Redacta recursivamente parámetros de query string sensibles antes de registrar logs.
     *
     * @param array<string|int, mixed> $params
     * @return array<string|int, mixed>
     */
    public static function redactQueryParams(array $params): array
    {
        $clean = [];

        foreach ($params as $key => $value) {
            $normalizedKey = strtolower((string) $key);

            if (self::isSensitiveKey($normalizedKey)) {
                $clean[$key] = '[REDACTED]';
                continue;
            }

            if (is_array($value)) {
                $clean[$key] = self::redactQueryParams($value);
            } elseif (is_string($value) && filter_var($value, FILTER_VALIDATE_EMAIL) !== false) {
                $clean[$key] = '[REDACTED_EMAIL]';
            } else {
                $clean[$key] = $value;
            }
        }

        return $clean;
    }

    private static function isSensitiveKey(string $normalizedKey): bool
    {
        foreach (self::SENSITIVE_QUERY_KEYS as $sensitive) {
            if ($normalizedKey === $sensitive || str_contains($normalizedKey, $sensitive)) {
                return true;
            }
        }

        return false;
    }

    private function resolveTraceId(Request $request): string
    {
        $fromAttr = $request->attributes->get('trace_id');
        if (is_string($fromAttr) && $fromAttr !== '') {
            return $fromAttr;
        }

        $fromHeader = $request->header('X-Trace-Id') ?? $request->header('X-Trace-ID');
        if (is_string($fromHeader) && trim($fromHeader) !== '') {
            return trim($fromHeader);
        }

        return bin2hex(random_bytes(16));
    }

    private function requestChannel(): \Psr\Log\LoggerInterface
    {
        $configured = config('logging.request_channel');
        if (is_string($configured) && trim($configured) !== '') {
            return Log::channel(trim($configured));
        }

        if (app()->runningUnitTests() || defined('PHPUNIT_COMPOSER_INSTALL') || defined('__PHPUNIT_PHAR__')) {
            return Log::channel('null');
        }

        return Log::channel('stderr_json');
    }
}
