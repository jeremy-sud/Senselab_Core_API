<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Support\Cache\TenantCacheVersion;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Spatie\Multitenancy\Jobs\NotTenantAware;

/**
 * Job para limpiar caché y datos obsoletos de forma asíncrona (FASE 51 — PERF-02/PERF-04).
 *
 * - Implementa NotTenantAware para ejecución segura desde scheduler/CLI.
 * - Reemplaza Cache::flush() por invalidación lógica versionada vía TenantCacheVersion.
 * - Respeta retención legal CNPT (mínimo 5 años = 1,826 días) para auditoría fiscal en chunks.
 */
class CleanCacheJob implements ShouldQueue, NotTenantAware
{
    use Queueable;

    public int $tries = 2;

    public int $maxExceptions = 2;

    public int $timeout = 300;

    /** @var array<int, int> */
    public array $backoff = [30, 60];

    private const int CNPT_MIN_RETENTION_DAYS = 1826;

    private const int CLEANUP_CHUNK_SIZE = 1000;

    /**
     * @param array<int, string> $tags
     */
    public function __construct(
        public string $cleanType = 'all',
        public array $tags = [],
        public ?int $empresaId = null,
    ) {
        $this->onQueue('maintenance');
    }

    public function handle(): void
    {
        try {
            Log::info('CleanCacheJob: Iniciando limpieza de caché', [
                'clean_type' => $this->cleanType,
                'tags' => $this->tags,
                'empresa_id' => $this->empresaId,
            ]);

            $result = match ($this->cleanType) {
                'all' => $this->cleanAll(),
                'tags' => $this->cleanByTags(),
                'expired' => $this->cleanExpired(),
                'sessions' => $this->cleanSessions(),
                'logs' => $this->cleanOldLogs(),
                default => throw new \InvalidArgumentException("Tipo de limpieza no soportado: {$this->cleanType}"),
            };

            Log::info('CleanCacheJob: Limpieza completada', [
                'result' => $result,
            ]);
        } catch (\Throwable $e) {
            Log::error('CleanCacheJob: Error en limpieza de caché', [
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);
            throw $e;
        }
    }

    /**
     * Invalida lógicamente los namespaces de caché mediante incremento de versión
     * sin ejecutar Cache::flush() (preserva sesiones, locks y rate limits).
     *
     * @return array{action: string, success: bool, message: string, namespaces_bumped: array<int, string>}
     */
    protected function cleanAll(): array
    {
        $namespaces = ['queries', 'catalogos', 'productos', 'reportes', 'dashboard', 'permissions'];

        foreach ($namespaces as $namespace) {
            if ($this->empresaId !== null && $this->empresaId > 0) {
                TenantCacheVersion::bump($this->empresaId, $namespace);
            } else {
                TenantCacheVersion::bumpGlobal($namespace);
            }
        }

        return [
            'action' => 'version_bump_all',
            'success' => true,
            'message' => 'Namespaces de caché invalidados por versión sin destruir sesiones ni locks',
            'namespaces_bumped' => $namespaces,
        ];
    }

    /**
     * @return array{action: string, success: bool, message?: string, tags_cleaned?: array<int, string>}
     */
    protected function cleanByTags(): array
    {
        if ($this->tags === []) {
            return ['action' => 'clean_tags', 'success' => false, 'message' => 'No tags provided'];
        }

        $supportsTags = Cache::getStore() instanceof \Illuminate\Cache\TaggableStore;

        foreach ($this->tags as $tag) {
            if ($this->empresaId !== null && $this->empresaId > 0) {
                TenantCacheVersion::bump($this->empresaId, $tag);
                if ($supportsTags) {
                    Cache::tags(["tenant_{$this->empresaId}:{$tag}"])->flush();
                }
            } else {
                TenantCacheVersion::bumpGlobal($tag);
                if ($supportsTags) {
                    Cache::tags([$tag])->flush();
                }
            }
        }

        return [
            'action' => 'clean_tags',
            'success' => true,
            'tags_cleaned' => $this->tags,
            'message' => 'Caché de tags invalidado: ' . implode(', ', $this->tags),
        ];
    }

    /**
     * @return array{action: string, success: bool, keys_cleaned?: int, message?: string}
     */
    protected function cleanExpired(): array
    {
        if (config('cache.default') === 'redis') {
            $cleaned = 0;

            try {
                /** @var \Illuminate\Redis\Connections\Connection $connection */
                $connection = \Illuminate\Support\Facades\Redis::connection('cache');
                /** @var \Redis|object $redis */
                $redis = $connection->client();

                if ($redis instanceof \Redis) {
                    $cursor = null;
                    do {
                        /** @var array<int, string>|false $keys */
                        $keys = $redis->scan($cursor, 'laravel_cache:*', 100);

                        if (is_array($keys)) {
                            foreach ($keys as $key) {
                                /** @var int $ttl */
                                $ttl = $redis->ttl($key);
                                if ($ttl === -2) {
                                    $redis->del($key);
                                    $cleaned++;
                                }
                            }
                        }
                    } while ($cursor > 0);
                }
            } catch (\Throwable $e) {
                Log::debug('CleanCacheJob: Redis scan no disponible', ['error' => $e->getMessage()]);
            }

            return [
                'action' => 'clean_expired',
                'success' => true,
                'keys_cleaned' => $cleaned,
            ];
        }

        return [
            'action' => 'clean_expired',
            'success' => true,
            'message' => 'Laravel auto-limpia entradas expiradas',
        ];
    }

    /**
     * @return array{action: string, success: bool, sessions_deleted: int}
     */
    protected function cleanSessions(): array
    {
        $deleted = 0;
        $cutoff = now()->subHours(24)->timestamp;

        do {
            $ids = DB::table('sessions')
                ->where('last_activity', '<', $cutoff)
                ->limit(self::CLEANUP_CHUNK_SIZE)
                ->pluck('id')
                ->all();

            if ($ids === []) {
                break;
            }

            $deleted += DB::table('sessions')->whereIn('id', $ids)->delete();
        } while (count($ids) === self::CLEANUP_CHUNK_SIZE);

        return [
            'action' => 'clean_sessions',
            'success' => true,
            'sessions_deleted' => $deleted,
        ];
    }

    /**
     * Purga en chunks respetando el período estatutario CNPT de 5 años (1,826 días)
     * para auditoría fiscal (`auditoria_actividades`) y 1 año para logs técnicos de acceso.
     *
     * @return array{action: string, success: bool, audit_deleted: int, access_deleted: int, total_deleted: int}
     */
    protected function cleanOldLogs(): array
    {
        $auditCutoff = now()->subDays(self::CNPT_MIN_RETENTION_DAYS);
        $accessCutoff = now()->subDays(365);

        $deletedAudit = $this->deleteInChunks('auditoria_actividades', 'fecha_hora', $auditCutoff);
        $deletedAccess = $this->deleteInChunks('log_acceso_sistema', 'fecha_hora', $accessCutoff);

        return [
            'action' => 'clean_logs',
            'success' => true,
            'audit_deleted' => $deletedAudit,
            'access_deleted' => $deletedAccess,
            'total_deleted' => $deletedAudit + $deletedAccess,
        ];
    }

    private function deleteInChunks(string $table, string $dateColumn, \Carbon\CarbonInterface $cutoff): int
    {
        if (! \Illuminate\Support\Facades\Schema::hasTable($table)) {
            return 0;
        }

        $deleted = 0;

        do {
            $ids = DB::table($table)
                ->where($dateColumn, '<', $cutoff)
                ->orderBy('id')
                ->limit(self::CLEANUP_CHUNK_SIZE)
                ->pluck('id')
                ->all();

            if ($ids === []) {
                break;
            }

            $deleted += DB::table($table)->whereIn('id', $ids)->delete();
        } while (count($ids) === self::CLEANUP_CHUNK_SIZE);

        return $deleted;
    }

    public function failed(\Throwable $exception): void
    {
        Log::error('CleanCacheJob: Job failed', [
            'clean_type' => $this->cleanType,
            'empresa_id' => $this->empresaId,
            'error' => $exception->getMessage(),
        ]);
    }
}
