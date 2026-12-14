<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Almacen;
use App\Models\InventarioProducto;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;

/**
 * Servicio para InventarioProducto por almacén (Regla 2).
 */
class InventarioProductoService
{
    /**
     * @param array<string, mixed> $filtros
     * @return LengthAwarePaginator<int, InventarioProducto>
     */
    public function listar(int $empresaId, array $filtros = [], int $perPage = 15): LengthAwarePaginator
    {
        $query = InventarioProducto::with(['almacen', 'producto'])
            ->where('eliminado', 0)
            ->whereHas('almacen', static function ($q) use ($empresaId): void {
                $q->where('empresa_id', $empresaId);
            });

        if (!empty($filtros['almacen_id'])) {
            $query->where('almacen_id', $filtros['almacen_id']);
        }
        if (!empty($filtros['producto_id'])) {
            $query->where('producto_id', $filtros['producto_id']);
        }

        return $query->orderBy('stock_actual', 'asc')->paginate($perPage);
    }

    /**
     * @param array<string, mixed> $data
     */
    public function crear(array $data): InventarioProducto
    {
        return InventarioProducto::create($data);
    }

    /**
     * @param array<string, mixed> $data
     */
    public function actualizar(InventarioProducto $inventarioProducto, array $data): InventarioProducto
    {
        $inventarioProducto->update($data);

        return $inventarioProducto;
    }

    public function eliminar(InventarioProducto $inventarioProducto): void
    {
        $inventarioProducto->update(['eliminado' => 1, 'activo' => 0]);
    }

    /**
     * @return Collection<int, InventarioProducto>
     */
    public function porAlmacen(int $empresaId, int $almacenId): Collection
    {
        Almacen::where('empresa_id', $empresaId)->findOrFail($almacenId);

        return InventarioProducto::where('almacen_id', $almacenId)
            ->where('eliminado', 0)
            ->get();
    }

    /**
     * @return Collection<int, InventarioProducto>
     */
    public function bajoStockMinimo(int $empresaId): Collection
    {
        return InventarioProducto::bajoStockMinimo()
            ->where('eliminado', 0)
            ->whereHas('almacen', static function ($q) use ($empresaId): void {
                $q->where('empresa_id', $empresaId);
            })
            ->get();
    }

    /**
     * @return Collection<int, InventarioProducto>
     */
    public function sobreStockMaximo(int $empresaId): Collection
    {
        return InventarioProducto::sobreStockMaximo()
            ->where('eliminado', 0)
            ->whereHas('almacen', static function ($q) use ($empresaId): void {
                $q->where('empresa_id', $empresaId);
            })
            ->get();
    }

    /**
     * @return Collection<int, InventarioProducto>
     */
    public function resumenPorAlmacen(int $empresaId): Collection
    {
        return InventarioProducto::where('eliminado', 0)
            ->whereHas('almacen', static function ($q) use ($empresaId): void {
                $q->where('empresa_id', $empresaId);
            })
            ->selectRaw('almacen_id, count(*) as total_productos, sum(stock_actual) as stock_total, avg(costo_promedio) as costo_promedio')
            ->groupBy('almacen_id')
            ->get();
    }
}
