<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Services\Observability\OpenTelemetryTracerService;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * Distributed Tracing Middleware
 *
 * FASE 22 - Escalabilidad
 *
 * Implementa context propagation para distributed tracing.
 * Genera/propaga trace IDs a través de requests HTTP.
 *
 * Headers de entrada (contexto del cliente/servicio upstream):
 * - X-Trace-Id: ID de la traza completa
 * - X-Span-Id: ID del span padre
 *
 * Headers de salida (agregados a la respuesta):
 * - X-Trace-Id: ID de la traza (mismo que entrada o nuevo)
 * - X-Span-Id: ID del span de este request
 * - X-Response-Time: Tiempo de respuesta en ms
 *
 * Logging:
 * - Agrega trace_id y span_id al contexto de logs
 * - Registra inicio y fin de cada request con métricas
 *
 * @package App\Http\Middleware
 */
class TracingMiddleware
{
    /**
     * Headers de contexto de tracing.
     */
    private const string HEADER_TRACEPARENT = 'traceparent';
    private const string HEADER_TRACE_ID = 'X-Trace-Id';
    private const string HEADER_SPAN_ID = 'X-Span-Id';
    private const string HEADER_PARENT_SPAN_ID = 'X-Parent-Span-Id';
    private const string HEADER_RESPONSE_TIME = 'X-Response-Time';

    public function __construct(
        private readonly ?OpenTelemetryTracerService $otelTracer = null,
    ) {
    }

    /**
     * Handle an incoming request.
     */
    public function handle(Request $request, Closure $next): Response
    {
        $startTime = microtime(true);

        $otelTracer = $this->resolveOtelTracer();
        $otelHandle = $otelTracer?->startHttpServerSpan($request);

        $parsedTraceparent = OpenTelemetryTracerService::parseTraceparent($request->header(self::HEADER_TRACEPARENT));

        // Obtener o generar trace ID (prioridad: OTel activo → W3C traceparent → X-Trace-Id → nuevo)
        $traceId = $otelHandle['trace_id']
            ?? $parsedTraceparent['trace_id']
            ?? $request->header(self::HEADER_TRACE_ID)
            ?? $this->generateTraceId();

        // Obtener parent span ID si existe
        $parentSpanId = $otelHandle['parent_span_id']
            ?? $parsedTraceparent['parent_span_id']
            ?? $request->header(self::HEADER_SPAN_ID);

        // Generar span ID para este request
        $spanId = $otelHandle['span_id'] ?? $this->generateSpanId();
        $traceparent = $otelHandle['traceparent']
            ?? sprintf('00-%s-%s-01', $traceId, $spanId);

        // Almacenar en request para uso posterior
        $request->attributes->set('trace_id', $traceId);
        $request->attributes->set('span_id', $spanId);
        $request->attributes->set('parent_span_id', $parentSpanId);
        $request->attributes->set('traceparent', $traceparent);

        // Agregar al contexto de logging (DT-11: incluye tenant_id)
        Log::shareContext([
            'trace_id' => $traceId,
            'span_id' => $spanId,
            'parent_span_id' => $parentSpanId,
            'tenant_id' => $request->header('X-Empresa-Id') ?? $request->header('X-Tenant-Id'),
        ]);

        // Log inicio del request (si tracing está habilitado)
        if (config('tracing.enabled', false)) {
            $this->logRequestStart($request, $traceId, $spanId, $parentSpanId);
        }

        try {
            /** @var Response $response */
            $response = $next($request);
        } catch (\Throwable $e) {
            $otelTracer?->finishHttpServerSpan($otelHandle, $request, null, $e);
            throw $e;
        }

        $otelTracer?->finishHttpServerSpan($otelHandle, $request, $response);

        // Calcular tiempo de respuesta
        $responseTimeMs = (microtime(true) - $startTime) * 1000;

        // Agregar headers de tracing a la respuesta (W3C traceparent + legacy X-Trace-Id)
        $response->headers->set(self::HEADER_TRACEPARENT, $traceparent);
        $response->headers->set(self::HEADER_TRACE_ID, $traceId);
        $response->headers->set(self::HEADER_SPAN_ID, $spanId);
        $response->headers->set(self::HEADER_RESPONSE_TIME, sprintf('%.2fms', $responseTimeMs));

        if ($parentSpanId !== null) {
            $response->headers->set(self::HEADER_PARENT_SPAN_ID, $parentSpanId);
        }

        // Log fin del request (si tracing está habilitado)
        if (config('tracing.enabled', false)) {
            $this->logRequestEnd($request, $response, $traceId, $spanId, $responseTimeMs);
        }

        return $response;
    }

    /**
     * Limpia el contexto compartido de logs y scope OpenTelemetry al terminar el request (FrankenPHP/Octane safe).
     */
    public function terminate(Request $request, Response $response): void
    {
        $this->resolveOtelTracer()?->resetRequestScope();
        Log::flushSharedContext();
    }

    private function resolveOtelTracer(): ?OpenTelemetryTracerService
    {
        if ($this->otelTracer !== null) {
            return $this->otelTracer;
        }

        if (app()->bound(OpenTelemetryTracerService::class)) {
            return app(OpenTelemetryTracerService::class);
        }

        return null;
    }

    /**
     * Genera un Trace ID único (32 caracteres hex, compatible con W3C Trace Context).
     */
    private function generateTraceId(): string
    {
        return bin2hex(random_bytes(16));
    }

    /**
     * Genera un Span ID único (16 caracteres hex, compatible con W3C Trace Context).
     */
    private function generateSpanId(): string
    {
        return bin2hex(random_bytes(8));
    }

    /**
     * Log del inicio del request con contexto de tracing.
     */
    private function logRequestStart(
        Request $request,
        string $traceId,
        string $spanId,
        ?string $parentSpanId
    ): void {
        Log::debug('Request started', [
            'method' => $request->method(),
            'path' => $request->path(),
            'user_id' => $request->user()?->id,
            'tenant_id' => $request->user()?->empresa_id,
            'ip' => $request->ip(),
            'user_agent' => Str::limit($request->userAgent() ?? '', 100),
        ]);
    }

    /**
     * Log del fin del request con métricas.
     */
    private function logRequestEnd(
        Request $request,
        Response $response,
        string $traceId,
        string $spanId,
        float $responseTimeMs
    ): void {
        $logLevel = $this->determineLogLevel($response->getStatusCode(), $responseTimeMs);

        $user = $request->user() ?? auth('sanctum')->user();

        Log::log($logLevel, 'Request completed', [
            'method' => $request->method(),
            'route' => $request->route()?->uri() ?? $request->path(),
            'user_id' => $user?->getAuthIdentifier(),
            'empresa_id' => $user !== null && isset($user->empresa_id) ? (int) $user->empresa_id : null,
            'status_code' => $response->getStatusCode(),
            'response_time_ms' => round($responseTimeMs, 2),
            'memory_peak_mb' => round(memory_get_peak_usage(true) / 1024 / 1024, 2),
        ]);
    }

    /**
     * Determina el nivel de log según status code y tiempo de respuesta.
     */
    private function determineLogLevel(int $statusCode, float $responseTimeMs): string
    {
        // Errores de servidor → error
        if ($statusCode >= 500) {
            return 'error';
        }

        // Errores de cliente → warning
        if ($statusCode >= 400) {
            return 'warning';
        }

        // Respuestas lentas (>1s) → warning
        if ($responseTimeMs > 1000) {
            return 'warning';
        }

        // Normal → debug
        return 'debug';
    }
}
