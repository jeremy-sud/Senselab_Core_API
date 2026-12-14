<?php

declare(strict_types=1);

namespace App\Services;

use App\Exceptions\InventarioException;
use App\Models\EntradaInventario;
use App\Models\InventarioProducto;
use App\Models\Producto;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;

/**
 * Servicio para gestionar Entradas de Inventario (Endurecido en FASE 50 — DOM-09).
 *
 * - Bloquea cabecera con `lockForUpdate()` dentro de `DB::transaction()`.
 * - Exige estado Pendiente/Borrador para procesar (HTTP 409 en caso contrario).
 * - Bloquea actualizar/eliminar/cancelar en estado Procesada (HTTP 409).
 * - Ordena líneas por `producto_id ASC` antes de bloquear `InventarioProducto` (anti-deadlock).
 * - Valida cantidad > 0 y costo_unitario >= 0; calcula costo promedio ponderado a 4 decimales en bcmath.
 * - Restringe actualización de `productos.precio_compra` al mismo `empresa_id`.
 */
class EntradaInventarioService
{
    /** @var list<string> */
    private const ESTADOS_PROCESABLES = ['pendiente', 'borrador'];

    /**
     * Crear una nueva entrada de inventario.
     *
     * @param array<string, mixed> $data
     */
    public function crear(array $data): EntradaInventario
    {
        return DB::transaction(function () use ($data): EntradaInventario {
            $data['usuario_id'] = auth('sanctum')->id() ?? ($data['usuario_id'] ?? null);
            $data['estado'] = 'Pendiente';

            $detalles = is_array($data['detalles'] ?? null) ? array_values($data['detalles']) : [];
            unset($data['detalles']);

            $entrada = EntradaInventario::create($data);

            foreach ($detalles as $detalle) {
                if (isset($detalle['precio_unitario']) && !isset($detalle['costo_unitario'])) {
                    $detalle['costo_unitario'] = $detalle['precio_unitario'];
                }
                $cantidad = $this->normalizarDecimal($detalle['cantidad'] ?? 0, 4);
                $costo = $this->normalizarDecimal($detalle['costo_unitario'] ?? 0, 4);

                if (bccomp($cantidad, '0.0000', 4) <= 0) {
                    throw InventarioException::cantidadOCostoInvalido('La cantidad de cada línea de entrada debe ser mayor a cero.');
                }
                if (bccomp($costo, '0.0000', 4) < 0) {
                    throw InventarioException::cantidadOCostoInvalido('El costo unitario de entrada no puede ser negativo.');
                }

                $entrada->detalles()->create($detalle);
            }

            return $entrada->load(['proveedor', 'almacen', 'detalles.producto']);
        });
    }

    /**
     * Obtener entrada por ID con relaciones.
     */
    public function obtener(int $entradaId): ?EntradaInventario
    {
        return EntradaInventario::with(['proveedor', 'almacen', 'detalles.producto'])
            ->find($entradaId);
    }

    /**
     * Listar entradas con paginación.
     *
     * @return LengthAwarePaginator<int, EntradaInventario>
     */
    public function listar(int $perPage = 15): LengthAwarePaginator
    {
        return EntradaInventario::with(['proveedor', 'almacen'])
            ->orderByDesc('fecha_entrada')
            ->paginate($perPage);
    }

    /**
     * Entradas por proveedor.
     *
     * @return LengthAwarePaginator<int, EntradaInventario>
     */
    public function porProveedor(int $proveedorId, int $perPage = 15): LengthAwarePaginator
    {
        return EntradaInventario::where('proveedor_id', $proveedorId)
            ->with(['proveedor', 'almacen', 'detalles'])
            ->orderByDesc('fecha_entrada')
            ->paginate($perPage);
    }

    /**
     * Entradas por almacén/bodega.
     *
     * @return LengthAwarePaginator<int, EntradaInventario>
     */
    public function porAlmacen(int $almacenId, int $perPage = 15): LengthAwarePaginator
    {
        return EntradaInventario::where('almacen_id', $almacenId)
            ->with(['proveedor', 'almacen', 'detalles'])
            ->orderByDesc('fecha_entrada')
            ->paginate($perPage);
    }

