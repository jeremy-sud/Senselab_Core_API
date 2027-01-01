<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\Outbox\OutboxService;
use Illuminate\Console\Command;

/**
 * Comando CLI de relevo de Outbox Transaccional (`php artisan outbox:relay` — FASE 68.2).
 */
class RelayOutboxEventsCommand extends Command
{
    protected $signature = 'outbox:relay
                            {--limit=100 : Máximo de eventos a procesar por lote}
                            {--channel=all : Canal a procesar (all, webhook, hacienda, domain)}';

    protected $description = 'Procesa eventos pendientes del outbox transaccional hacia colas/webhooks con backoff y DLQ';

    public function handle(OutboxService $outboxService): int
    {
        $limit = max(1, (int) $this->option('limit'));
        $channelOption = (string) $this->option('channel');
        $channel = $channelOption === 'all' ? null : $channelOption;

        $stats = $outboxService->relayBatch($limit, $channel);

        $this->info(sprintf(
            'Outbox relay completado: processed=%d, dispatched=%d, retried=%d, dead_lettered=%d',
            $stats['processed'],
            $stats['dispatched'],
            $stats['retried'],
            $stats['dead_lettered']
        ));

        return self::SUCCESS;
    }
}
