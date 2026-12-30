<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Http\Middleware\SunsetMonitorMiddleware;
use App\Services\Observability\DeprecationTelemetryService;
use Carbon\Carbon;
use Illuminate\Console\Command;

/**
 * Gate automatizado Pre-Sunset para el apagado de los 14 alias deprecados en v7.0.0 (FASE 65.3 — ADR-002).
 *
 * Retorna exit code 0 ÚNICAMENTE cuando:
 * 1. La fecha de referencia alcanzó o superó la fecha contractual Sunset (`2027-03-14T23:59:59Z`).
 * 2. La telemetría acumulada (ventana de 30 días) registra 0 hits en los 14 alias deprecados.
 */
class SunsetReadinessCommand extends Command
{
    protected $signature = 'api:sunset-readiness
        {--now= : Fecha ISO-8601 de referencia para simulación o verificación en CI (default: UTC now)}
        {--json : Emitir reporte estructurado en JSON}';

    protected $description = 'Evalúa si se cumplen las condiciones contractuales ADR-002 (fecha Sunset 2027-03-14 y 0 tráfico en 30 días) para retirar alias en v7.0.0.';

    public function __construct(
        private readonly DeprecationTelemetryService $telemetry,
    ) {
        parent::__construct();
    }

    public function handle(): int
    {
        $rawNow = $this->option('now');
        $reference = is_string($rawNow) && trim($rawNow) !== ''
            ? Carbon::parse($rawNow, 'UTC')
            : Carbon::now('UTC');

        $sunsetAt = Carbon::parse(SunsetMonitorMiddleware::SUNSET_ISO_DATE, 'UTC');
        $daysRemaining = $this->telemetry->daysUntilSunset($reference);
        $summary = $this->telemetry->getSummary();

        $sunsetDateReached = $reference->greaterThanOrEqualTo($sunsetAt);
        $zeroTrafficWindow = $summary['total_hits'] === 0;
        $canRemoveAliases = $sunsetDateReached && $zeroTrafficWindow;

        $payload = [
            'can_remove_aliases' => $canRemoveAliases,
            'reference_time_utc' => $reference->toIso8601String(),
            'sunset_date_utc' => $sunsetAt->toIso8601String(),
            'sunset_date_reached' => $sunsetDateReached,
            'days_until_sunset' => $daysRemaining,
            'zero_traffic_window_30d' => $zeroTrafficWindow,
            'total_tracked_aliases' => $summary['total_tracked_aliases'],
            'active_aliases_count' => $summary['active_aliases_count'],
            'total_hits_30d' => $summary['total_hits'],
            'active_aliases' => array_values(array_filter(
                $summary['aliases'],
                static fn (array $alias): bool => $alias['hits'] > 0
            )),
        ];

        if ((bool) $this->option('json')) {
            $this->line(json_encode($payload, JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));

            return $canRemoveAliases ? self::SUCCESS : self::FAILURE;
        }

        $this->line(sprintf('Referencia UTC : %s', $payload['reference_time_utc']));
        $this->line(sprintf('Fecha Sunset   : %s (días restantes: %d)', $payload['sunset_date_utc'], $daysRemaining));
        $this->line(sprintf('Hits (30 días) : %d (%d/%d alias activos)', $summary['total_hits'], $summary['active_aliases_count'], $summary['total_tracked_aliases']));

        if ($canRemoveAliases) {
            $this->info('READY FOR v7.0.0 SUNSET: Fecha alcanzada y tráfico cero verificado en los 14 alias.');

            return self::SUCCESS;
        }

        if (! $sunsetDateReached) {
            $this->warn("BLOCKED: Aún restan {$daysRemaining} días antes del Sunset contractual ({$payload['sunset_date_utc']}).");
        }

        if (! $zeroTrafficWindow) {
            $this->warn("BLOCKED: Persisten {$summary['total_hits']} hits activos en {$summary['active_aliases_count']} alias deprecados.");
        }

        return self::FAILURE;
    }
}
