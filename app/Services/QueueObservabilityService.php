<?php

declare(strict_types=1);

namespace App\Services;

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;

/**
 * Servicio de observabilidad y operación de colas asíncronas del ecosistema Senselab.
 *
 * Supervisa las 7 colas del núcleo central (`hacienda`, `webhooks`, `emails`,
 * `reports`, `imports`, `maintenance`, `default`) y gestiona jobs fallidos.
 */
class QueueObservabilityService
{
    /**
     * Colas oficiales del ecosistema en orden de prioridad.
     *
     * @var list<string>
     */
    public const array ECOSYSTEM_QUEUES = [
        'hacienda',
        'webhooks',
        'emails',
        'reports',
        'imports',
        'maintenance',
        'default',
    ];

    /**
     * Obtiene el estado integral de las colas y los jobs fallidos recientes.
     *
     * @return array<string, mixed>
     */
    public function obtenerEstado(int $failedLimit = 20): array
    {
        $connection = (string) config('queue.default', 'sync');
        $queues = [];
        $totalPendientes = 0;

        foreach (self::ECOSYSTEM_QUEUES as $queueName) {
            $size = 0;
            try {
                $size = (int) Queue::connection($connection)->size($queueName);
            } catch (\Throwable) {
                $size = 0;
            }
            $queues[$queueName] = $size;
            $totalPendientes += $size;
        }

        $failedCount = 0;
        $recentFailed = [];

        if (Schema::hasTable('failed_jobs')) {
            $failedCount = (int) DB::table('failed_jobs')->count();
            $rows = DB::table('failed_jobs')
                ->orderByDesc('failed_at')
                ->limit(min(max($failedLimit, 1), 100))
                ->get();

            foreach ($rows as $row) {
                $payload = json_decode((string) ($row->payload ?? '{}'), true);
                $displayName = is_array($payload) && isset($payload['displayName']) && is_string($payload['displayName'])
                    ? $payload['displayName']
                    : 'UnknownJob';

                $exceptionLines = preg_split('/\r\n|\r|\n/', trim((string) ($row->exception ?? '')));
                $exceptionSummary = is_array($exceptionLines) && isset($exceptionLines[0])
                    ? substr((string) $exceptionLines[0], 0, 240)
                    : '';

                $recentFailed[] = [
                    'id' => $row->id,
                    'uuid' => (string) ($row->uuid ?? ''),
                    'connection' => (string) ($row->connection ?? ''),
                    'queue' => (string) ($row->queue ?? 'default'),
                    'job' => $displayName,
                    'failed_at' => (string) ($row->failed_at ?? ''),
                    'exception_summary' => $exceptionSummary,
                ];
            }
        }

        $status = 'healthy';
        if ($failedCount > 0 || $totalPendientes > 500) {
            $status = 'degraded';
        } elseif ($connection === 'sync') {
            $status = 'sync_mode';
        }

        return [
            'status' => $status,
            'connection' => $connection,
            'total_pending_jobs' => $totalPendientes,
            'failed_jobs_count' => $failedCount,
            'queues' => $queues,
            'recent_failed_jobs' => $recentFailed,
            'checked_at' => now()->toISOString(),
        ];
    }

    /**
     * Reintenta un job fallido específico por UUID o todos los jobs fallidos.
     *
     * @return array{retried: string, exit_code: int, message: string}
     */
    public function reintentar(?string $uuid = null, bool $all = false): array
    {
        if ($all) {
            $exitCode = Artisan::call('queue:retry', ['id' => ['all']]);

            return [
                'retried' => 'all',
                'exit_code' => $exitCode,
                'message' => 'Se encolaron nuevamente todos los jobs fallidos.',
            ];
        }

        $target = trim((string) $uuid);
        $exitCode = Artisan::call('queue:retry', ['id' => [$target]]);

        return [
            'retried' => $target,
            'exit_code' => $exitCode,
            'message' => "Se solicitó el reintento del job {$target}.",
        ];
    }

    /**
     * Elimina un registro específico de `failed_jobs` por UUID.
     */
    public function eliminarFallido(string $uuid): bool
    {
        if (! Schema::hasTable('failed_jobs')) {
            return false;
        }

        $exists = DB::table('failed_jobs')->where('uuid', $uuid)->exists();
        if (! $exists) {
            return false;
        }

        Artisan::call('queue:forget', ['id' => $uuid]);

        return ! DB::table('failed_jobs')->where('uuid', $uuid)->exists();
    }
}