    /**
     * Entradas entre fechas.
     *
     * @return LengthAwarePaginator<int, EntradaInventario>
     */
    public function entreFechas(\DateTime $inicio, \DateTime $fin, int $perPage = 15): LengthAwarePaginator
    {
        return EntradaInventario::whereBetween('fecha_entrada', [$inicio->format('Y-m-d'), $fin->format('Y-m-d')])
            ->with(['proveedor', 'almacen', 'detalles'])
            ->orderByDesc('fecha_entrada')
            ->paginate($perPage);
    }

    /**
     * Actualizar entrada (bloquea si ya está Procesada con HTTP 409).
     *
     * @param array<string, mixed> $data
     */
    public function actualizar(EntradaInventario $entrada, array $data): EntradaInventario
    {
        return DB::transaction(function () use ($entrada, $data): EntradaInventario {
            /** @var EntradaInventario $locked */
            $locked = EntradaInventario::withoutGlobalScopes()
                ->whereKey($entrada->getKey())
                ->where('eliminado', false)
                ->lockForUpdate()
                ->firstOrFail();

            if (strtolower((string) $locked->estado) === 'procesada') {
                throw InventarioException::documentoProcesadoInmutable('entrada de inventario', 'modificar');
            }

            unset($data['estado'], $data['empresa_id']);
            $locked->update($data);

            return $locked->fresh(['proveedor', 'almacen', 'detalles.producto']) ?? $locked;
        });
    }

    /**
     * Eliminar entrada (bloquea si ya está Procesada con HTTP 409).
     */
    public function eliminar(EntradaInventario $entrada): bool
    {
        return DB::transaction(function () use ($entrada): bool {
            /** @var EntradaInventario|null $locked */
            $locked = EntradaInventario::withoutGlobalScopes()
                ->whereKey($entrada->getKey())
                ->lockForUpdate()
                ->first();

            if ($locked === null || $locked->trashed()) {
                return false;
            }

            if (strtolower((string) $locked->estado) === 'procesada') {
                throw InventarioException::documentoProcesadoInmutable('entrada de inventario', 'eliminar');
            }

            return (bool) $locked->delete();
        });
    }

