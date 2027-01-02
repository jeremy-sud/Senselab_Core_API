<?php

declare(strict_types=1);

namespace App\Services;

use App\Events\InventarioBajoEvent;
use App\Models\OutboxEvent;
use App\Services\Outbox\OutboxService;
use App\Exceptions\InventarioException;
use App\Models\InventarioProducto;
use App\Models\Producto;
use App\Models\SalidaInventario;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;

/**
 * Servicio para gestionar Salidas de Inventario (Endurecido en FASE 50 — DOM-09).
 *
 * - Bloquea cabecera con `lockForUpdate()` dentro de `DB::transaction()`.
 * - Exige estado Pendiente/Borrador para procesar (HTTP 409 en caso contrario).
 * - Bloquea actualizar/eliminar/cancelar en estado Procesada (HTTP 409).
 * - Ordena líneas por `producto_id ASC` antes de bloquear `InventarioProducto` (anti-deadlock).
 * - Valida cantidad > 0 y stock suficiente bajo lock en bcmath.
 * - Despacha `InventarioBajoEvent` dentro de `DB::afterCommit()`.
 */
class SalidaInventarioService
{
    /** @var list<string> */
    private const ESTADOS_PROCESABLES = ['pendiente', 'borrador'];

    /**
     * Crear una nueva salida de inventario.
     *
     * @param array<string, mixed> $data
     */
    public function crear(array $data): SalidaInventario
    {
        return DB::transaction(function () use ($data): SalidaInventario {
            $data['estado'] = 'Pendiente';
            $data['monto_total'] = $data['monto_total'] ?? 0;

            $detalles = is_array($data['detalles'] ?? null) ? array_values($data['detalles']) : [];
            unset($data['detalles']);

            $salida = SalidaInventario::create($data);

            foreach ($detalles as $detalle) {
                $cantidad = $this->normalizarDecimal($detalle['cantidad'] ?? 0, 4);
                if (bccomp($cantidad, '0.0000', 4) <= 0) {
                    throw InventarioException::cantidadOCostoInvalido('La cantidad de cada línea de salida debe ser mayor a cero.');
                }
                $salida->detalles()->create($detalle);
            }

            return $salida->load(['almacen', 'cliente', 'detalles.producto']);
        });
    }

    /**
     * Obtener salida por ID con relaciones.
     */
    public function obtener(int $salidaId): ?SalidaInventario
    {
        return SalidaInventario::with(['almacen', 'cliente', 'proveedor', 'venta', 'detalles.producto'])
            ->find($salidaId);
    }

    /**
     * Listar salidas con paginación.
     *
     * @return LengthAwarePaginator<int, SalidaInventario>
     */
    public function listar(int $perPage = 15): LengthAwarePaginator
    {
        return SalidaInventario::with(['almacen', 'cliente', 'detalles.producto'])
            ->orderByDesc('fecha_salida')
            ->paginate($perPage);
    }

    /**
     * Salidas por cliente.
     *
     * @return LengthAwarePaginator<int, SalidaInventario>
     */
    public function porCliente(int $clienteId, int $perPage = 15): LengthAwarePaginator
    {
        return SalidaInventario::where('cliente_id', $clienteId)
            ->with(['almacen', 'cliente', 'detalles.producto'])
            ->orderByDesc('fecha_salida')
            ->paginate($perPage);
    }

    /**
     * Salidas por almacén.
     *
     * @return LengthAwarePaginator<int, SalidaInventario>
     */
    public function porAlmacen(int $almacenId, int $perPage = 15): LengthAwarePaginator
    {
        return SalidaInventario::where('almacen_id', $almacenId)
            ->with(['almacen', 'cliente', 'detalles.producto'])
            ->orderByDesc('fecha_salida')
            ->paginate($perPage);
    }

