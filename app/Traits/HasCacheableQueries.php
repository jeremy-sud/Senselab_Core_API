<?php

declare(strict_types=1);

namespace App\Traits;

use App\Support\Cache\TenantCacheVersion;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Cache;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

/**
 * Trait HasCacheableQueries (Endurecido en FASE 51 — PERF-04).
 *
 * Garantías de aislamiento y rendimiento:
 * - Resuelve tenant desde Sanctum, guard por defecto o `currentTenant` (API keys/subdominio).
 * - Si no existe tenant válido (`null`), OMITE la caché por completo (cero envenenamiento `tenant_0:*`).
 * - Versionado por tenant/namespace vía `TenantCacheVersion` (0 `Cache::flush()`, portable a todos los drivers).
 * - Incluye firma de rol/sucursal y parámetros normalizados con `ksort()` (frena cache-key bombing).
 * - Almacena envelopes de datos serializables en lugar de instancias crudas `JsonResponse`.
 */
trait HasCacheableQueries
{
    /**
     * Prefijo para las claves de caché basado en el nombre del controlador.
     */
    protected function getCachePrefix(): string
    {
        $className = class_basename($this);

        return strtolower(str_replace('Controller', '', $className));
    }

    /**
     * Obtiene el `empresa_id` del tenant actual o `null` si no existe contexto tenant válido.
     * Nunca retorna `0` como fallback compartido entre tenants.
     */
    protected function getTenantId(): ?int
    {
        /** @var \App\Models\Usuario|null $user */
        $user = auth('sanctum')->user() ?? auth()->user();
        if ($user !== null && is_numeric($user->empresa_id) && (int) $user->empresa_id > 0) {
            return (int) $user->empresa_id;
        }

        $containerKey = (string) config('multitenancy.current_tenant_container_key', 'currentTenant');
        if (app()->bound($containerKey)) {
            $tenant = app($containerKey);
            if ($tenant instanceof \Illuminate\Database\Eloquent\Model) {
                $key = $tenant->getKey();
                if (is_numeric($key) && (int) $key > 0) {
                    return (int) $key;
                }
            }
        }

        return null;
    }

    /**
     * Genera una clave de caché aislada por tenant, versión de namespace, rol/sucursal y parámetros ordenados.
     *
     * @param string $method Nombre del método (ej: 'index', 'show')
     * @param array<string, mixed> $params Parámetros para generar la clave
     */
    protected function getCacheKey(string $method, array $params = []): string
    {
        $prefix = $this->getCachePrefix();
        $tenantId = $this->getTenantId();

        if ($tenantId === null) {
            return "nocache:{$prefix}:{$method}:" . uniqid('', true);
        }

        $normalized = $this->normalizeCacheParams($params, $tenantId);
        $version = $this->resolveCacheVersionToken($tenantId);
        $scopeSignature = $this->resolveScopeSignature();
        $hash = hash('sha256', (string) json_encode($normalized));

        return "tenant_{$tenantId}:{$prefix}:{$version}:{$scopeSignature}:{$method}:" . substr($hash, 0, 32);
    }

    /**
     * Normaliza y filtra parámetros de caché (whitelist opcional + ksort recursivo).
     *
     * @param array<string, mixed> $params
     * @return array<string, mixed>
     */
    protected function normalizeCacheParams(array $params, int $tenantId): array
    {
        $vars = get_object_vars($this);
        $allowedParams = isset($vars['cacheableParams']) && is_array($vars['cacheableParams'])
            ? array_values(array_filter($vars['cacheableParams'], static fn (mixed $item): bool => is_string($item)))
            : null;

        // Excluir siempre parámetros volátiles/sensibles
        $blockedKeys = ['_', 'timestamp', 'ts', 'token', 'api_key', 'signature', 'password'];
        $filtered = [];

        foreach ($params as $key => $value) {
            if (! is_string($key) || in_array(strtolower($key), $blockedKeys, true)) {
                continue;
            }

            if ($allowedParams !== null && ! in_array($key, $allowedParams, true)) {
                continue;
            }

            if ($value === null || $value === '') {
                continue;
            }

            $filtered[$key] = is_array($value) ? $this->sortRecursive($value) : $value;
        }

        $filtered['empresa_id'] = $tenantId;
        ksort($filtered);

        return $filtered;
    }

    /**
     * @param array<mixed> $data
     * @return array<mixed>
     */
    private function sortRecursive(array $data): array
    {
        foreach ($data as $k => $v) {
            if (is_array($v)) {
                $data[$k] = $this->sortRecursive($v);
            }
        }
        ksort($data);

        return $data;
    }

    protected function resolveScopeSignature(): string
    {
        /** @var \App\Models\Usuario|null $user */
        $user = auth('sanctum')->user() ?? auth()->user();
        if ($user === null) {
            return 'apikey';
        }

        $sucursal = $user->sucursal_id ?? 'all';
        $roleScope = method_exists($user, 'hasRole') && $user->hasRole('Super Administrador') ? 'super' : 'std';

        return "r_{$roleScope}_s_{$sucursal}";
    }

