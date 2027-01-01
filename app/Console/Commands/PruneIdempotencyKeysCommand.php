<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\Http\IdempotencyService;
use Illuminate\Console\Command;

/**
 * Purga diaria de llaves `api_idempotency_keys` vencidas (> 24 h) — FASE 68.1.
 */
class PruneIdempotencyKeysCommand extends Command
{
    protected $signature = 'idempotency:prune';

    protected $description = 'Elimina llaves Idempotency-Key expiradas de api_idempotency_keys';

    public function handle(IdempotencyService $service): int
    {
        $deleted = $service->pruneExpired();
        $this->info("Se purgaron {$deleted} llaves de idempotencia expiradas.");

        return self::SUCCESS;
    }
}
