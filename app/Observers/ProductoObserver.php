<?php

declare(strict_types=1);

namespace App\Observers;

use App\Models\Producto;
use App\Support\Cache\TenantCacheVersion;
use Illuminate\Cache\TaggableStore;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

/**
 * Observer para Producto (FASE 51 — PERF-04).
 *
 * Invalida únicamente la caché del tenant dueño del producto (`$producto->empresa_id`)
 * mediante `TenantCacheVersion::bump()`, erradicando `Cache::flush()` y el fallo en CLI/jobs.
 */
class ProductoObserver
{
    public function created(Producto $producto): void
    {
        $this->flushProductCache($producto);

        Log::info('Producto creado', [
            'producto_id' => $producto->id,
            'codigo' => $producto->codigo,
            'nombre' => $producto->nombre,
            'empresa_id' => $producto->empresa_id,
        ]);
    }

    public function updated(Producto $producto): void
    {
        $this->flushProductCache($producto);

        if ($producto->isDirty('precio_venta')) {
            Log::info('Producto: cambio de precio', [
                'producto_id' => $producto->id,
                'precio_anterior' => $producto->getOriginal('precio_venta'),
                'precio_nuevo' => $producto->precio_venta,
            ]);
        }
    }

    public function deleted(Producto $producto): void
    {
        $this->flushProductCache($producto);

        Log::warning('Producto eliminado', [
            'producto_id' => $producto->id,
            'codigo' => $producto->codigo,
            'empresa_id' => $producto->empresa_id,
        ]);
    }

    public function restored(Producto $producto): void
    {
        $this->flushProductCache($producto);
    }

    public function forceDeleted(Producto $producto): void
    {
        $this->flushProductCache($producto);
    }

    private function flushProductCache(Producto $producto): void
    {
        $tenantId = is_numeric($producto->empresa_id) ? (int) $producto->empresa_id : 0;
        if ($tenantId <= 0) {
            return;
        }

        TenantCacheVersion::bump($tenantId, 'productos');
        TenantCacheVersion::bump($tenantId, 'producto');
        TenantCacheVersion::bump($tenantId, 'catalogos');

        if (Cache::getStore() instanceof TaggableStore) {
            Cache::tags(["tenant_{$tenantId}:productos", "tenant_{$tenantId}:catalogos"])->flush();
        }
    }
}
