<?php

namespace App\Services;

use App\Events\InventarioBajoEvent;
use App\Exceptions\InventarioException;
use App\Models\Producto;
use App\Models\SalidaInventario;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;

/**
 * Servicio para gestionar Salidas de Inventario
 *
 * Encapsula la lógica de negocio para salidas de inventario
 * Fecha de creación: 12 de febrero de 2026
 * Refactorizado: 13 de febrero de 2026
 */
class SalidaInventarioService
{
    /**
     * Crear una nueva salida de inventario
     *
     * @param array<string, mixed> $data
     */
    public function crear(array $data): SalidaInventario
    {
        return DB::transaction(function () use ($data) {
            $data['estado'] = $data['estado'] ?? 'Pendiente';
            $data['monto_total'] = $data['monto_total'] ?? 0;

            $salida = SalidaInventario::create($data);

            if (!empty($data['detalles'])) {
                foreach ($data['detalles'] as $detalle) {
                    $salida->detalles()->create($detalle);
                }
            }

            return $salida->load(['almacen', 'cliente', 'detalles.producto']);
        });
    }

    /**
     * Obtener salida por ID con relaciones
     */
    public function obtener(int $salidaId): ?SalidaInventario
    {
        return SalidaInventario::with(['almacen', 'cliente', 'proveedor', 'venta', 'detalles.producto'])
            ->find($salidaId);
    }

    /**
     * Listar salidas con paginación
     */
    public function listar(int $perPage = 15): LengthAwarePaginator
    {
        return SalidaInventario::with(['almacen', 'cliente', 'detalles.producto'])
            ->orderByDesc('fecha_salida')
            ->paginate($perPage);
    }

    /**
     * Salidas por cliente
     */
    public function porCliente(int $clienteId, int $perPage = 15): LengthAwarePaginator
    {
        return SalidaInventario::where('cliente_id', $clienteId)
            ->with(['almacen', 'cliente', 'detalles.producto'])
            ->orderByDesc('fecha_salida')
            ->paginate($perPage);
    }

    /**
     * Salidas por almacén
     */
    public function porAlmacen(int $almacenId, int $perPage = 15): LengthAwarePaginator
    {
        return SalidaInventario::where('almacen_id', $almacenId)
            ->with(['almacen', 'cliente', 'detalles.producto'])
            ->orderByDesc('fecha_salida')
            ->paginate($perPage);
    }

    /**
     * Salidas entre fechas
     */
    public function entreFechas(\DateTime $inicio, \DateTime $fin, int $perPage = 15): LengthAwarePaginator
    {
        return SalidaInventario::whereBetween('fecha_salida', [$inicio->format('Y-m-d'), $fin->format('Y-m-d')])
            ->with(['almacen', 'cliente', 'detalles.producto'])
            ->orderByDesc('fecha_salida')
            ->paginate($perPage);
    }

    /**
     * Actualizar salida
     *
     * @param array<string, mixed> $data
     */
    public function actualizar(SalidaInventario $salida, array $data): SalidaInventario
    {
        $salida->update($data);
        return $salida->fresh(['almacen', 'cliente', 'detalles.producto']) ?? $salida;
    }

    /**
     * Eliminar salida
     */
    public function eliminar(SalidaInventario $salida): bool
    {
        return (bool) $salida->delete();
    }

    /**
     * Procesar salida y reducir stock
     */
    public function procesar(SalidaInventario $salida): SalidaInventario
    {
        if ($salida->estado === 'Procesada') {
            throw InventarioException::salidaYaProcesada();
        }

        $salida->load('detalles.producto');

        if ($salida->detalles->isEmpty()) {
            throw InventarioException::salidaSinProductos();
        }

        return DB::transaction(function () use ($salida) {
            $productosBajoStock = [];

            foreach ($salida->detalles as $detalle) {
                $inventario = \App\Models\InventarioProducto::query()
                    ->where('producto_id', $detalle->producto_id)
                    ->where('almacen_id', $salida->almacen_id)
                    ->where('eliminado', false)
                    ->lockForUpdate()
                    ->first();

                $stockActualStr = $inventario ? number_format((float) $inventario->stock_actual, 4, '.', '') : '0.0000';
                $cantidadSalidaStr = number_format((float) $detalle->cantidad, 4, '.', '');

                if (! $inventario || bccomp($stockActualStr, $cantidadSalidaStr, 4) < 0) {
                    throw InventarioException::stockInsuficiente($detalle->producto_id);
                }

                $nuevoStock = round((float) bcsub($stockActualStr, $cantidadSalidaStr, 4), 2);
                $inventario->update(['stock_actual' => $nuevoStock]);

                $producto = Producto::find($detalle->producto_id);
                if ($producto && (float) $producto->stock_minimo > 0 && $nuevoStock <= (float) $producto->stock_minimo) {
                    $productosBajoStock[] = [
                        'producto_id' => $producto->id,
                        'nombre' => $producto->nombre,
                        'codigo' => $producto->codigo,
                        'stock_actual' => $nuevoStock,
                        'stock_minimo' => (float) $producto->stock_minimo,
                        'almacen_id' => $salida->almacen_id,
                    ];
                }
            }

            $salida->update(['estado' => 'Procesada']);
            $resultado = $salida->fresh(['almacen', 'cliente', 'detalles.producto']) ?? $salida;

            foreach ($productosBajoStock as $productoBajo) {
                InventarioBajoEvent::dispatch($salida->empresa_id, $productoBajo);
            }

            return $resultado;
        });
    }

    /**
     * Cancelar salida de inventario (solo si no está procesada)
     */
    public function cancelar(SalidaInventario $salida): SalidaInventario
    {
        if ($salida->estado === 'Procesada') {
            throw InventarioException::salidaYaProcesada();
        }

        $salida->update(['estado' => 'Cancelada']);
        return $salida->fresh() ?? $salida;
    }

    /**
     * Listar salidas pendientes de procesar
     *
     * @return LengthAwarePaginator<int, SalidaInventario>
     */
    public function pendientes(int $perPage = 15): LengthAwarePaginator
    {
        return SalidaInventario::with(['cliente', 'almacen'])
            ->where('eliminado', false)
            ->whereIn('estado', ['Pendiente', 'pendiente', 'Borrador'])
            ->orderByDesc('fecha_salida')
            ->paginate($perPage);
    }

    /**
     * Resumen agrupado de salidas por tipo
     *
     * @return array<int, array{tipo_salida: string, total_registros: int, monto_total: float}>
     */
    public function resumenPorTipo(): array
    {
        return SalidaInventario::query()
            ->selectRaw('tipo_salida, COUNT(*) as total_registros, COALESCE(SUM(monto_total), 0) as monto_total')
            ->where('eliminado', false)
            ->groupBy('tipo_salida')
            ->get()
            ->map(static fn (SalidaInventario $row): array => [
                'tipo_salida' => (string) ($row->tipo_salida ?? 'Sin clasificar'),
                'total_registros' => (int) ($row->getAttribute('total_registros') ?? 0),
                'monto_total' => (float) ($row->getAttribute('monto_total') ?? 0),
            ])
            ->values()
            ->all();
    }
}
