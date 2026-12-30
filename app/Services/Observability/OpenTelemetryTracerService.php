<?php

declare(strict_types=1);

namespace App\Services\Observability;

use App\Http\Middleware\SunsetMonitorMiddleware;
use App\Models\Empresa;
use App\Support\AppVersion;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use OpenTelemetry\API\Trace\Propagation\TraceContextPropagator;
use OpenTelemetry\API\Trace\SpanInterface;
use OpenTelemetry\API\Trace\SpanKind;
use OpenTelemetry\API\Trace\StatusCode;
use OpenTelemetry\Context\Context;
use OpenTelemetry\Context\ScopeInterface;
use OpenTelemetry\Contrib\Otlp\ContentTypes;
use OpenTelemetry\Contrib\Otlp\OtlpHttpTransportFactory;
use OpenTelemetry\Contrib\Otlp\SpanExporter as OtlpSpanExporter;
use OpenTelemetry\SDK\Common\Attribute\Attributes;
use OpenTelemetry\SDK\Resource\ResourceInfo;
use OpenTelemetry\SDK\Trace\Sampler\ParentBased;
use OpenTelemetry\SDK\Trace\Sampler\TraceIdRatioBasedSampler;
use OpenTelemetry\SDK\Trace\SpanExporterInterface;
use OpenTelemetry\SDK\Trace\SpanProcessor\SimpleSpanProcessor;
use OpenTelemetry\SDK\Trace\TracerProvider;
use Symfony\Component\HttpFoundation\Response;

/**
 * Servicio OpenTelemetry OTLP/HTTP para Senselab Core API (FASE 64.1 — ADR-003).
 *
 * - Usa `open-telemetry/sdk` + `open-telemetry/exporter-otlp` sobre transporte HTTP
 *   `application/json` (PSR-18/Guzzle, sin `ext-grpc` ni `ext-protobuf`).
 * - Soporta propagación estándar W3C `traceparent`/`tracestate` y atributos normalizados
 *   (`http.request.method`, `http.route`, `senselab.api.version`, `senselab.tenant.id`,
 *   `senselab.api.deprecated`), redactando estrictamente PII.
 * - Modo fail-open garantizado ante fallos de red/colector OTLP.
 * - Seguro para workers persistentes FrankenPHP/Octane mediante `resetRequestScope()`.
 */
class OpenTelemetryTracerService
{
    private ?TracerProvider $tracerProvider = null;

    private ?SpanExporterInterface $customExporter = null;

    /**
     * Pila de spans/scopes abiertos en el request actual para limpieza garantizada en Octane.
     *
     * @var list<array{span: SpanInterface, scope: ScopeInterface}>
     */
    private array $activeHandles = [];

    public function isEnabled(): bool
    {
        return (bool) config('tracing.otel.enabled', false);
    }

    /**
     * Inyecta un exportador personalizado (p. ej. `InMemoryExporter` en tests) y reconstruye el TracerProvider.
     */
    public function useCustomExporter(?SpanExporterInterface $exporter): void
    {
        $this->shutdownProvider();
        $this->customExporter = $exporter;
    }