    /**
     * Salidas entre fechas.
     *
     * @return LengthAwarePaginator<int, SalidaInventario>
     */
    public function entreFechas(\DateTime $inicio, \DateTime $fin, int $perPage = 15): LengthAwarePaginator
    {
        return SalidaInventario::whereBetween('fecha_salida', [$inicio->format('Y-m-d'), $fin->format('Y-m-d')])
            ->with(['almacen', 'cliente', 'detalles.producto'])
            ->orderByDesc('fecha_salida')
            ->paginate($perPage);
    }

    /**
     * Actualizar salida (bloquea si ya está Procesada con HTTP 409).
     *
     * @param array<string, mixed> $data
     */
    public function actualizar(SalidaInventario $salida, array $data): SalidaInventario
    {
        return DB::transaction(function () use ($salida, $data): SalidaInventario {
            /** @var SalidaInventario $locked */
            $locked = SalidaInventario::withoutGlobalScopes()
                ->whereKey($salida->getKey())
                ->where('eliminado', false)
                ->lockForUpdate()
                ->firstOrFail();

            if (strtolower((string) $locked->estado) === 'procesada') {
                throw InventarioException::documentoProcesadoInmutable('salida de inventario', 'modificar');
            }

            unset($data['estado'], $data['empresa_id']);
            $locked->update($data);

            return $locked->fresh(['almacen', 'cliente', 'detalles.producto']) ?? $locked;
        });
    }

    /**
     * Eliminar salida (bloquea si ya está Procesada con HTTP 409).
     */
    public function eliminar(SalidaInventario $salida): bool
    {
        return DB::transaction(function () use ($salida): bool {
            /** @var SalidaInventario|null $locked */
            $locked = SalidaInventario::withoutGlobalScopes()
                ->whereKey($salida->getKey())
                ->lockForUpdate()
                ->first();

            if ($locked === null || $locked->trashed()) {
                return false;
            }

            if (strtolower((string) $locked->estado) === 'procesada') {
                throw InventarioException::documentoProcesadoInmutable('salida de inventario', 'eliminar');
            }

            return (bool) $locked->delete();
        });
    }