    /**
     * Procesar entrada y actualizar stock + costo promedio ponderado (4 decimales bcmath) en `inventario_productos`.
     */
    public function procesar(EntradaInventario $entrada): EntradaInventario
    {
        return DB::transaction(function () use ($entrada): EntradaInventario {
            /** @var EntradaInventario $locked */
            $locked = EntradaInventario::withoutGlobalScopes()
                ->whereKey($entrada->getKey())
                ->where('eliminado', false)
                ->lockForUpdate()
                ->firstOrFail();

            $estadoNorm = strtolower(trim((string) $locked->estado));
            if (!in_array($estadoNorm, self::ESTADOS_PROCESABLES, true)) {
                throw InventarioException::estadoInvalidoParaProcesar('entrada de inventario', (string) $locked->estado);
            }

            $detalles = $locked->detalles()
                ->where('eliminado', false)
                ->orderBy('producto_id')
                ->orderBy('id')
                ->get();

            if ($detalles->isEmpty()) {
                throw InventarioException::entradaSinProductos();
            }

            $empresaId = (int) $locked->empresa_id;
            $almacenId = (int) $locked->almacen_id;

            foreach ($detalles as $detalle) {
                $cantidadStr = $this->normalizarDecimal($detalle->cantidad, 4);
                $costoUnitarioStr = $this->normalizarDecimal($detalle->costo_unitario ?? 0, 4);

                if (bccomp($cantidadStr, '0.0000', 4) <= 0) {
                    throw InventarioException::cantidadOCostoInvalido("La cantidad del producto #{$detalle->producto_id} debe ser mayor a cero.");
                }
                if (bccomp($costoUnitarioStr, '0.0000', 4) < 0) {
                    throw InventarioException::cantidadOCostoInvalido("El costo unitario del producto #{$detalle->producto_id} no puede ser negativo.");
                }

                $inventario = InventarioProducto::query()
                    ->where('producto_id', $detalle->producto_id)
                    ->where('almacen_id', $almacenId)
                    ->lockForUpdate()
                    ->first();

                $stockAnterior = $inventario !== null ? $this->normalizarDecimal($inventario->stock_actual, 4) : '0.0000';
                $costoAnterior = $inventario !== null ? $this->normalizarDecimal($inventario->costo_promedio, 4) : '0.0000';
                $nuevoStock = bcadd($stockAnterior, $cantidadStr, 4);

                if (bccomp($nuevoStock, '0.0000', 4) > 0) {
                    $valorAnterior = bcmul($stockAnterior, $costoAnterior, 8);
                    $valorEntrante = bcmul($cantidadStr, $costoUnitarioStr, 8);
                    $nuevoCosto = bcdiv(bcadd($valorAnterior, $valorEntrante, 8), $nuevoStock, 4);
                } else {
                    $nuevoCosto = $costoUnitarioStr;
                }

                $stockFinal = bcadd($nuevoStock, '0', 2);

                if ($inventario !== null) {
                    $inventario->update([
                        'stock_actual' => $stockFinal,
                        'costo_promedio' => $nuevoCosto,
                        'activo' => true,
                        'eliminado' => false,
                    ]);
                } else {
                    InventarioProducto::create([
                        'almacen_id' => $almacenId,
                        'producto_id' => $detalle->producto_id,
                        'stock_actual' => $stockFinal,
                        'costo_promedio' => $nuevoCosto,
                        'stock_minimo' => 0,
                        'stock_maximo' => 0,
                        'activo' => true,
                        'eliminado' => false,
                    ]);
                }

                if (bccomp($nuevoCosto, '0.0000', 4) > 0) {
                    Producto::withoutGlobalScopes()
                        ->where('id', $detalle->producto_id)
                        ->where('empresa_id', $empresaId)
                        ->update(['precio_compra' => $nuevoCosto]);
                }
            }

            $locked->update(['estado' => 'Procesada']);

            return $locked->fresh(['proveedor', 'almacen', 'detalles.producto']) ?? $locked;
        });
    }

    /**
     * Cancelar entrada (bloquea si ya está Procesada con HTTP 409).
     */
    public function cancelar(EntradaInventario $entrada): EntradaInventario
    {
        return DB::transaction(function () use ($entrada): EntradaInventario {
            /** @var EntradaInventario $locked */
            $locked = EntradaInventario::withoutGlobalScopes()
                ->whereKey($entrada->getKey())
                ->where('eliminado', false)
                ->lockForUpdate()
                ->firstOrFail();

            if (strtolower((string) $locked->estado) === 'procesada') {
                throw InventarioException::documentoProcesadoInmutable('entrada de inventario', 'cancelar');
            }

            $locked->update(['estado' => 'Cancelada']);

            return $locked->fresh() ?? $locked;
        });
    }

    /**
     * Listar entradas pendientes de procesar.
     *
     * @return LengthAwarePaginator<int, EntradaInventario>
     */
    public function pendientes(int $perPage = 15): LengthAwarePaginator
    {
        return EntradaInventario::with(['proveedor', 'almacen'])
            ->where('eliminado', false)
            ->whereIn('estado', ['Pendiente', 'pendiente', 'Borrador', 'borrador'])
            ->orderByDesc('fecha_entrada')
            ->paginate($perPage);
    }

    /**
     * Resumen agrupado de entradas por tipo.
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

    private function normalizarDecimal(mixed $valor, int $scale = 4): string
    {
        if (is_string($valor) && is_numeric(trim($valor))) {
            return bcadd(trim($valor), '0', $scale);
        }

        return number_format((float) $valor, $scale, '.', '');
    }
}
