<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Http\Middleware\SunsetMonitorMiddleware;
use App\Support\AppVersion;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Certifica la estrategia canónica de versionado SemVer y cabeceras HTTP (ADR-002).
 */
class VersioningContractTest extends TestCase
{
    #[Test]
    public function app_version_helper_exposes_canonical_semver_metadata(): void
    {
        $this->assertTrue(AppVersion::isValidSemVer(AppVersion::CURRENT));
        $this->assertFalse(AppVersion::isValidSemVer('v6.0'));
        $this->assertFalse(AppVersion::isValidSemVer('not-a-version'));

        config(['app.version' => AppVersion::CURRENT]);

        $parts = explode('.', AppVersion::CURRENT);

        $this->assertSame(AppVersion::CURRENT, AppVersion::current());
        $this->assertSame('v' . AppVersion::CURRENT, AppVersion::tag());
        $this->assertSame($parts[0], AppVersion::major());
        $this->assertSame($parts[0] . '.' . $parts[1], AppVersion::minorLine());
        $this->assertSame('senselab-core-api@' . AppVersion::CURRENT, AppVersion::sentryRelease());
        $this->assertSame('Senselab_Core_API/' . AppVersion::CURRENT, AppVersion::userAgent());
        $this->assertSame(
            'SenselabCoreAPI/' . AppVersion::CURRENT . ' (+https://api.scisenselab.com)',
            AppVersion::userAgent(includeUrl: true)
        );
    }

    #[Test]
    public function system_welcome_and_liveness_endpoints_report_canonical_version_and_header(): void
    {
        $expected = AppVersion::current();

        $welcome = $this->getJson('/api');
        $welcome->assertOk()
            ->assertHeader(AppVersion::HEADER_NAME, $expected)
            ->assertJsonPath('status', 'operational')
            ->assertJsonPath('version', $expected)
            ->assertJsonPath('api_versioning.strategy', 'canonical-uri-semver')
            ->assertJsonPath('api_versioning.canonical_prefix', AppVersion::CANONICAL_PREFIX)
            ->assertJsonPath('api_versioning.version_header', AppVersion::HEADER_NAME)
            ->assertJsonPath('api_versioning.sunset_date', SunsetMonitorMiddleware::SUNSET_ISO_DATE)
            ->assertJsonPath('license', 'Apache-2.0');

        $liveness = $this->getJson('/api/health/live');
        $liveness->assertOk()
            ->assertHeader(AppVersion::HEADER_NAME, $expected)
            ->assertJsonPath('status', 'alive')
            ->assertJsonPath('version', $expected);
    }

    #[Test]
    public function runtime_configs_align_with_version_ssot_and_expose_versioning_headers_in_cors(): void
    {
        $appConfig = require base_path('config/app.php');
        $tracingConfig = require base_path('config/tracing.php');
        $sentryConfig = require base_path('config/sentry.php');
        $corsConfig = require base_path('config/cors.php');

        $expectedVersion = (string) ($appConfig['version'] ?? '');
        $this->assertTrue(AppVersion::isValidSemVer($expectedVersion));
        $this->assertSame($expectedVersion, $tracingConfig['service_version'] ?? null);
        $this->assertNotEmpty($sentryConfig['release'] ?? null);
        $this->assertSame($expectedVersion, $sentryConfig['tags']['app_version'] ?? null);

        /** @var list<string> $exposed */
        $exposed = array_map('trim', is_array($corsConfig['exposed_headers'] ?? null) ? $corsConfig['exposed_headers'] : []);
        $this->assertContains(AppVersion::HEADER_NAME, $exposed);
        $this->assertContains('Deprecation', $exposed);
        $this->assertContains('Sunset', $exposed);
        $this->assertContains('Link', $exposed);
    }
}