    /**
     * Inicia un span HTTP servidor extrayendo el contexto W3C `traceparent` entrante.
     *
     * @return array{
     *     span: SpanInterface,
     *     scope: ScopeInterface,
     *     traceparent: string,
     *     trace_id: string,
     *     span_id: string,
     *     parent_span_id: string|null
     * }|null
     */
    public function startHttpServerSpan(Request $request): ?array
    {
        if (! $this->isEnabled()) {
            return null;
        }

        try {
            $provider = $this->getTracerProvider();
            $tracer = $provider->getTracer(
                'senselab.core.http',
                AppVersion::current()
            );

            $carrier = $this->extractIncomingCarrier($request);
            $parentContext = TraceContextPropagator::getInstance()->extract($carrier);
            $parentSpanContext = \OpenTelemetry\API\Trace\Span::fromContext($parentContext)->getContext();
            $parentSpanId = $parentSpanContext->isValid() ? $parentSpanContext->getSpanId() : null;

            $routeLabel = $this->resolveNormalizedRoute($request);
            $spanName = strtoupper($request->method()) . ' ' . $routeLabel;

            $attributes = [
                'http.request.method' => strtoupper($request->method()),
                'http.route' => $routeLabel,
                'url.scheme' => $request->getScheme(),
                'senselab.api.version' => AppVersion::current(),
            ];

            $deprecation = $this->detectDeprecatedAlias($request);
            $attributes['senselab.api.deprecated'] = $deprecation !== null;
            if ($deprecation !== null) {
                $attributes['senselab.api.successor'] = $deprecation['successor'];
            }

            $tenantId = $this->resolveTenantId($request);
            if ($tenantId !== null) {
                $attributes['senselab.tenant.id'] = $tenantId;
            }

            $span = $tracer->spanBuilder($spanName)
                ->setParent($parentContext)
                ->setSpanKind(SpanKind::KIND_SERVER)
                ->setAttributes($attributes)
                ->startSpan();

            $scope = $span->activate();
            $this->activeHandles[] = ['span' => $span, 'scope' => $scope];

            $outboundCarrier = [];
            TraceContextPropagator::getInstance()->inject($outboundCarrier, null, Context::getCurrent());

            $spanContext = $span->getContext();
            $traceId = $spanContext->getTraceId();
            $spanId = $spanContext->getSpanId();
            $traceparent = is_string($outboundCarrier['traceparent'] ?? null)
                ? $outboundCarrier['traceparent']
                : sprintf('00-%s-%s-01', $traceId, $spanId);

            return [
                'span' => $span,
                'scope' => $scope,
                'traceparent' => $traceparent,
                'trace_id' => $traceId,
                'span_id' => $spanId,
                'parent_span_id' => $parentSpanId,
            ];
        } catch (\Throwable $e) {
            Log::debug('OpenTelemetry startHttpServerSpan fail-open', [
                'error' => $this->redactPii($e->getMessage()),
            ]);

            return null;
        }
    }

    /**
     * Finaliza el span HTTP con el status code final, ruta resuelta, tenant post-auth y excepción si aplica.
     *
     * @param array{
     *     span: SpanInterface,
     *     scope: ScopeInterface,
     *     traceparent: string,
     *     trace_id: string,
     *     span_id: string,
     *     parent_span_id: string|null
     * }|null $handle
     */
    public function finishHttpServerSpan(
        ?array $handle,
        Request $request,
        ?Response $response = null,
        ?\Throwable $exception = null,
    ): void {
        if ($handle === null) {
            return;
        }

        $span = $handle['span'];
        $scope = $handle['scope'];

        try {
            $routeLabel = $this->resolveNormalizedRoute($request);
            $span->updateName(strtoupper($request->method()) . ' ' . $routeLabel);
            $span->setAttribute('http.route', $routeLabel);

            $tenantId = $this->resolveTenantId($request);
            if ($tenantId !== null) {
                $span->setAttribute('senselab.tenant.id', $tenantId);
            }

            if ($response !== null) {
                $statusCode = $response->getStatusCode();
                $span->setAttribute('http.response.status_code', $statusCode);

                if ($statusCode >= 500) {
                    $span->setStatus(StatusCode::STATUS_ERROR, "HTTP {$statusCode}");
                }
            }

            if ($exception !== null) {
                $span->setStatus(StatusCode::STATUS_ERROR, $this->redactPii($exception->getMessage()));
                $span->setAttribute('exception.type', $exception::class);
                $span->setAttribute('exception.message', $this->redactPii($exception->getMessage()));
            }
        } catch (\Throwable $e) {
            Log::debug('OpenTelemetry finishHttpServerSpan attribute error (fail-open)', [
                'error' => $this->redactPii($e->getMessage()),
            ]);
        } finally {
            $this->closeHandle($span, $scope);
        }
    }

