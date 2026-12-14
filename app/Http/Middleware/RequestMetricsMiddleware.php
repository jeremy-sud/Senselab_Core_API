<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Redis;

/**
 * Middleware de métricas HTTP por patrón de ruta (FASE 54 — PERF-11).
 *
 * - Usa `$request->route()?->uri() ?? 'unmatched'` en lugar del path crudo con IDs,
 *   erradicando la explosión de cardinalidad.
 * - Usa Redis Hashes atómicos (`HINCRBY` / `HINCRBYFLOAT` + `SADD`) en conexión `cache` (DB 1)
 *   cuando Redis está activo, y un índice acotado en Cache en drivers no-Redis (testing/array).
 */
class RequestMetricsMiddleware
{
    private const int TTL_SECONDS = 86400;
    private const int MAX_TRACKED_ROUTES = 250;
    private const string REDIS_INDEX_KEY = 'senselab:metrics:routes';
    private const string CACHE_INDEX_KEY = 'senselab:metrics:route_index';

    /**
     * @param Request $request
     * @param Closure $next
     * @return mixed
     */
    public function handle(Request $request, Closure $next)
    {
        $startTime = microtime(true);
        $startMemory = memory_get_usage(true);

        $response = $next($request);

        $endTime = microtime(true);
        $endMemory = memory_get_usage(true);

        $durationMs = max(0.0, ($endTime - $startTime) * 1000);
        $memoryMb = max(0.0, ($endMemory - $startMemory) / 1024 / 1024);

        $method = strtoupper($request->getMethod());
        // PERF-11: Patrón de ruta normalizado (sin IDs dinámicos ni explosión de cardinalidad)
        $routePattern = $request->route()?->uri() ?? 'unmatched';
        $statusCode = method_exists($response, 'getStatusCode')
            ? (int) $response->getStatusCode()
            : (method_exists($response, 'status') ? (int) $response->status() : 200);

        $this->recordMetric($method, $routePattern, $statusCode, $durationMs, $memoryMb);

        $response->headers->set('X-Response-Time', round($durationMs, 2) . 'ms');
        $response->headers->set('X-Memory-Usage', round($memoryMb, 2) . 'MB');

        return $response;
    }

    private function recordMetric(
        string $method,
        string $routePattern,
        int $statusCode,
        float $durationMs,
        float $memoryMb
    ): void {
        try {
            $routeKey = "{$method}:{$routePattern}";

            if ((string) config('cache.default') === 'redis') {
                $this->recordInRedis($routeKey, $statusCode, $durationMs, $memoryMb);
            } else {
                $this->recordInCache($routeKey, $statusCode, $durationMs, $memoryMb);
            }

            if ($durationMs > 1000) {
                Log::warning('Slow request detected', [
                    'method' => $method,
                    'route' => $routePattern,
                    'duration_ms' => round($durationMs, 2),
                    'memory_mb' => round($memoryMb, 2),
                    'status_code' => $statusCode,
                ]);
            }

            if ($statusCode >= 500) {
                Log::error('Server error in request', [
                    'method' => $method,
                    'route' => $routePattern,
                    'duration_ms' => round($durationMs, 2),
                    'status_code' => $statusCode,
                ]);
            }
        } catch (\Throwable $e) {
            Log::debug('Error recording request metric: ' . $e->getMessage());
        }
    }

    private function recordInRedis(string $routeKey, int $statusCode, float $durationMs, float $memoryMb): void
    {
        /** @var \Illuminate\Redis\Connections\Connection $conn */
        $conn = Redis::connection('cache');
        $hashKey = 'senselab:metrics:route:' . sha1($routeKey);

        $conn->command('sadd', [self::REDIS_INDEX_KEY, $routeKey]);
        $conn->command('expire', [self::REDIS_INDEX_KEY, self::TTL_SECONDS]);
        $conn->command('hset', [$hashKey, 'route', $routeKey]);
        $conn->command('hincrby', [$hashKey, 'count', 1]);
        $conn->command('hincrbyfloat', [$hashKey, 'total_duration_ms', $durationMs]);
        $conn->command('hincrbyfloat', [$hashKey, 'total_memory_mb', $memoryMb]);
        $conn->command('hincrby', [$hashKey, "status_{$statusCode}", 1]);
        if ($statusCode >= 500) {
            $conn->command('hincrby', [$hashKey, 'errors_5xx', 1]);
        }
        $conn->command('hset', [$hashKey, 'last_recorded', now()->iso8601Micro()]);
        $conn->command('expire', [$hashKey, self::TTL_SECONDS]);
    }

