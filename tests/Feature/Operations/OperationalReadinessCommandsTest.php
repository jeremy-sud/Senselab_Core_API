<?php

declare(strict_types=1);

namespace Tests\Feature\Operations;

use App\Services\Observability\DeprecationTelemetryService;
use Illuminate\Support\Facades\Artisan;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Certificación de comandos operativos de cutover FrankenPHP/Octane y Gate Pre-Sunset (FASE 65).
 */
class OperationalReadinessCommandsTest extends TestCase
{
    #[Test]
    public function verify_cutover_readiness_command_passes_all_technical_preconditions(): void
    {
        $exitCode = Artisan::call('ops:verify-cutover-readiness', ['--json' => true]);
        $output = Artisan::output();

        $this->assertSame(0, $exitCode, "Cutover readiness falló:\n{$output}");

        /** @var array<string, mixed> $decoded */
        $decoded = json_decode($output, true, 512, JSON_THROW_ON_ERROR);
        $this->assertTrue($decoded['ready'] ?? false);

        /** @var array<string, array{passed: bool, detail: string}> $checks */
        $checks = $decoded['checks'] ?? [];
        foreach (['php_extensions', 'octane_config', 'logging_no_uid_processor', 'cipher_aes256', 'version_ssot', 'frankenphp_dockerfile', 'opentelemetry_sdk', 'd6_previous_keys_support'] as $key) {
            $this->assertTrue($checks[$key]['passed'] ?? false, "Check '{$key}' falló: " . ($checks[$key]['detail'] ?? ''));
        }
    }

    #[Test]
    public function sunset_readiness_gate_blocks_before_deadline_and_with_active_hits_and_passes_only_when_safe(): void
    {
        /** @var DeprecationTelemetryService $telemetry */
        $telemetry = app(DeprecationTelemetryService::class);
        $telemetry->reset();

        // 1. Antes del 2027-03-14 (incluso con 0 hits) → BLOQUEADO (exit 1)
        $beforeCode = Artisan::call('api:sunset-readiness', [
            '--now' => '2026-12-30T15:00:00Z',
            '--json' => true,
        ]);
        /** @var array<string, mixed> $beforePayload */
        $beforePayload = json_decode(Artisan::output(), true, 512, JSON_THROW_ON_ERROR);

        $this->assertSame(1, $beforeCode);
        $this->assertFalse($beforePayload['can_remove_aliases']);
        $this->assertFalse($beforePayload['sunset_date_reached']);
        $this->assertGreaterThan(0, $beforePayload['days_until_sunset']);

        // 2. Después del 2027-03-14 pero CON tráfico activo → BLOQUEADO (exit 1)
        $telemetry->recordHit('api/v4/*', '/api', 7);

        $activeTrafficCode = Artisan::call('api:sunset-readiness', [
            '--now' => '2027-03-20T00:00:00Z',
            '--json' => true,
        ]);
        /** @var array<string, mixed> $activePayload */
        $activePayload = json_decode(Artisan::output(), true, 512, JSON_THROW_ON_ERROR);

        $this->assertSame(1, $activeTrafficCode);
        $this->assertFalse($activePayload['can_remove_aliases']);
        $this->assertTrue($activePayload['sunset_date_reached']);
        $this->assertFalse($activePayload['zero_traffic_window_30d']);
        $this->assertSame(1, $activePayload['total_hits_30d']);

        // 3. Después del 2027-03-14 Y con 0 tráfico → READY (exit 0)
        $telemetry->reset();

        $readyCode = Artisan::call('api:sunset-readiness', [
            '--now' => '2027-03-20T00:00:00Z',
            '--json' => true,
        ]);
        /** @var array<string, mixed> $readyPayload */
        $readyPayload = json_decode(Artisan::output(), true, 512, JSON_THROW_ON_ERROR);

        $this->assertSame(0, $readyCode);
        $this->assertTrue($readyPayload['can_remove_aliases']);
        $this->assertTrue($readyPayload['sunset_date_reached']);
        $this->assertTrue($readyPayload['zero_traffic_window_30d']);
        $this->assertSame(0, $readyPayload['days_until_sunset']);
    }
}
