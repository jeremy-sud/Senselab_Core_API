<?php

declare(strict_types=1);

namespace Tests\Feature\Observability;

use App\Http\Middleware\TracingMiddleware;
use App\Listeners\Octane\ResetSenselabRequestState;
use App\Models\Empresa;
use App\Services\Observability\OpenTelemetryTracerService;
use App\Support\AppVersion;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use OpenTelemetry\SDK\Common\Future\CancellationInterface;
use OpenTelemetry\SDK\Common\Future\FutureInterface;
use OpenTelemetry\SDK\Trace\SpanExporter\InMemoryExporter;
use OpenTelemetry\SDK\Trace\SpanExporterInterface;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Certificación OpenTelemetry SDK + OTLP/HTTP Real (FASE 64.1 — ADR-003).
 */
class OpenTelemetryTracingTest extends TestCase
{
    use RefreshDatabase;

    private OpenTelemetryTracerService $otelService;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'tracing.otel.enabled' => true,
            'tracing.otel.sample_ratio' => 1.0,
            'tracing.service_name' => 'senselab-core-api-test',
        ]);

        $this->otelService = app(OpenTelemetryTracerService::class);
    }

    protected function tearDown(): void
    {
        $this->otelService->useCustomExporter(null);
        config(['tracing.otel.enabled' => false]);
        parent::tearDown();
    }

    #[Test]
    public function exports_otel_span_with_w3c_traceparent_normalized_attributes_and_zero_pii(): void
    {
        $exporter = new InMemoryExporter();
        $this->otelService->useCustomExporter($exporter);

        $empresa = Empresa::factory()->create();
        $empresa->makeCurrent();

        $incomingTraceId = '4bf92f3577b34da6a3ce929d0e0e4736';
        $incomingParentSpanId = '00f067aa0ba902b7';
        $incomingTraceparent = "00-{$incomingTraceId}-{$incomingParentSpanId}-01";

        $response = $this->withHeaders([
            'traceparent' => $incomingTraceparent,
        ])->getJson('/api/health/live?token=secret-jwt-123&email=cliente@empresa.cr&cedula=1-0123-0456');

        $response->assertStatus(200);
        $response->assertHeader('X-Trace-Id', $incomingTraceId);
        $response->assertHeader('X-Parent-Span-Id', $incomingParentSpanId);

        $responseTraceparent = (string) $response->headers->get('traceparent');
        $this->assertMatchesRegularExpression('/^00-' . $incomingTraceId . '-[0-9a-f]{16}-01$/', $responseTraceparent);

        $spans = $exporter->getSpans();
        $this->assertCount(1, $spans);

        $span = $spans[0];
        $this->assertSame($incomingTraceId, $span->getTraceId());
        $this->assertSame($incomingParentSpanId, $span->getParentSpanId());

        $attrs = $span->getAttributes()->toArray();
        $this->assertSame('GET', $attrs['http.request.method'] ?? null);
        $this->assertSame('/api/health/live', $attrs['http.route'] ?? null);
        $this->assertSame(200, $attrs['http.response.status_code'] ?? null);
        $this->assertSame(AppVersion::current(), $attrs['senselab.api.version'] ?? null);
        $this->assertSame((int) $empresa->id, $attrs['senselab.tenant.id'] ?? null);
        $this->assertFalse($attrs['senselab.api.deprecated'] ?? true);

        // Garantía Cero PII: ningún query param sensible aparece serializado en el span
        $serialized = json_encode([$span->getName(), $attrs], JSON_THROW_ON_ERROR);
        $this->assertStringNotContainsString('secret-jwt-123', $serialized);
        $this->assertStringNotContainsString('cliente@empresa.cr', $serialized);
        $this->assertStringNotContainsString('1-0123-0456', $serialized);
    }

    #[Test]
    public function fails_open_when_otlp_exporter_throws_without_affecting_http_response(): void
    {
        $failingExporter = new class () implements SpanExporterInterface {
            public function export(iterable $batch, ?CancellationInterface $cancellation = null): FutureInterface
            {
                throw new \RuntimeException('OTLP collector unreachable (simulated)');
            }

            public function shutdown(?CancellationInterface $cancellation = null): bool
            {
                return true;
            }

            public function forceFlush(?CancellationInterface $cancellation = null): bool
            {
                return true;
            }
        };

        $this->otelService->useCustomExporter($failingExporter);

        $response = $this->getJson('/api/health/live');

        $response->assertStatus(200);
        $this->assertTrue($response->headers->has('traceparent'));
        $this->assertTrue($response->headers->has('X-Trace-Id'));
    }

    #[Test]
    public function octane_request_reset_clears_leaked_otel_scopes_and_prevents_cross_request_bleed(): void
    {
        $exporter = new InMemoryExporter();
        $this->otelService->useCustomExporter($exporter);

        // Simular un span iniciado que quedó sin cerrar por una terminación abrupta
        $requestA = Request::create('/api/v4/legacy-probe', 'GET');
        $handleA = $this->otelService->startHttpServerSpan($requestA);
        $this->assertNotNull($handleA);

        // El listener de Octane limpia obligatoriamente el scope y exporta el span cerrado
        (new ResetSenselabRequestState())->handle((object) ['app' => app()]);

        $this->assertCount(1, $exporter->getSpans());
        $leakedAttrs = $exporter->getSpans()[0]->getAttributes()->toArray();
        $this->assertTrue($leakedAttrs['senselab.api.deprecated'] ?? false);
        $this->assertSame('/api', $leakedAttrs['senselab.api.successor'] ?? null);

        // El siguiente request independiente obtiene un traceId nuevo distinto (0 fuga cross-request)
        $middleware = new TracingMiddleware($this->otelService);
        $requestB = Request::create('/api/health/live', 'GET');
        $responseB = $middleware->handle($requestB, static fn (): JsonResponse => new JsonResponse(['ok' => true]));

        $this->assertNotSame($handleA['trace_id'], $responseB->headers->get('X-Trace-Id'));
        $this->assertCount(2, $exporter->getSpans());
    }

    #[Test]
    public function redacts_costa_rica_and_secret_pii_patterns(): void
    {
        $raw = 'Error para juan@dominio.cr cedula 1-0987-0654 IBAN CR05015202001026284066 Bearer eyJhbGciOiJIUzI1NiJ9';
        $redacted = $this->otelService->redactPii($raw);

        $this->assertStringNotContainsString('juan@dominio.cr', $redacted);
        $this->assertStringNotContainsString('1-0987-0654', $redacted);
        $this->assertStringNotContainsString('CR05015202001026284066', $redacted);
        $this->assertStringNotContainsString('eyJhbGciOiJIUzI1NiJ9', $redacted);
    }
}
