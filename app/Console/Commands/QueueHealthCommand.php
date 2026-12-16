<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\QueueObservabilityService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Redis;

/**
 * Sonda real de salud para workers de colas en Docker / Kubernetes (FASE 57 — OPS-03).
 *
 * Verifica conectividad real con el backend de colas (Redis Queue o BD) y
 * reporta el estado consolidado de las 7 colas del ecosistema Senselab.
 */
class QueueHealthCommand extends Command
{
    protected $signature = 'queue:health
        {--connection= : Conexión de colas a verificar (por defecto queue.default)}
        {--max-pending=1000 : Umbral máximo de jobs pendientes permitido en modo --strict}
        {--strict : Retornar fallo (exit 1) si la cola acumulada supera --max-pending}
        {--json : Emitir la salida en formato JSON estructurado}';

    protected $description = 'Verifica la salud y conectividad del backend de colas para probes de Kubernetes/Docker';

    public function handle(QueueObservabilityService $observability): int
    {
        $connectionOption = $this->option('connection');
        $connection = is_string($connectionOption) && trim($connectionOption) !== ''
            ? trim($connectionOption)
            : (string) config('queue.default', 'sync');

        $driver = (string) config("queue.connections.{$connection}.driver", $connection);
        $maxPending = max(1, (int) $this->option('max-pending'));
        $strict = (bool) $this->option('strict');

        $checks = [
            'connection' => $connection,
            'driver' => $driver,
            'backend_ok' => false,
            'total_pending_jobs' => 0,
            'failed_jobs_count' => 0,
            'status' => 'unhealthy',
            'checked_at' => now()->toIso8601String(),
        ];

        try {
            if ($driver === 'redis') {
                $redisConnection = (string) config("queue.connections.{$connection}.connection", 'queue');
                $pong = Redis::connection($redisConnection)->ping();
                if ($pong === false) {
                    throw new \RuntimeException("Redis queue connection [{$redisConnection}] did not respond to PING.");
                }
                Queue::connection($connection)->size('default');
            } elseif ($driver === 'database') {
                $dbConnection = config("queue.connections.{$connection}.connection");
                $conn = is_string($dbConnection) && $dbConnection !== '' ? DB::connection($dbConnection) : DB::connection();
                $conn->select('SELECT 1');
                Queue::connection($connection)->size('default');
            } else {
                // sync / null / array: verificar resolución de conexión sin excepción
                Queue::connection($connection)->size('default');
            }

            $checks['backend_ok'] = true;
            $estado = $observability->obtenerEstado(5);
            $checks['total_pending_jobs'] = (int) ($estado['total_pending_jobs'] ?? 0);
            $checks['failed_jobs_count'] = (int) ($estado['failed_jobs_count'] ?? 0);
            $checks['queues'] = $estado['queues'] ?? [];

            if ($strict && $checks['total_pending_jobs'] > $maxPending) {
                $checks['status'] = 'degraded';
                $checks['error'] = "Pending jobs ({$checks['total_pending_jobs']}) exceeded threshold ({$maxPending}).";
                $this->renderHealthOutput($checks);

                return self::FAILURE;
            }

            $checks['status'] = $driver === 'sync' ? 'sync_mode' : 'healthy';
            $this->renderHealthOutput($checks);

            return self::SUCCESS;
        } catch (\Throwable $e) {
            $checks['status'] = 'unhealthy';
            $checks['error'] = $e->getMessage();
            $this->renderHealthOutput($checks);

            return self::FAILURE;
        }
    }

    /**
     * @param array<string, mixed> $checks
     */
    private function renderHealthOutput(array $checks): void
    {
        if ((bool) $this->option('json')) {
            $this->line((string) json_encode($checks, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));

            return;
        }

        if ($checks['status'] === 'unhealthy' || $checks['status'] === 'degraded') {
            $this->error(sprintf(
                'Queue health [%s] FAILED on connection=%s (driver=%s): %s',
                (string) $checks['status'],
                (string) $checks['connection'],
                (string) $checks['driver'],
                (string) ($checks['error'] ?? 'unknown error')
            ));

            return;
        }

        $this->info(sprintf(
            'Queue health [%s] OK on connection=%s (driver=%s, pending=%d, failed=%d)',
            (string) $checks['status'],
            (string) $checks['connection'],
            (string) $checks['driver'],
            (int) $checks['total_pending_jobs'],
            (int) $checks['failed_jobs_count']
        ));
    }
}