    /**
     * Limpia cualquier scope/span residual y vacía el exportador (Octane / FrankenPHP safe).
     */
    public function resetRequestScope(): void
    {
        while ($this->activeHandles !== []) {
            $item = array_pop($this->activeHandles);
            try {
                $item['scope']->detach();
            } catch (\Throwable) {
                // Fail-open
            }
            try {
                $item['span']->end();
            } catch (\Throwable) {
                // Fail-open
            }
        }

        if ($this->tracerProvider !== null) {
            try {
                $this->tracerProvider->forceFlush();
            } catch (\Throwable $e) {
                Log::debug('OpenTelemetry forceFlush fail-open', [
                    'error' => $this->redactPii($e->getMessage()),
                ]);
            }
        }
    }

    /**
     * Redacta patrones PII (emails, tokens, tarjetas, IBAN CR, cédulas) antes de registrar atributos.
     */
    public function redactPii(string $value): string
    {
        if ($value === '') {
            return '';
        }

        $redacted = preg_replace([
            '/[A-Z0-9._%+-]+@[A-Z0-9.-]+\.[A-Z]{2,}/i',
            '/\bBearer\s+[A-Za-z0-9\-._~+\/]+=*\b/i',
            '/\b(?:sk|pk)_(?:live|test)_[A-Za-z0-9]{16,}\b/',
            '/\bCR\d{2}[0-9A-Z]{16,20}\b/i',
            '/\b(?:\d[ -]*?){13,19}\b/',
            '/\b\d-\d{4}-\d{4}\b/',
            '/\b[0-9]{9,12}\b/',
        ], '[REDACTED]', $value);

        return is_string($redacted) ? $redacted : '[REDACTED]';
    }

    /**
     * Parsea un header W3C `traceparent` (`00-{32hex}-{16hex}-{2hex}`).
     *
     * @return array{trace_id: string, parent_span_id: string, flags: string}|null
     */
    public static function parseTraceparent(?string $header): ?array
    {
        if (! is_string($header)) {
            return null;
        }

        $trimmed = strtolower(trim($header));
        if (preg_match('/^00-([0-9a-f]{32})-([0-9a-f]{16})-([0-9a-f]{2})$/', $trimmed, $m) !== 1) {
            return null;
        }

        if ($m[1] === str_repeat('0', 32) || $m[2] === str_repeat('0', 16)) {
            return null;
        }

        return [
            'trace_id' => $m[1],
            'parent_span_id' => $m[2],
            'flags' => $m[3],
        ];
    }

    private function getTracerProvider(): TracerProvider
    {
        if ($this->tracerProvider !== null) {
            return $this->tracerProvider;
        }

        $resource = ResourceInfo::create(Attributes::create([
            'service.name' => (string) config('tracing.service_name', 'senselab-core-api'),
            'service.version' => (string) config('tracing.service_version', AppVersion::current()),
            'service.namespace' => (string) config('tracing.otel.service_namespace', 'senselab'),
            'deployment.environment.name' => (string) config('tracing.environment', 'production'),
        ]));

        $sampleRatio = max(0.0, min(1.0, (float) config('tracing.otel.sample_ratio', 1.0)));
        $sampler = new ParentBased(new TraceIdRatioBasedSampler($sampleRatio));

        $exporter = $this->customExporter ?? $this->buildOtlpHttpExporter();
        $processor = new SimpleSpanProcessor($exporter, Log::getLogger());

        $this->tracerProvider = new TracerProvider([$processor], $sampler, $resource);

        return $this->tracerProvider;
    }

    private function buildOtlpHttpExporter(): SpanExporterInterface
    {
        $endpoint = (string) config('tracing.otel.endpoint', 'http://127.0.0.1:4318/v1/traces');
        $timeoutSeconds = max(0.1, ((int) config('tracing.otel.timeout_ms', 2000)) / 1000.0);
        $headers = $this->parseOtlpHeaders((string) config('tracing.otel.headers', ''));

        $logger = Log::getLogger();
        $transport = (new OtlpHttpTransportFactory())
            ->withLogger($logger)
            ->create(
                $endpoint,
                ContentTypes::JSON,
                $headers,
                null,
                $timeoutSeconds,
                100,
                1
            );

        return new OtlpSpanExporter($transport, $logger);
    }

