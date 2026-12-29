<?php

declare(strict_types=1);

namespace Tests\Unit\Services\Observability;

use App\Http\Middleware\SunsetMonitorMiddleware;
use App\Services\Observability\DeprecationTelemetryService;
use Carbon\Carbon;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

#[CoversClass(DeprecationTelemetryService::class)]
class DeprecationTelemetryServiceTest extends TestCase
{
    private DeprecationTelemetryService $service;

    protected function setUp(): void
    {
        parent::setUp();
        $this->service = new DeprecationTelemetryService();
        $this->service->reset();
    }

    #[Test]
    public function ignores_unknown_alias_patterns_to_preserve_bounded_cardinality(): void
    {
        $this->service->recordHit('api/unknown/*', '/api/other', 42);

        $summary = $this->service->getSummary();

        $this->assertSame(count(SunsetMonitorMiddleware::DEPRECATED_ALIASES), $summary['total_tracked_aliases']);
        $this->assertSame(0, $summary['total_hits']);
        $this->assertSame(0, $summary['active_aliases_count']);
        $this->assertTrue($summary['ready_for_sunset']);
    }

    #[Test]
    public function tracks_hits_distinct_tenants_and_sorts_by_descending_volume(): void
    {
        $this->service->recordHit('api/v4/*', '/api', 10);
        $this->service->recordHit('api/v4/*', '/api', 10);
        $this->service->recordHit('api/v4/*', '/api', 20);
        $this->service->recordHit('api/user', '/api/me', 5);

        $summary = $this->service->getSummary();

        $this->assertSame(4, $summary['total_hits']);
        $this->assertSame(2, $summary['active_aliases_count']);
        $this->assertFalse($summary['ready_for_sunset']);

        $top = $summary['aliases'][0];
        $this->assertSame('api/v4/*', $top['pattern']);
        $this->assertSame(3, $top['hits']);
        $this->assertSame(2, $top['active_tenants_count']);
        $this->assertSame([10, 20], $top['active_tenant_ids']);
        $this->assertNotNull($top['last_hit_at']);

        $second = $summary['aliases'][1];
        $this->assertSame('api/user', $second['pattern']);
        $this->assertSame(1, $second['hits']);
        $this->assertSame([5], $second['active_tenant_ids']);
    }

    #[Test]
    public function computes_days_until_sunset_accurately_and_clamps_to_zero_past_deadline(): void
    {
        $before = Carbon::parse('2027-03-10T00:00:00Z', 'UTC');
        $after = Carbon::parse('2027-04-01T00:00:00Z', 'UTC');

        $this->assertSame(5, $this->service->daysUntilSunset($before));
        $this->assertSame(0, $this->service->daysUntilSunset($after));
    }

    #[Test]
    public function reset_clears_all_recorded_counters(): void
    {
        $this->service->recordHit('api/v4/*', '/api', 99);
        $this->assertSame(1, $this->service->getSummary()['total_hits']);

        $this->service->reset();

        $summary = $this->service->getSummary();
        $this->assertSame(0, $summary['total_hits']);
        $this->assertTrue($summary['ready_for_sunset']);
    }
}