    protected function resolveCacheVersionToken(int $tenantId): string
    {
        $globalQueries = TenantCacheVersion::globalVersion('queries');
        $versions = ["gq{$globalQueries}"];

        foreach ($this->getRawCacheTags() as $tag) {
            $tv = TenantCacheVersion::version($tenantId, $tag);
            $gv = TenantCacheVersion::globalVersion($tag);
            $versions[] = "{$tag}_{$tv}_{$gv}";
        }

        return substr(hash('sha256', implode('|', $versions)), 0, 12);
    }

    /**
     * Obtiene el TTL del caché (por defecto: 1 hora).
     */
    protected function getCacheTTL(): int
    {
        $vars = get_object_vars($this);

        return isset($vars['cacheTTL']) && is_int($vars['cacheTTL'])
            ? $vars['cacheTTL']
            : 3600;
    }

    /**
     * @return array<int, string>
     */
    protected function getRawCacheTags(): array
    {
        $vars = get_object_vars($this);

        return isset($vars['cacheTags']) && is_array($vars['cacheTags'])
            ? array_values(array_filter($vars['cacheTags'], static fn (mixed $tag): bool => is_string($tag)))
            : [$this->getCachePrefix(), 'catalogos'];
    }

    /**
     * Obtiene los tags del caché aislados por tenant.
     *
     * @return array<int, string>
     */
    protected function getCacheTags(): array
    {
        $tenantId = $this->getTenantId();
        if ($tenantId === null) {
            return [];
        }

        return array_map(
            static fn (string $tag): string => "tenant_{$tenantId}:{$tag}",
            $this->getRawCacheTags()
        );
    }

    protected function supportsCacheTags(): bool
    {
        return Cache::getStore() instanceof \Illuminate\Cache\TaggableStore;
    }

    /**
     * Ejecuta una consulta con caché seguro.
     * Si no hay tenant válido (`null`), omite la caché por completo para evitar fugas cross-tenant.
     *
     * @template T
     * @param string $cacheKey Clave de caché generada
     * @param callable(): T $callback Función que retorna los datos a cachear
     * @return T
     */
    protected function cacheQuery(string $cacheKey, callable $callback): mixed
    {
        $tenantId = $this->getTenantId();
        if ($tenantId === null || str_starts_with($cacheKey, 'nocache:')) {
            return $callback();
        }

        $cacheTTL = $this->getCacheTTL();
        $store = $this->supportsCacheTags()
            ? Cache::tags($this->getCacheTags())
            : Cache::store();

        if ($store->has($cacheKey)) {
            return $this->hydrateCachedValue($store->get($cacheKey));
        }

        $value = $callback();

        // Nunca almacenar instancias SymfonyResponse no-JSON (ej. BinaryFileResponse/StreamedResponse)
        if ($value instanceof SymfonyResponse && ! $value instanceof JsonResponse) {
            return $value;
        }

        $store->put($cacheKey, $this->dehydrateForCache($value), $cacheTTL);

        return $value;
    }

    private function dehydrateForCache(mixed $value): mixed
    {
        if ($value instanceof JsonResponse) {
            return [
                '__senselab_cached_json_response' => true,
                'status' => $value->getStatusCode(),
                'data' => $value->getData(true),
            ];
        }

        return $value;
    }

    private function hydrateCachedValue(mixed $cached): mixed
    {
        if (is_array($cached) && ($cached['__senselab_cached_json_response'] ?? false) === true) {
            return new JsonResponse(
                $cached['data'] ?? [],
                is_int($cached['status'] ?? null) ? $cached['status'] : 200
            );
        }

        return $cached;
    }

    /**
     * Invalida lógicamente toda la caché del controlador para el tenant actual
     * mediante `TenantCacheVersion::bump()` (compatible con Redis, Database, File y Array).
     */
    protected function flushCache(): void
    {
        $tenantId = $this->getTenantId();
        if ($tenantId === null) {
            return;
        }

        foreach ($this->getRawCacheTags() as $tag) {
            TenantCacheVersion::bump($tenantId, $tag);
        }

        if ($this->supportsCacheTags()) {
            Cache::tags($this->getCacheTags())->flush();
        }
    }

    protected function forgetCacheKey(string $key): void
    {
        if ($this->getTenantId() === null || str_starts_with($key, 'nocache:')) {
            return;
        }

        if ($this->supportsCacheTags()) {
            Cache::tags($this->getCacheTags())->forget($key);

            return;
        }

        Cache::forget($key);
    }

    protected function isCacheEnabled(): bool
    {
        return (bool) config('cache.enabled', true)
            && config('cache.default') !== 'array'
            && ! app()->environment('testing')
            && $this->getTenantId() !== null;
    }

    /**
     * @param string $cacheKey
     * @param callable $callback
     * @return mixed
     */
    protected function cacheQueryIfEnabled(string $cacheKey, callable $callback)
    {
        if ($this->isCacheEnabled()) {
            return $this->cacheQuery($cacheKey, $callback);
        }

        return $callback();
    }

    /**
     * @param string $method
     * @param array<string, mixed> $params
     */
    protected function generateCacheKey(string $method, array $params = []): string
    {
        return $this->getCacheKey($method, $params);
    }

    /**
     * @param string $cacheKey
     * @param callable $callback
     * @return mixed
     */
    protected function getCached(string $cacheKey, callable $callback)
    {
        return $this->cacheQuery($cacheKey, $callback);
    }

    protected function clearCache(): void
    {
        $this->flushCache();
    }
}
