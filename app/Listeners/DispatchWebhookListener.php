<?php

declare(strict_types=1);

namespace App\Listeners;

use App\Events\WebhookEvent;
use App\Services\WebhookDispatcherService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Queue\InteractsWithQueue;
use Spatie\Multitenancy\Jobs\NotTenantAware;

/**
 * Listener asíncrono que despacha WebhookEvent fuera de la transacción de BD
 * (FASE 51 — PERF-12: ShouldQueue + afterCommit + NotTenantAware).
 */
class DispatchWebhookListener implements ShouldQueue, NotTenantAware
{
    use InteractsWithQueue;

    public string $queue = 'webhooks';

    public bool $afterCommit = true;

    public int $tries = 3;

    public int $maxExceptions = 2;

    /** @var array<int, int> */
    public array $backoff = [15, 60, 180];

    public function __construct(
        private readonly WebhookDispatcherService $dispatcher,
    ) {
    }

    public function handle(WebhookEvent $event): void
    {
        if ($event->persistedInOutbox) {
            return;
        }

        $this->dispatcher->despachar(
            $event->evento,
            $event->empresaId,
            $event->payload,
        );
    }
}
