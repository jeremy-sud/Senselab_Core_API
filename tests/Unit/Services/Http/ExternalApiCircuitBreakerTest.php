<?php

declare(strict_types=1);

namespace Tests\Unit\Services\Http;

use App\Services\Http\ExternalApiCircuitBreaker;
use Illuminate\Support\Facades\Cache;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class ExternalApiCircuitBreakerTest extends TestCase
{
    private ExternalApiCircuitBreaker $cb;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        $this->cb = new ExternalApiCircuitBreaker();
    }

    #[Test]
    public function opens_circuit_only_when_failures_reach_exact_threshold(): void
    {
        $this->assertFalse($this->cb->isOpen('hacienda'));
        $this->assertSame(0, $this->cb->failureCount('hacienda'));

        $this->cb->recordFailure('hacienda', threshold: 3, cooldownSeconds: 30);
        $this->assertSame(1, $this->cb->failureCount('hacienda'));
        $this->assertFalse($this->cb->isOpen('hacienda'));

        $this->cb->recordFailure('hacienda', threshold: 3, cooldownSeconds: 30);
        $this->assertSame(2, $this->cb->failureCount('hacienda'));
        $this->assertFalse($this->cb->isOpen('hacienda'));

        // Exact threshold (3rd failure) trips the breaker
        $this->cb->recordFailure('hacienda', threshold: 3, cooldownSeconds: 30);
        $this->assertSame(3, $this->cb->failureCount('hacienda'));
        $this->assertTrue($this->cb->isOpen('hacienda'));
    }

    #[Test]
    public function record_success_and_reset_clear_both_open_state_and_failure_counter(): void
    {
        $this->cb->recordFailure('bccr', threshold: 1, cooldownSeconds: 10);
        $this->assertTrue($this->cb->isOpen('bccr'));
        $this->assertSame(1, $this->cb->failureCount('bccr'));

        $this->cb->recordSuccess('bccr');
        $this->assertFalse($this->cb->isOpen('bccr'));
        $this->assertSame(0, $this->cb->failureCount('bccr'));

        $this->cb->recordFailure('bccr', threshold: 1, cooldownSeconds: 10);
        $this->assertTrue($this->cb->isOpen('bccr'));

        $this->cb->reset('bccr');
        $this->assertFalse($this->cb->isOpen('bccr'));
        $this->assertSame(0, $this->cb->failureCount('bccr'));
    }

    #[Test]
    public function normalizes_service_key_and_clamps_non_positive_threshold(): void
    {
        $this->cb->recordFailure('  BCCR ', threshold: 0, cooldownSeconds: 1);

        $this->assertTrue($this->cb->isOpen('bccr'));
        $this->assertSame(1, $this->cb->failureCount('bccr'));
    }
}
