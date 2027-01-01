<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Services\Outbox\OutboxService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Spatie\Multitenancy\Jobs\NotTenantAware;

/**
 * Worker asíncrono `NotTenantAware` que drena `outbox_events` (FASE 68.2).
 */
class ProcessOutboxEventsJob implements ShouldQueue, NotTenantAware
{
    use Queueable;

    public int $tries = 3;

    public int $maxExceptions = 2;

    public int $timeout = 120;

    /** @var array<int, int> */
    public array $backoff = [15, 60, 180];

    public function __construct(
        public readonly int $limit = 100,
        public readonly ?string $channel = null,
    ) {
        $this->onQueue('webhooks');
    }

    public function handle(OutboxService $outboxService): void
    {
        $outboxService->relayBatch($this->limit, $this->channel);
    }
}
