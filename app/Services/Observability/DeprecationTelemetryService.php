<?php

declare(strict_types=1);

namespace App\Services\Observability;

use App\Http\Middleware\SunsetMonitorMiddleware;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Redis;

/**
 * Servicio de telemetría Pre-Sunset para los 14 alias deprecados (ADR-002 / FASE 62.3 — TD-08).
 *
 * - Cardinalidad estrictamente acotada (≤ 14 patrones fijos de `SunsetMonitorMiddleware::DEPRECATED_ALIASES`).
 * - Usa Redis DB 1 (`cache`) mediante `HINCRBY`/`SADD`/`HSET` con TTL de 30 días, y fallback transparente
 *   a `Cache` en entornos no-Redis (ej. testing `array` driver).
 * - Alimenta tanto `MetricsController` (Prometheus) como `GET /api/observabilidad/deprecations`.
 */
class DeprecationTelemetryService
{
    private const int TTL_SECONDS = 2592000; // 30 días

    private const int MAX_TRACKED_TENANTS_PER_ALIAS = 500;

    private const string KEY_PREFIX = 'senselab:deprecations:alias:';

    private const string TENANTS_PREFIX = 'senselab:deprecations:tenants:';

    public function recordHit(string $pattern, string $successor, ?int $tenantId = null): void
    {
        if (! isset(SunsetMonitorMiddleware::DEPRECATED_ALIASES[$pattern])) {
            return;
        }

        try {
            $nowIso = Carbon::now()->toIso8601String();
            if ((string) config('cache.default') === 'redis') {
                $this->recordInRedis($pattern, $successor, $tenantId, $nowIso);
            } else {
                $this->recordInCache($pattern, $successor, $tenantId, $nowIso);
            }
        } catch (\Throwable $e) {
            Log::debug('Error registrando telemetría de alias deprecado', [
                'pattern' => $pattern,
                'error' => $e->getMessage(),
            ]);
        }
    }

    /**
     * Días enteros restantes hasta el Sunset oficial (`2027-03-14T23:59:59Z`, mínimo 0).
     */
    public function daysUntilSunset(?Carbon $now = null): int
    {
        $reference = $now ?? Carbon::now('UTC');
        $sunset = Carbon::parse(SunsetMonitorMiddleware::SUNSET_ISO_DATE, 'UTC');

        if ($reference->greaterThanOrEqualTo($sunset)) {
            return 0;
        }

        return (int) ceil($reference->diffInSeconds($sunset) / 86400);
    }

    /**
     * Retorna el diagnóstico consolidado de los 14 alias deprecados pre-Sunset.
     *
     * @return array{
     *     sunset_date: string,
     *     days_until_sunset: int,
     *     total_tracked_aliases: int,
     *     active_aliases_count: int,
     *     total_hits: int,
     *     ready_for_sunset: bool,
     *     aliases: list<array{
     *         pattern: string,
     *         successor: string,
     *         hits: int,
     *         active_tenants_count: int,
     *         active_tenant_ids: list<int>,
     *         last_hit_at: string|null
     *     }>
     * }
     */
    public function getSummary(): array
    {
        $aliases = [];
        $totalHits = 0;
        $activeAliases = 0;
        $isRedis = (string) config('cache.default') === 'redis';

        foreach (SunsetMonitorMiddleware::DEPRECATED_ALIASES as $pattern => $successor) {
            $stats = $isRedis
                ? $this->readFromRedis($pattern)
                : $this->readFromCache($pattern);

            $hits = $stats['hits'];
            $tenantIds = $stats['tenant_ids'];

            $totalHits += $hits;
            if ($hits > 0) {
                $activeAliases++;
            }

            $aliases[] = [
                'pattern' => $pattern,
                'successor' => $successor,
                'hits' => $hits,
                'active_tenants_count' => count($tenantIds),
                'active_tenant_ids' => $tenantIds,
                'last_hit_at' => $stats['last_hit_at'],
            ];
        }

        usort($aliases, static function (array $a, array $b): int {
            $cmp = $b['hits'] <=> $a['hits'];

            return $cmp !== 0 ? $cmp : strcmp($a['pattern'], $b['pattern']);
        });

        return [
            'sunset_date' => SunsetMonitorMiddleware::SUNSET_ISO_DATE,
            'days_until_sunset' => $this->daysUntilSunset(),
            'total_tracked_aliases' => count(SunsetMonitorMiddleware::DEPRECATED_ALIASES),
            'active_aliases_count' => $activeAliases,
            'total_hits' => $totalHits,
            'ready_for_sunset' => $totalHits === 0,
            'aliases' => $aliases,
        ];
    }

