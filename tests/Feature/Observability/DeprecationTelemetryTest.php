<?php

declare(strict_types=1);

namespace Tests\Feature\Observability;

use App\Http\Middleware\SunsetMonitorMiddleware;
use App\Services\Observability\DeprecationTelemetryService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Suite de verificación Pre-Sunset ADR-002 (FASE 62.3 — TD-08).
 *
 * Certifica:
 * - Registro acotado (<= 14 alias) de hits e inquilinos activos al invocar rutas deprecadas.
 * - Exposición de métricas Prometheus `senselab_api_deprecated_requests_total` y
 *   `senselab_api_deprecated_days_until_sunset` en `GET /api/metrics`.
 * - Control de acceso RBAC (`permission:ver-configuracion`) y payload de `GET /api/observabilidad/deprecations`.
 */
class DeprecationTelemetryTest extends TestCase
{
    use RefreshDatabase;

    private DeprecationTelemetryService $telemetry;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedRoles();
        $this->seedPermisos();
        $this->telemetry = app(DeprecationTelemetryService::class);
        $this->telemetry->reset();
    }

    #[Test]
    public function deprecated_alias_records_hit_tenant_and_emits_rfc8594_headers(): void
    {
        $empresa = $this->createEmpresa(['num_identificacion_dgt' => '3-101-770001']);
        $user = $this->createUsuario(['empresa_id' => $empresa->id], ['Administrador']);

        $response = $this->actingAs($user, 'sanctum')->getJson('/api/user');

        $response->assertOk()
            ->assertHeader('Deprecation', '@1797206400')
            ->assertHeader('Sunset', 'Sun, 14 Mar 2027 23:59:59 GMT');

        $summary = $this->telemetry->getSummary();

        $this->assertSame(SunsetMonitorMiddleware::SUNSET_ISO_DATE, $summary['sunset_date']);
        $this->assertSame(count(SunsetMonitorMiddleware::DEPRECATED_ALIASES), $summary['total_tracked_aliases']);
        $this->assertSame(1, $summary['total_hits']);
        $this->assertSame(1, $summary['active_aliases_count']);
        $this->assertFalse($summary['ready_for_sunset']);

        $apiUserEntry = collect($summary['aliases'])->firstWhere('pattern', 'api/user');
        $this->assertIsArray($apiUserEntry);
        $this->assertSame('/api/me', $apiUserEntry['successor']);
        $this->assertSame(1, $apiUserEntry['hits']);
        $this->assertSame(1, $apiUserEntry['active_tenants_count']);
        $this->assertSame([$empresa->id], $apiUserEntry['active_tenant_ids']);
        $this->assertNotNull($apiUserEntry['last_hit_at']);
    }

    #[Test]
    public function deprecations_observability_endpoint_enforces_rbac_and_returns_live_summary(): void
    {
        $empresa = $this->createEmpresa(['num_identificacion_dgt' => '3-101-770002']);
        $basicUser = $this->createUsuario(['empresa_id' => $empresa->id], ['Usuario']);
        $adminUser = $this->createUsuario(['empresa_id' => $empresa->id], ['Administrador']);

        // Usuario sin permiso ver-configuracion recibe 403
        $this->actingAs($basicUser, 'sanctum')
            ->getJson('/api/observabilidad/deprecations')
            ->assertForbidden();

        // Invocar un alias deprecado antes de consultar el tablero
        $this->actingAs($adminUser, 'sanctum')->getJson('/api/user')->assertOk();

        // Administrador con permiso ver-configuracion recibe resumen completo
        $response = $this->actingAs($adminUser, 'sanctum')
            ->getJson('/api/observabilidad/deprecations');

        $response->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.sunset_date', SunsetMonitorMiddleware::SUNSET_ISO_DATE)
            ->assertJsonPath('data.total_tracked_aliases', 14)
            ->assertJsonPath('data.total_hits', 1)
            ->assertJsonPath('data.active_aliases_count', 1)
            ->assertJsonPath('data.ready_for_sunset', false)
            ->assertJsonPath('data.aliases.0.pattern', 'api/user')
            ->assertJsonPath('data.aliases.0.hits', 1);
    }

    #[Test]
    public function prometheus_metrics_endpoint_exposes_deprecation_counters_and_sunset_countdown(): void
    {
        $empresa = $this->createEmpresa(['num_identificacion_dgt' => '3-101-770003']);
        $adminUser = $this->createUsuario(['empresa_id' => $empresa->id], ['Super Administrador']);

        $this->actingAs($adminUser, 'sanctum')->getJson('/api/user')->assertOk();

        $metricsResponse = $this->actingAs($adminUser, 'sanctum')
            ->withServerVariables(['REMOTE_ADDR' => '127.0.0.1'])
            ->get('/api/metrics');

        $metricsResponse->assertOk();
        $body = (string) $metricsResponse->getContent();

        $this->assertStringContainsString('# TYPE senselab_api_deprecated_requests_total counter', $body);
        $this->assertStringContainsString('alias="api/user",successor="/api/me"} 1', $body);
        $this->assertStringContainsString('# TYPE senselab_api_deprecated_days_until_sunset gauge', $body);
        $this->assertStringContainsString('sunset_date="' . SunsetMonitorMiddleware::SUNSET_ISO_DATE . '"', $body);
    }
}
