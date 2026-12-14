<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Models\ReporteProgramado;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Spatie\Multitenancy\Jobs\NotTenantAware;

/**
 * Job orquestador de reportes programados (FASE 51 — fan-out 1 job por reporte).
 *
 * Implementa NotTenantAware para ejecución desde scheduler sin contexto HTTP;
 * delega cada reporte individual a SendSingleScheduledReportJob aislando fallos
 * y evitando timeouts monolíticos en la cola 'reports'.
 */
class DispatchScheduledReportsJob implements ShouldQueue, NotTenantAware
{
    use Queueable;

    public int $tries = 3;

    public int $maxExceptions = 2;

    public int $timeout = 120;

    /** @var array<int, int> */
    public array $backoff = [60, 120, 300];

    public function __construct()
    {
        $this->onQueue('reports');
    }

    public function handle(): void
    {
        $dispatched = 0;

        ReporteProgramado::withoutGlobalScopes()
            ->pendientesEjecucion()
            ->select(['id', 'empresa_id'])
            ->chunkById(100, function ($reportes) use (&$dispatched): void {
                foreach ($reportes as $reporte) {
                    SendSingleScheduledReportJob::dispatch(
                        (int) $reporte->id,
                        (int) $reporte->empresa_id,
                    );
                    $dispatched++;
                }
            });

        Log::info('DispatchScheduledReportsJob: Fan-out completado', [
            'reportes_despachados' => $dispatched,
        ]);
    }

    public function failed(\Throwable $exception): void
    {
        Log::error('DispatchScheduledReportsJob: Job falló permanentemente', [
            'error' => $exception->getMessage(),
        ]);
    }
}