    private function recordInCache(string $routeKey, int $statusCode, float $durationMs, float $memoryMb): void
    {
        $index = Cache::get(self::CACHE_INDEX_KEY, []);
        if (!is_array($index)) {
            $index = [];
        }

        if (!in_array($routeKey, $index, true)) {
            if (count($index) >= self::MAX_TRACKED_ROUTES) {
                return;
            }
            $index[] = $routeKey;
            Cache::put(self::CACHE_INDEX_KEY, $index, self::TTL_SECONDS);
        }

        $cacheKey = 'senselab:metrics:route:' . sha1($routeKey);
        $stats = Cache::get($cacheKey, [
            'route' => $routeKey,
            'count' => 0,
            'total_duration_ms' => 0.0,
            'total_memory_mb' => 0.0,
            'errors_5xx' => 0,
            'status_codes' => [],
            'last_recorded' => null,
        ]);

        if (!is_array($stats)) {
            $stats = [
                'route' => $routeKey,
                'count' => 0,
                'total_duration_ms' => 0.0,
                'total_memory_mb' => 0.0,
                'errors_5xx' => 0,
                'status_codes' => [],
                'last_recorded' => null,
            ];
        }

        $stats['count'] = (int) ($stats['count'] ?? 0) + 1;
        $stats['total_duration_ms'] = (float) ($stats['total_duration_ms'] ?? 0.0) + $durationMs;
        $stats['total_memory_mb'] = (float) ($stats['total_memory_mb'] ?? 0.0) + $memoryMb;
        if ($statusCode >= 500) {
            $stats['errors_5xx'] = (int) ($stats['errors_5xx'] ?? 0) + 1;
        }
        $statusCodes = is_array($stats['status_codes'] ?? null) ? $stats['status_codes'] : [];
        $statusCodes[$statusCode] = (int) ($statusCodes[$statusCode] ?? 0) + 1;
        $stats['status_codes'] = $statusCodes;
        $stats['last_recorded'] = now()->iso8601Micro();

        Cache::put($cacheKey, $stats, self::TTL_SECONDS);
    }

    /**
     * Lector real de métricas HTTP (compatible con Redis atómico y caché en memoria).
     *
     * @return array<string, mixed>
     */
    public static function getMetricsSnapshot(): array
    {
        $metrics = [
            'endpoints' => [],
            'summary' => [
                'total_requests' => 0,
                'average_duration_ms' => 0.0,
                'average_memory_mb' => 0.0,
                'error_rate_percent' => 0.0,
            ],
        ];

        try {
            $rawRoutes = (string) config('cache.default') === 'redis'
                ? self::readFromRedis()
                : self::readFromCache();

            $totalDuration = 0.0;
            $totalMemory = 0.0;
            $totalErrors = 0;

            foreach ($rawRoutes as $routeKey => $stats) {
                $count = (int) ($stats['count'] ?? 0);
                if ($count <= 0) {
                    continue;
                }

                $durationSum = (float) ($stats['total_duration_ms'] ?? 0.0);
                $memorySum = (float) ($stats['total_memory_mb'] ?? 0.0);
                $errors = (int) ($stats['errors_5xx'] ?? 0);

                $metrics['endpoints'][$routeKey] = [
                    'requests' => $count,
                    'avg_duration_ms' => round($durationSum / $count, 2),
                    'avg_memory_mb' => round($memorySum / $count, 2),
                    'errors_5xx' => $errors,
                    'status_codes' => is_array($stats['status_codes'] ?? null) ? $stats['status_codes'] : [],
                    'last_recorded' => $stats['last_recorded'] ?? null,
                ];

                $metrics['summary']['total_requests'] += $count;
                $totalDuration += $durationSum;
                $totalMemory += $memorySum;
                $totalErrors += $errors;
            }

            if ($metrics['summary']['total_requests'] > 0) {
                $total = $metrics['summary']['total_requests'];
                $metrics['summary']['average_duration_ms'] = round($totalDuration / $total, 2);
                $metrics['summary']['average_memory_mb'] = round($totalMemory / $total, 2);
                $metrics['summary']['error_rate_percent'] = round(($totalErrors / $total) * 100, 2);
            }

            return $metrics;
        } catch (\Throwable $e) {
            return [
                'endpoints' => [],
                'summary' => [
                    'total_requests' => 0,
                    'average_duration_ms' => 0.0,
                    'average_memory_mb' => 0.0,
                    'error_rate_percent' => 0.0,
                ],
                'error' => $e->getMessage(),
            ];
        }
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    private static function readFromRedis(): array
    {
        /** @var \Illuminate\Redis\Connections\Connection $conn */
        $conn = Redis::connection('cache');
        $routeKeys = $conn->command('smembers', [self::REDIS_INDEX_KEY]);

        if (!is_array($routeKeys) || $routeKeys === []) {
            return [];
        }

        $result = [];
        foreach (array_slice($routeKeys, 0, self::MAX_TRACKED_ROUTES) as $routeKey) {
            if (!is_string($routeKey) || $routeKey === '') {
                continue;
            }
            $hashKey = 'senselab:metrics:route:' . sha1($routeKey);
            $hash = $conn->command('hgetall', [$hashKey]);
            if (!is_array($hash) || $hash === []) {
                continue;
            }

            $statusCodes = [];
            foreach ($hash as $field => $val) {
                if (is_string($field) && str_starts_with($field, 'status_')) {
                    $code = (int) substr($field, 7);
                    $statusCodes[$code] = (int) $val;
                }
            }

            $result[$routeKey] = [
                'count' => (int) ($hash['count'] ?? 0),
                'total_duration_ms' => (float) ($hash['total_duration_ms'] ?? 0.0),
                'total_memory_mb' => (float) ($hash['total_memory_mb'] ?? 0.0),
                'errors_5xx' => (int) ($hash['errors_5xx'] ?? 0),
                'status_codes' => $statusCodes,
                'last_recorded' => $hash['last_recorded'] ?? null,
            ];
        }

        return $result;
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    private static function readFromCache(): array
    {
        $index = Cache::get(self::CACHE_INDEX_KEY, []);
        if (!is_array($index) || $index === []) {
            return [];
        }

        $result = [];
        foreach ($index as $routeKey) {
            if (!is_string($routeKey) || $routeKey === '') {
                continue;
            }
            $stats = Cache::get('senselab:metrics:route:' . sha1($routeKey));
            if (is_array($stats)) {
                $result[$routeKey] = $stats;
            }
        }

        return $result;
    }
}
