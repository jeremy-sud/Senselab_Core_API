<?php

namespace App\Services;

use App\Exceptions\InventarioException;
use App\Models\EntradaInventario;
use App\Models\InventarioProducto;
use App\Models\Producto;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;

/**
 * Servicio para gestionar Entradas de Inventario
 *
 * Encapsula la lógica de negocio para entradas de inventario
 * Fecha de creación: 12 de febrero de 2026
 * Refactorizado: 13 de febrero de 2026
 */
class EntradaInventarioService
{
    /**
     * Crear una nueva entrada de inventario
     *
     * @param array<string, mixed> $data
     */
    public function crear(array $data): EntradaInventario
    {
        return DB::transaction(function () use ($data) {
            $data['usuario_id'] = auth('sanctum')->id();
            $data['estado'] = $data['estado'] ?? 'pendiente';

            $entrada = EntradaInventario::create($data);

            if (!empty($data['detalles'])) {
                foreach ($data['detalles'] as $detalle) {
                    if (isset($detalle['precio_unitario']) && !isset($detalle['costo_unitario'])) {
                        $detalle['costo_unitario'] = $detalle['precio_unitario'];
                    }
                    $entrada->detalles()->create($detalle);
                }
            }

            return $entrada->load(['proveedor', 'almacen', 'detalles.producto']);
        });
    }

    /**
     * Obtener entrada por ID con relaciones
     */
    public function obtener(int $entradaId): ?EntradaInventario
    {
        return EntradaInventario::with(['proveedor', 'almacen', 'detalles.producto'])
            ->find($entradaId);
    }

    /**
     * Listar entradas con paginación
     */
    public function listar(int $perPage = 15): LengthAwarePaginator
    {
        return EntradaInventario::with(['proveedor', 'almacen'])
            ->orderByDesc('fecha_entrada')
            ->paginate($perPage);
    }

    /**
     * Entradas por proveedor
     */
    public function porProveedor(int $proveedorId, int $perPage = 15): LengthAwarePaginator
    {
        return EntradaInventario::where('proveedor_id', $proveedorId)
            ->with(['proveedor', 'almacen', 'detalles'])
            ->orderByDesc('fecha_entrada')
            ->paginate($perPage);
    }

    /**
     * Entradas por almacén/bodega
     */
    public function porAlmacen(int $almacenId, int $perPage = 15): LengthAwarePaginator
    {
        return EntradaInventario::where('almacen_id', $almacenId)
            ->with(['proveedor', 'almacen', 'detalles'])
            ->orderByDesc('fecha_entrada')
            ->paginate($perPage);
    }

    /**
     * Entradas entre fechas
     */
    public function entreFechas(\DateTime $inicio, \DateTime $fin, int $perPage = 15): LengthAwarePaginator
    {
        return EntradaInventario::whereBetween('fecha_entrada', [$inicio->format('Y-m-d'), $fin->format('Y-m-d')])
            ->with(['proveedor', 'almacen', 'detalles'])
            ->orderByDesc('fecha_entrada')
            ->paginate($perPage);
    }

    /**
     * Actualizar entrada
     *
     * @param array<string, mixed> $data
     */
    public function actualizar(EntradaInventario $entrada, array $data): EntradaInventario
    {
        $entrada->update($data);
        return $entrada->fresh(['proveedor', 'almacen', 'detalles.producto']) ?? $entrada;
    }

    /**
     * Eliminar entrada
     */
    public function eliminar(EntradaInventario $entrada): bool
    {
        return (bool) $entrada->delete();
    }