    /**
     * Procesar salida y reducir stock atómicamente bajo locks ordenados por producto_id.
     */
    public function procesar(SalidaInventario $salida): SalidaInventario
    {
        return DB::transaction(function () use ($salida): SalidaInventario {
            /** @var SalidaInventario $locked */
            $locked = SalidaInventario::withoutGlobalScopes()
                ->whereKey($salida->getKey())
                ->where('eliminado', false)
                ->lockForUpdate()
                ->firstOrFail();

            $estadoNorm = strtolower(trim((string) $locked->estado));
            if (!in_array($estadoNorm, self::ESTADOS_PROCESABLES, true)) {
                throw InventarioException::estadoInvalidoParaProcesar('salida de inventario', (string) $locked->estado);
            }

            $detalles = $locked->detalles()
                ->where('eliminado', false)
                ->orderBy('producto_id')
                ->orderBy('id')
                ->get();

            if ($detalles->isEmpty()) {
                throw InventarioException::salidaSinProductos();
            }

            // Agregar cantidades por producto_id (orden ascendente anti-deadlock)
            /** @var array<int, numeric-string> $cantidadesPorProducto */
            $cantidadesPorProducto = [];
            foreach ($detalles as $detalle) {
                $pid = (int) $detalle->producto_id;
                $qty = $this->normalizarDecimal($detalle->cantidad, 4);
                if (bccomp($qty, '0.0000', 4) <= 0) {
                    throw InventarioException::cantidadOCostoInvalido("La cantidad de salida del producto #{$pid} debe ser mayor a cero.");
                }
                $cantidadesPorProducto[$pid] = bcadd($cantidadesPorProducto[$pid] ?? '0.0000', $qty, 4);
            }
            ksort($cantidadesPorProducto);

            $empresaId = (int) $locked->empresa_id;
            $almacenId = (int) $locked->almacen_id;
            $productosBajoStock = [];

            foreach ($cantidadesPorProducto as $productoId => $cantidadSalidaStr) {
                $inventario = InventarioProducto::query()
                    ->where('producto_id', $productoId)
                    ->where('almacen_id', $almacenId)
                    ->where('eliminado', false)
                    ->lockForUpdate()
                    ->first();

                $stockActualStr = $inventario !== null ? $this->normalizarDecimal($inventario->stock_actual, 4) : '0.0000';

                if ($inventario === null || bccomp($stockActualStr, $cantidadSalidaStr, 4) < 0) {
                    throw InventarioException::stockInsuficiente($productoId);
                }

                $nuevoStockStr = bcsub($stockActualStr, $cantidadSalidaStr, 4);
                $nuevoStockFinal = bcadd($nuevoStockStr, '0', 2);
                $inventario->update(['stock_actual' => $nuevoStockFinal]);

                $producto = Producto::withoutGlobalScopes()
                    ->where('empresa_id', $empresaId)
                    ->find($productoId);

                if ($producto !== null) {
                    $stockMinStr = $this->normalizarDecimal($producto->stock_minimo ?? 0, 2);
                    if (bccomp($stockMinStr, '0.00', 2) > 0 && bccomp($nuevoStockFinal, $stockMinStr, 2) <= 0) {
                        $productosBajoStock[] = [
                            'producto_id' => $producto->id,
                            'nombre' => $producto->nombre,
                            'codigo' => $producto->codigo,
                            'stock_actual' => (float) $nuevoStockFinal,
                            'stock_minimo' => (float) $stockMinStr,
                            'almacen_id' => $almacenId,
                        ];
                    }
                }
            }

            $locked->update(['estado' => 'Procesada']);
            $resultado = $locked->fresh(['almacen', 'cliente', 'detalles.producto']) ?? $locked;

            if ($productosBajoStock !== []) {
                $outbox = app(OutboxService::class);
                foreach ($productosBajoStock as $productoBajo) {
                    $outbox->record(
                        $empresaId,
                        'inventario.bajo',
                        $productoBajo,
                        'producto',
                        $productoBajo['producto_id'],
                        OutboxEvent::CHANNEL_WEBHOOK
                    );
                }

                DB::afterCommit(static function () use ($empresaId, $productosBajoStock): void {
                    foreach ($productosBajoStock as $productoBajo) {
                        InventarioBajoEvent::dispatch($empresaId, $productoBajo, true);
                    }
                });
            }

            return $resultado;
        });
    }

    /**
     * Cancelar salida de inventario (bloquea si ya está Procesada con HTTP 409).
     */
    public function cancelar(SalidaInventario $salida): SalidaInventario
    {
        return DB::transaction(function () use ($salida): SalidaInventario {
            /** @var SalidaInventario $locked */
            $locked = SalidaInventario::withoutGlobalScopes()
                ->whereKey($salida->getKey())
                ->where('eliminado', false)
                ->lockForUpdate()
                ->firstOrFail();

            if (strtolower((string) $locked->estado) === 'procesada') {
                throw InventarioException::documentoProcesadoInmutable('salida de inventario', 'cancelar');
            }

            $locked->update(['estado' => 'Cancelada']);

            return $locked->fresh() ?? $locked;
        });
    }

    /**
     * Listar salidas pendientes de procesar.
     *
     * @return LengthAwarePaginator<int, SalidaInventario>
     */
    public function pendientes(int $perPage = 15): LengthAwarePaginator
    {
        return SalidaInventario::with(['cliente', 'almacen'])
            ->where('eliminado', false)
            ->whereIn('estado', ['Pendiente', 'pendiente', 'Borrador', 'borrador'])
            ->orderByDesc('fecha_salida')
            ->paginate($perPage);
    }

    /**
     * Resumen agrupado de salidas por tipo.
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

    /**
     * @return numeric-string
     */
    private function normalizarDecimal(mixed $valor, int $scale = 4): string
    {
        return \App\Support\Money\BcMath::decimal($valor, $scale);
    }
}
