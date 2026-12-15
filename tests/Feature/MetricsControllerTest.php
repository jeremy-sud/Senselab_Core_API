<?php

declare(strict_types=1);

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Tests estrictos (sin tautologías — FASE 55 QA-03) para /api/metrics y /api/metrics/health.
 */
#[CoversClass(\App\Http\Controllers\MetricsController::class)]
#[Group('monitoring')]
class MetricsControllerTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function test_metrics_endpoint_retorna_formato_prometheus(): void
    {
        config()->set('trustedproxy.metrics_allowed_ips', ['127.0.0.1']);

        $response = $this->withServerVariables(['REMOTE_ADDR' => '127.0.0.1'])
            ->get('/api/metrics');

        $response->assertStatus(200);
        $this->assertStringContainsString('text/plain', (string) $response->headers->get('Content-Type'));

        $content = (string) $response->getContent();
        $this->assertTrue(
            str_contains($content, '# HELP') || str_contains($content, '# TYPE'),
            'Metrics output must contain Prometheus format comments'
        );
    }

    #[Test]
    public function test_health_endpoint_retorna_json_status(): void
    {
        config()->set('trustedproxy.metrics_allowed_ips', ['127.0.0.1']);

        $response = $this->withServerVariables(['REMOTE_ADDR' => '127.0.0.1'])
            ->getJson('/api/metrics/health');

        $response->assertStatus(200)
            ->assertJsonStructure([
                'healthy',
                'timestamp',
            ])
            ->assertJsonPath('healthy', true);
    }

    #[Test]
    public function test_metrics_bloquea_ip_externa_sin_token_y_permite_con_bearer_valido(): void
    {
        config()->set('trustedproxy.metrics_allowed_ips', ['127.0.0.1']);
        config()->set('trustedproxy.metrics_bearer_token', 'prometheus-scrape-secret-v510');

        // Sin token desde IP externa → 403 obligatorio
        $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.77'])
            ->get('/api/metrics')
            ->assertStatus(403);

        // Con token Bearer válido desde IP externa → 200 obligatorio
        $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.77'])
            ->withHeader('Authorization', 'Bearer prometheus-scrape-secret-v510')
            ->get('/api/metrics')
            ->assertStatus(200);
    }
}
