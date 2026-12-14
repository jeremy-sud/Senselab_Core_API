<?php

// Exigir extensión nativa bcmath en producción para evitar redondeo float IEEE-754 en cálculos fiscales/financieros
if (!extension_loaded('bcmath')) {
    $runtimeEnv = (string) (getenv('APP_ENV') ?: ($_ENV['APP_ENV'] ?? ''));
    if ($runtimeEnv === 'production') {
        throw new \RuntimeException(
            'La extensión PHP bcmath es obligatoria en producción (instale php8.4-bcmath) para garantizar precisión financiera exacta.'
        );
    }
}

// Polyfill únicamente para entornos no productivos (local/CI) si php-bcmath no está instalado
if (!function_exists('bcadd')) {
    function bcadd($num1, $num2, $scale = null) {
        $res = (float)$num1 + (float)$num2;
        return $scale !== null ? number_format($res, $scale, '.', '') : (string)$res;
    }
}
if (!function_exists('bcsub')) {
    function bcsub($num1, $num2, $scale = null) {
        $res = (float)$num1 - (float)$num2;
        return $scale !== null ? number_format($res, $scale, '.', '') : (string)$res;
    }
}
if (!function_exists('bcmul')) {
    function bcmul($num1, $num2, $scale = null) {
        $res = (float)$num1 * (float)$num2;
        return $scale !== null ? number_format($res, $scale, '.', '') : (string)$res;
    }
}
if (!function_exists('bcdiv')) {
    function bcdiv($num1, $num2, $scale = null) {
        if ((float)$num2 == 0.0) return '0';
        $res = (float)$num1 / (float)$num2;
        return $scale !== null ? number_format($res, $scale, '.', '') : (string)$res;
    }
}
if (!function_exists('bccomp')) {
    function bccomp($num1, $num2, $scale = null) {
        $n1 = (float)$num1;
        $n2 = (float)$num2;
        if ($scale !== null) {
            $n1 = round($n1, $scale);
            $n2 = round($n2, $scale);
        }
        return $n1 <=> $n2;
    }
}