    /**
     * Reinicia los contadores de telemetría (útil para suites de pruebas o reset operativo).
     */
    public function reset(): void
    {
        $isRedis = (string) config('cache.default') === 'redis';

        foreach (array_keys(SunsetMonitorMiddleware::DEPRECATED_ALIASES) as $pattern) {
            $hash = sha1($pattern);
            if ($isRedis) {
                /** @var \Illuminate\Redis\Connections\Connection $conn */
                $conn = Redis::connection('cache');
                $conn->command('del', [self::KEY_PREFIX . $hash, self::TENANTS_PREFIX . $hash]);
            } else {
                Cache::forget(self::KEY_PREFIX . $hash);
            }
        }
    }

    private function recordInRedis(string $pattern, string $successor, ?int $tenantId, string $nowIso): void
    {
        /** @var \Illuminate\Redis\Connections\Connection $conn */
        $conn = Redis::connection('cache');
        $hash = sha1($pattern);
        $aliasKey = self::KEY_PREFIX . $hash;

        $conn->command('hset', [$aliasKey, 'pattern', $pattern]);
        $conn->command('hset', [$aliasKey, 'successor', $successor]);
        $conn->command('hincrby', [$aliasKey, 'hits', 1]);
        $conn->command('hset', [$aliasKey, 'last_hit_at', $nowIso]);
        $conn->command('expire', [$aliasKey, self::TTL_SECONDS]);

        if ($tenantId !== null && $tenantId > 0) {
            $tenantsKey = self::TENANTS_PREFIX . $hash;
            $currentCount = (int) $conn->command('scard', [$tenantsKey]);
            if ($currentCount < self::MAX_TRACKED_TENANTS_PER_ALIAS) {
                $conn->command('sadd', [$tenantsKey, (string) $tenantId]);
            }
            $conn->command('expire', [$tenantsKey, self::TTL_SECONDS]);
        }
    }

    private function recordInCache(string $pattern, string $successor, ?int $tenantId, string $nowIso): void
    {
        $cacheKey = self::KEY_PREFIX . sha1($pattern);
        $current = Cache::get($cacheKey);

        if (! is_array($current)) {
            $current = [
                'pattern' => $pattern,
                'successor' => $successor,
                'hits' => 0,
                'tenant_ids' => [],
                'last_hit_at' => null,
            ];
        }

        $current['hits'] = (int) ($current['hits'] ?? 0) + 1;
        $current['last_hit_at'] = $nowIso;

        /** @var list<int> $tenantIds */
        $tenantIds = is_array($current['tenant_ids'] ?? null)
            ? array_values(array_map('intval', $current['tenant_ids']))
            : [];

        if (
            $tenantId !== null
            && $tenantId > 0
            && ! in_array($tenantId, $tenantIds, true)
            && count($tenantIds) < self::MAX_TRACKED_TENANTS_PER_ALIAS
        ) {
            $tenantIds[] = $tenantId;
            sort($tenantIds);
        }

        $current['tenant_ids'] = $tenantIds;
        Cache::put($cacheKey, $current, self::TTL_SECONDS);
    }

    /**
     * @return array{hits: int, tenant_ids: list<int>, last_hit_at: string|null}
     */
    private function readFromRedis(string $pattern): array
    {
        try {
            /** @var \Illuminate\Redis\Connections\Connection $conn */
            $conn = Redis::connection('cache');
            $hash = sha1($pattern);

            $data = $conn->command('hgetall', [self::KEY_PREFIX . $hash]);
            $rawTenants = $conn->command('smembers', [self::TENANTS_PREFIX . $hash]);

            $tenantIds = is_array($rawTenants)
                ? array_values(array_filter(array_map('intval', $rawTenants), static fn (int $id): bool => $id > 0))
                : [];
            sort($tenantIds);

            return [
                'hits' => is_array($data) ? (int) ($data['hits'] ?? 0) : 0,
                'tenant_ids' => $tenantIds,
                'last_hit_at' => is_array($data) && is_string($data['last_hit_at'] ?? null) ? $data['last_hit_at'] : null,
            ];
        } catch (\Throwable) {
            return ['hits' => 0, 'tenant_ids' => [], 'last_hit_at' => null];
        }
    }

    /**
     * @return array{hits: int, tenant_ids: list<int>, last_hit_at: string|null}
     */
    private function readFromCache(string $pattern): array
    {
        $data = Cache::get(self::KEY_PREFIX . sha1($pattern));
        if (! is_array($data)) {
            return ['hits' => 0, 'tenant_ids' => [], 'last_hit_at' => null];
        }

        $rawTenants = is_array($data['tenant_ids'] ?? null) ? $data['tenant_ids'] : [];
        $tenantIds = array_values(array_filter(array_map('intval', $rawTenants), static fn (int $id): bool => $id > 0));
        sort($tenantIds);

        return [
            'hits' => (int) ($data['hits'] ?? 0),
            'tenant_ids' => $tenantIds,
            'last_hit_at' => is_string($data['last_hit_at'] ?? null) ? $data['last_hit_at'] : null,
        ];
    }
}