    /**
     * @return array<string, string>
     */
    private function parseOtlpHeaders(string $raw): array
    {
        $trimmed = trim($raw);
        if ($trimmed === '') {
            return [];
        }

        $headers = [];
        foreach (explode(',', $trimmed) as $pair) {
            $pos = strpos($pair, '=');
            if ($pos === false) {
                continue;
            }
            $name = trim(substr($pair, 0, $pos));
            $value = trim(substr($pair, $pos + 1));
            if ($name !== '' && $value !== '') {
                $headers[$name] = $value;
            }
        }

        return $headers;
    }

    /**
     * @return array<string, string>
     */
    private function extractIncomingCarrier(Request $request): array
    {
        $carrier = [];
        $traceparent = $request->header('traceparent');
        if (is_string($traceparent) && self::parseTraceparent($traceparent) !== null) {
            $carrier['traceparent'] = strtolower(trim($traceparent));
        } else {
            $legacyTraceId = $request->header('X-Trace-Id');
            $legacySpanId = $request->header('X-Span-Id');
            if (
                is_string($legacyTraceId)
                && preg_match('/^[0-9a-f]{32}$/i', $legacyTraceId) === 1
                && is_string($legacySpanId)
                && preg_match('/^[0-9a-f]{16}$/i', $legacySpanId) === 1
            ) {
                $carrier['traceparent'] = sprintf('00-%s-%s-01', strtolower($legacyTraceId), strtolower($legacySpanId));
            }
        }

        $tracestate = $request->header('tracestate');
        if (is_string($tracestate) && trim($tracestate) !== '') {
            $carrier['tracestate'] = trim($tracestate);
        }

        return $carrier;
    }

    private function resolveNormalizedRoute(Request $request): string
    {
        $route = $request->route();
        if ($route !== null && $route->uri() !== '') {
            return '/' . ltrim($route->uri(), '/');
        }

        // Normalizar segmentos numéricos / UUID para prevenir cardinalidad ilimitada y PII en path
        $path = '/' . ltrim($request->path(), '/');
        $normalized = preg_replace(
            [
                '#/[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}#i',
                '#/\d+(?=/|$)#',
            ],
            ['/{uuid}', '/{id}'],
            $path
        );

        return is_string($normalized) ? $this->redactPii($normalized) : '/';
    }

    /**
     * @return array{pattern: string, successor: string}|null
     */
    private function detectDeprecatedAlias(Request $request): ?array
    {
        foreach (SunsetMonitorMiddleware::DEPRECATED_ALIASES as $pattern => $successor) {
            if ($request->is($pattern)) {
                return ['pattern' => $pattern, 'successor' => $successor];
            }
        }

        return null;
    }

    private function resolveTenantId(Request $request): ?int
    {
        $current = Empresa::current();
        if ($current instanceof Empresa) {
            return (int) $current->getKey();
        }

        $user = $request->user() ?? auth('sanctum')->user();
        if ($user !== null && isset($user->empresa_id) && is_numeric($user->empresa_id)) {
            return (int) $user->empresa_id;
        }

        return null;
    }

    private function closeHandle(SpanInterface $span, ScopeInterface $scope): void
    {
        $this->activeHandles = array_values(array_filter(
            $this->activeHandles,
            static fn (array $item): bool => $item['span'] !== $span
        ));

        try {
            $scope->detach();
        } catch (\Throwable) {
            // Fail-open
        }

        try {
            $span->end();
        } catch (\Throwable $e) {
            Log::debug('OpenTelemetry span end fail-open', [
                'error' => $this->redactPii($e->getMessage()),
            ]);
        }
    }

    private function shutdownProvider(): void
    {
        $this->resetRequestScope();
        if ($this->tracerProvider !== null) {
            try {
                $this->tracerProvider->shutdown();
            } catch (\Throwable) {
                // Fail-open
            }
            $this->tracerProvider = null;
        }
    }
}
