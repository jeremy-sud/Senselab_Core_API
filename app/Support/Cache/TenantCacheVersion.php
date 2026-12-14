<?php

declare(strict_types=1);

namespace App\Support\Cache;

use Illuminate\Support\Facades\Cache;

/**
 * Versionado de caché por tenant y namespace (FASE 51 — PERF-04).
 *
 * Sustituye el uso destructivo de `Cache::flush()` por contadores de versión
 * incrementales compatibles con TODOS los drivers de caché (Redis, Database, File, Array)
 * sin borrar sesiones, bloqueos ni colas de otros tenants.
 */
final class TenantCacheVersion
{
    private const int VERSION_TTL_SECONDS = 2592000; // 30 días

    /**
     * Obtiene la versión actual de un namespace para un tenant específico.
     */
    public static function version(int $tenantId, string $namespace): int
    {
        if ($tenantId <= 0) {
            return 1;
        }

        $key = self::tenantKey($tenantId, $namespace);
        $current = Cache::get($key);

        if (is_int($current) && $current >= 1) {
            return $current;
        }

        if (is_numeric($current) && (int) $current >= 1) {
            return (int) $current;
        }

        return 1;
    }

    /**
     * Incrementa la versión de un namespace para un tenant, invalidando lógicamente
     * todas sus claves derivadas sin afectar a otros tenants ni a sesiones/colas.
     */
    public static function bump(int $tenantId, string $namespace): int
    {
        if ($tenantId <= 0) {
            return self::bumpGlobal($namespace);
        }

        $key = self::tenantKey($tenantId, $namespace);
        $next = self::version($tenantId, $namespace) + 1;
        Cache::put($key, $next, self::VERSION_TTL_SECONDS);

        return $next;
    }

    /**
     * Obtiene la época global para un namespace (catálogos/permisos compartidos o purga lógica).
     */
    public static function globalVersion(string $namespace): int
    {
        $key = self::globalKey($namespace);
        $current = Cache::get($key);

        if (is_int($current) && $current >= 1) {
            return $current;
        }

        if (is_numeric($current) && (int) $current >= 1) {
            return (int) $current;
        }

        return 1;
    }

    /**
     * Incrementa la época global de un namespace sin ejecutar Cache::flush().
     */
    public static function bumpGlobal(string $namespace): int
    {
        $key = self::globalKey($namespace);
        $next = self::globalVersion($namespace) + 1;
        Cache::put($key, $next, self::VERSION_TTL_SECONDS);

        return $next;
    }

    private static function tenantKey(int $tenantId, string $namespace): string
    {
        return sprintf('tenant:%d:ns:%s:v', $tenantId, self::sanitize($namespace));
    }

    private static function globalKey(string $namespace): string
    {
        return sprintf('global:ns:%s:v', self::sanitize($namespace));
    }

    private static function sanitize(string $namespace): string
    {
        $normalized = strtolower(trim($namespace));

        return preg_replace('/[^a-z0-9._-]/', '_', $normalized) ?: 'default';
    }
}