use App\Exceptions\DomainException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Str;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withCommands([
        __DIR__.'/../app/Console/Commands',
    ])
    ->withMiddleware(function (Middleware $middleware): void {
        // En APIs RESTful, no redirigir a 'login' en requests no autenticados; responder 401 Unauthorized
        $middleware->redirectGuestsTo(fn () => null);

        // Confiar únicamente en proxies inversos autorizados (Caddy local, red privada Docker o TRUSTED_PROXIES)
        $rawTrustedProxies = (string) (getenv('TRUSTED_PROXIES') ?: ($_ENV['TRUSTED_PROXIES'] ?? '127.0.0.1,::1,172.16.0.0/12,10.0.0.0/8,192.168.0.0/16'));
        $trustedProxies = $rawTrustedProxies === '*'
            ? '*'
            : array_values(array_filter(array_map('trim', explode(',', $rawTrustedProxies)), static fn (string $ip): bool => $ip !== ''));
        $middleware->trustProxies(at: $trustedProxies);

        $middleware->alias([
            'permission' => \App\Http\Middleware\CheckPermission::class,
            'security.headers' => \App\Http\Middleware\SecurityHeaders::class,
            'cors.advanced' => \App\Http\Middleware\HandleCorsAdvanced::class,
            'log.request' => \App\Http\Middleware\LogRequest::class,
            'throttle.granular' => \App\Http\Middleware\ThrottleRequestsWithRetryAfter::class,
            'metrics.request' => \App\Http\Middleware\RequestMetricsMiddleware::class,
            'metrics.auth' => \App\Http\Middleware\ProtectMetricsEndpoint::class,
            'auth.apikey' => \App\Http\Middleware\AuthenticateApiKey::class,
            // FASE 22: Escalabilidad
            'etag' => \App\Http\Middleware\ETagMiddleware::class,
            'tracing' => \App\Http\Middleware\TracingMiddleware::class,
            'sunset.monitor' => \App\Http\Middleware\SunsetMonitorMiddleware::class,
            // Suscripciones y Límites SaaS (Hito 3)
            'enforce.limits' => \App\Http\Middleware\EnforceTenantPlanLimits::class,
        ]);

        // FASE 51 (PERF-05): Garantizar que autenticación (Sanctum / API Key) resuelva el usuario
        // ANTES de evaluar cualquier middleware de rate limiting (evita bucket guest 30 req/min).
        $middleware->priority([
            \Illuminate\Auth\Middleware\Authenticate::class,
            \App\Http\Middleware\AuthenticateApiKey::class,
            \Illuminate\Routing\Middleware\ThrottleRequests::class,
            \Illuminate\Routing\Middleware\ThrottleRequestsWithRedis::class,
            \App\Http\Middleware\ThrottleRequestsWithRetryAfter::class,
        ]);

        // FASE 25.1: Extracción nativa de IP real y esquema HTTPS desde Cloudflare
        $middleware->prepend(\App\Http\Middleware\TrustCloudflareProxy::class);

        // CORS - Cross-Origin Resource Sharing (FASE 1.2)
        // Middleware nativo de Laravel que respeta config/cors.php
        // Debe ejecutarse PRIMERO para procesar preflight requests (OPTIONS)
        $middleware->prepend(\Illuminate\Http\Middleware\HandleCors::class);

        // Distributed Tracing (FASE 22 - Escalabilidad)
        // Propaga trace IDs y genera spans para cada request
        $middleware->append(\App\Http\Middleware\TracingMiddleware::class);

        // Request Logging - Logging estructurado (FASE 1.3)
        // Registra entrada/salida de requests con trace_id para correlación
        $middleware->append(\App\Http\Middleware\LogRequest::class);

        // Request Metrics - Métricas de requests HTTP (FASE 2.3)
        // Registra duración, memoria, status codes para observabilidad
        $middleware->append(\App\Http\Middleware\RequestMetricsMiddleware::class);

        // CORS Avanzado - Logging y auditoría personalizada (FASE 1.2)
        // Se ejecuta DESPUÉS de HandleCors para registrar detalles de CORS
        $middleware->append(\App\Http\Middleware\HandleCorsAdvanced::class);

        // Security Headers y Sunset Monitor envuelven por fuera a ETagMiddleware (FASE 51 — PERF-04)
        // para garantizar que las respuestas 304 Not Modified conserven HSTS, CSP y X-Frame-Options.
        $middleware->append(\App\Http\Middleware\SecurityHeaders::class);
        $middleware->append(\App\Http\Middleware\SunsetMonitorMiddleware::class);

        // ETag para conditional GET (FASE 22/51): ejecutado dentro de SecurityHeaders
        $middleware->append(\App\Http\Middleware\ETagMiddleware::class);

        // FASE 51 (PERF-05): Rate limiting post-auth atómico único en grupo 'api'
        // (eliminado ThrottleRequestsWithRetryAfter pre-auth global y la doble capa throttleApi())
        $middleware->appendToGroup('api', 'throttle:api');
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // FASE 15: Mapeo centralizado de excepciones de dominio a HTTP responses
        $exceptions->renderable(function (DomainException $e): JsonResponse {
            $traceId = request()->header('X-Trace-ID') ?? (string) Str::uuid();

            $response = [
                'success' => false,
                'message' => $e->getMessage(),
                'code' => $e->getHttpStatusCode(),
                'trace_id' => $traceId,
            ];

            if (config('app.debug')) {
                $response['exception'] = get_class($e);
                $response['file'] = $e->getFile();
                $response['line'] = $e->getLine();
            }

            return response()->json($response, $e->getHttpStatusCode())
                ->withHeaders(['X-Trace-ID' => $traceId]);
        });
    })->create();
