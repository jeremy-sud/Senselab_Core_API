<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Producto;
use Illuminate\Pagination\LengthAwarePaginator;

/**
 * Servicio para gestionar Productos
 *
 * Encapsula la lógica de negocio para productos
 */
class ProductoService
{
    /**
     * Listar productos con filtros y paginación
     *
     * @param array<string, mixed> $filtros
     * @param int $perPage
     * @return LengthAwarePaginator<int, Producto>
     */
    public function listar(array $filtros = [], int $perPage = 15): LengthAwarePaginator
    {
        $query = Producto::with(['empresa', 'categoria', 'unidadMedida', 'marca', 'tipoImpuesto'])
            ->where('productos.eliminado', false);

        if (!empty($filtros['search'])) {
            $search = $filtros['search'];
            $query->where(function ($q) use ($search) {
                $q->where('nombre', 'like', "%{$search}%")
                    ->orWhere('codigo', 'like', "%{$search}%")
                    ->orWhere('codigo_barras', 'like', "%{$search}%")
                    ->orWhere('descripcion', 'like', "%{$search}%");
            });
        }

        if (!empty($filtros['empresa_id'])) {
            $query->porEmpresa($filtros['empresa_id']);
        }

        if (!empty($filtros['categoria_id'])) {
            $query->porCategoria($filtros['categoria_id']);
        }

        if (!empty($filtros['tipo'])) {
            $query->porTipo($filtros['tipo']);
        }

        if (isset($filtros['activo'])) {
            if ($filtros['activo']) {
                $query->activos();
            }
        }

        return $query->orderBy('id', 'asc')->paginate($perPage);
    }

    /**
     * Crear un nuevo producto
     *
     * @param array<string, mixed> $data
     * @return Producto
     */
    public function crear(array $data): Producto
    {
        $producto = Producto::create($data);
        $producto->load(['empresa', 'categoria', 'unidadMedida', 'marca', 'tipoImpuesto']);
        return $producto;
    }

    /**
     * Obtener producto por ID con relaciones completas
     *
     * @param int $id
     * @return Producto
     */
    public function obtener(int $id): Producto
    {
        return Producto::with([
            'empresa', 'categoria', 'unidadMedida', 'marca',
            'proveedor', 'tipoImpuesto', 'cabys'
        ])->findOrFail($id);
    }

    /**
     * Actualizar un producto existente
     *
     * @param Producto $producto
     * @param array<string, mixed> $data
     * @return Producto
     */
    public function actualizar(Producto $producto, array $data): Producto
    {
        $producto->update($data);
        $producto->load(['empresa', 'categoria', 'unidadMedida', 'marca', 'tipoImpuesto']);
        return $producto;
    }

    /**
     * Eliminar un producto (soft delete)
     *
     * @param Producto $producto
     * @return bool
     */
    public function eliminar(Producto $producto): bool
    {
        $producto->update([
            'activo' => false,
            'eliminado' => true,
        ]);
        return true;
    }

    /**
     * Actualizar stock de producto
     *
     * @param Producto $producto
     * @param float $cantidad
     * @return Producto
     */
    public function actualizarStock(Producto $producto, float $cantidad): Producto
    {
        $producto->setAttribute('stock_actual', $cantidad);
        $producto->save();
        return $producto->fresh() ?? $producto;
    }

    /**
     * Obtener stock consolidado y desglose por almacén de un producto
     *
     * @return array<string, mixed>
     */
    public function obtenerStockPorAlmacen(Producto $producto): array
    {
        $existencias = \App\Models\InventarioProducto::with('almacen')
            ->where('producto_id', $producto->id)
            ->get();

        $stockTotal = 0.0;
        $almacenes = [];
        foreach ($existencias as $inv) {
            $stock = (float) $inv->stock_actual;
            $stockTotal += $stock;
            $almacenes[] = [
                'almacen_id' => $inv->almacen_id,
                'almacen_nombre' => $inv->almacen?->nombre,
                'stock_actual' => $stock,
                'costo_promedio' => (float) $inv->costo_promedio,
            ];
        }

        return [
            'producto_id' => $producto->id,
            'codigo' => $producto->codigo,
            'nombre' => $producto->nombre,
            'stock_total' => round($stockTotal, 4),
            'stock_minimo' => (float) ($producto->stock_minimo ?? 0),
            'stock_maximo' => (float) ($producto->stock_maximo ?? 0),
            'bajo_stock' => $stockTotal <= (float) ($producto->stock_minimo ?? 0),
            'almacenes' => $almacenes,
        ];
    }

    /**
     * Buscar producto por código interno o código de barras dentro del tenant actual
     */
    public function buscarPorCodigo(string $codigo): ?Producto
    {
        $clean = trim($codigo);

        return Producto::where('eliminado', false)
            ->where(function ($query) use ($clean) {
                $query->where('codigo', $clean)
                    ->orWhere('codigo_barras', $clean);
            })
            ->first();
    }
}
