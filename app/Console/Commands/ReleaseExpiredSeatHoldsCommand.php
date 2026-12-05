<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\AsientoBloqueoTemporal;
use Illuminate\Console\Command;

/**
 * Libera automáticamente bloqueos temporales de asientos de transporte cuyo TTL expiró.
 */
class ReleaseExpiredSeatHoldsCommand extends Command
{
    protected $signature = 'transport:release-expired-holds';

    protected $description = 'Libera bloqueos temporales de asientos (asientos_bloqueos_temporales) cuyo tiempo expira_en venció';

    public function handle(): int
    {
        $released = AsientoBloqueoTemporal::withoutGlobalScopes()
            ->where('estado', 'bloqueado')
            ->where('expira_en', '<=', now())
            ->update(['estado' => 'expirado']);

        $this->info("Bloqueos de asientos expirados liberados: {$released}");

        return self::SUCCESS;
    }
}