    /**
     * Procesar entrada y actualizar stock + costo promedio ponderado en `inventario_productos`.
     */
    public function procesar(EntradaInventario $entrada): EntradaInventario
    {
        if ($entrada->estado === 'Procesada') {
            throw InventarioException::entradaYaProcesada();
        }

        $entrada->load('detalles.producto');

        if ($entrada->detalles->isEmpty()) {
            throw InventarioException::entradaSinProductos();
        }

        return DB::transaction(function () use ($entrada) {
            foreach ($entrada->detalles as $detalle) {
                $cantidadStr = number_format((float) $detalle->cantidad, 4, '.', '');
                $costoUnitarioStr = number_format((float) ($detalle->costo_unitario ?? 0), 4, '.', '');

                $inventario = InventarioProducto::query()
                    ->where('producto_id', $detalle->producto_id)
                    ->where('almacen_id', $entrada->almacen_id)
                    ->lockForUpdate()
                    ->first();

                $stockAnterior = $inventario ? number_format((float) $inventario->stock_actual, 4, '.', '') : '0.0000';
                $costoAnterior = $inventario ? number_format((float) $inventario->costo_promedio, 4, '.', '') : '0.0000';
                $nuevoStock = bcadd($stockAnterior, $cantidadStr, 4);

                if (bccomp($nuevoStock, '0', 4) > 0) {
                    $valorAnterior = bcmul($stockAnterior, $costoAnterior, 6);
                    $valorEntrante = bcmul($cantidadStr, $costoUnitarioStr, 6);
                    $nuevoCosto = bcdiv(bcadd($valorAnterior, $valorEntrante, 6), $nuevoStock, 4);
                } else {
                    $nuevoCosto = $costoUnitarioStr;
                }

                $stockFinal = round((float) $nuevoStock, 2);
                $costoFinal = round((float) $nuevoCosto, 2);

                if ($inventario) {
                    $inventario->update([
                        'stock_actual' => $stockFinal,
                        'costo_promedio' => $costoFinal,
                        'activo' => true,
                        'eliminado' => false,
                    ]);
                } else {
                    InventarioProducto::create([
                        'almacen_id' => $entrada->almacen_id,
                        'producto_id' => $detalle->producto_id,
                        'stock_actual' => $stockFinal,
                        'costo_promedio' => $costoFinal,
                        'stock_minimo' => 0,
                        'stock_maximo' => 0,
                        'activo' => true,
                        'eliminado' => false,
                    ]);
                }

                if ($costoFinal > 0) {
                    Producto::withoutGlobalScopes()
                        ->where('id', $detalle->producto_id)
                        ->update(['precio_compra' => $costoFinal]);
                }
            }

            $entrada->update(['estado' => 'Procesada']);
            return $entrada->fresh(['proveedor', 'almacen', 'detalles.producto']) ?? $entrada;
        });
    }

    /**
     * Cancelar entrada
     */
    public function cancelar(EntradaInventario $entrada): EntradaInventario
    {
        if ($entrada->estado === 'Procesada') {
            throw InventarioException::entradaYaProcesadaParaCancelar();
        }

        $entrada->update(['estado' => 'Cancelada']);
        return $entrada->fresh() ?? $entrada;
    }

    /**
     * Listar entradas pendientes de procesar
     *
     * @return LengthAwarePaginator<int, EntradaInventario>
     */
    public function pendientes(int $perPage = 15): LengthAwarePaginator
    {
        return EntradaInventario::with(['proveedor', 'almacen'])
            ->where('eliminado', false)
            ->whereIn('estado', ['Pendiente', 'pendiente', 'Borrador'])
            ->orderByDesc('fecha_entrada')
            ->paginate($perPage);
    }

    /**
     * Resumen agrupado de entradas por tipo
     *
     * @return array<int, array{tipo_entrada: string, total_registros: int, monto_total: float}>
     */
    public function resumenPorTipo(): array
    {
        return EntradaInventario::query()
            ->selectRaw('tipo_entrada, COUNT(*) as total_registros, COALESCE(SUM(monto_total), 0) as monto_total')
            ->where('eliminado', false)
            ->groupBy('tipo_entrada')
            ->get()
            ->map(static fn (EntradaInventario $row): array => [
                'tipo_entrada' => (string) ($row->tipo_entrada ?? 'Sin clasificar'),
                'total_registros' => (int) ($row->getAttribute('total_registros') ?? 0),
                'monto_total' => (float) ($row->getAttribute('monto_total') ?? 0),
            ])
            ->values()
            ->all();
    }
}
