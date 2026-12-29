<?php

declare(strict_types=1);

namespace App\Services\Compras;

use App\Models\DetalleEntradaInventario;
use App\Models\DetalleSalidaInventario;
use App\Models\EntradaInventario;
use App\Models\InventarioProducto;
use App\Models\Producto;
use App\Support\Money\BcMath;
use Carbon\Carbon;

/**
 * Motor determinista de reconstrucción de Kardex valorizado en bcmath puro (FASE 61.2).
 */
class KardexReplayService
{
    /**
     * Construye el Kardex valorizado cronológico de un producto iniciando en 0.0000
     * y ponderando costo promedio por stock entre almacenes.
     *
     * @return array<string, mixed>
     */
    public function obtenerKardexProducto(int $empresaId, int $productoId, ?int $almacenId = null): array
    {
        $producto = Producto::withoutGlobalScopes()
            ->where('empresa_id', $empresaId)
            ->findOrFail($productoId);

        $entradasQuery = DetalleEntradaInventario::query()
            ->with(['entradaInventario.almacen'])
            ->where('producto_id', $productoId)
            ->where('eliminado', false)
            ->whereHas('entradaInventario', static function ($q) use ($empresaId, $almacenId): void {
                $q->withoutGlobalScopes()
                    ->where('empresa_id', $empresaId)
                    ->where('eliminado', false)
                    ->whereIn('estado', ['Procesada', 'procesada', 'Completada']);
                if ($almacenId !== null) {
                    $q->where('almacen_id', $almacenId);
                }
            });

        $salidasQuery = DetalleSalidaInventario::query()
            ->with(['salidaInventario.almacen'])
            ->where('producto_id', $productoId)
            ->where('eliminado', false)
            ->whereHas('salidaInventario', static function ($q) use ($empresaId, $almacenId): void {
                $q->withoutGlobalScopes()
                    ->where('empresa_id', $empresaId)
                    ->where('eliminado', false)
                    ->whereIn('estado', ['Procesada', 'procesada', 'Completada']);
                if ($almacenId !== null) {
                    $q->where('almacen_id', $almacenId);
                }
            });

        $movimientos = [];

        foreach ($entradasQuery->get() as $det) {
            /** @var EntradaInventario|null $entrada */
            $entrada = $det->entradaInventario;
            $cantStr = BcMath::decimal($det->cantidad, 4);
            $costoStr = BcMath::decimal($det->costo_unitario ?? 0, 4);
            $totalStr = BcMath::decimal($det->total_linea ?? bcmul($cantStr, $costoStr, 4), 2);
            $rawFechaEnt = $entrada?->getRawOriginal('fecha_entrada');

            $movimientos[] = [
                'fecha' => $rawFechaEnt !== null ? Carbon::parse((string) $rawFechaEnt)->toISOString() : now()->toISOString(),
                'tipo' => 'ENTRADA',
                'subtipo' => $entrada->tipo_entrada ?? 'Compra',
                'referencia' => $entrada->documento_referencia ?? ('ENT-' . ($entrada->id ?? '')),
                'almacen_id' => $entrada?->almacen_id,
                'cantidad_entrada' => $cantStr,
                'cantidad_salida' => '0.0000',
                'costo_unitario' => $costoStr,
                'total_linea' => $totalStr,
            ];
        }

        foreach ($salidasQuery->get() as $det) {
            $salida = $det->salidaInventario;
            $cantStr = BcMath::decimal($det->cantidad ?? 0, 4);
            $precioStr = BcMath::decimal($det->precio_unitario ?? $det->costo_unitario ?? 0, 4);
            $totalStr = BcMath::round(bcmul($cantStr, $precioStr, 6), 2);
            $rawFechaSal = $salida?->getRawOriginal('fecha_salida');

            $movimientos[] = [
                'fecha' => $rawFechaSal !== null ? Carbon::parse((string) $rawFechaSal)->toISOString() : now()->toISOString(),
                'tipo' => 'SALIDA',
                'subtipo' => $salida->tipo_salida ?? 'Venta',
                'referencia' => $salida->documento_referencia ?? ('SAL-' . ($salida->id ?? '')),
                'almacen_id' => $salida->almacen_id ?? null,
                'cantidad_entrada' => '0.0000',
                'cantidad_salida' => $cantStr,
                'costo_unitario' => $precioStr,
                'total_linea' => $totalStr,
            ];
        }

        usort($movimientos, static fn (array $a, array $b): int => strcmp((string) $a['fecha'], (string) $b['fecha']));

        $saldoCantidad = '0.0000';
        $costoPromedioActual = '0.0000';
        $movimientosFormateados = [];

        foreach ($movimientos as $mov) {
            if ($mov['tipo'] === 'ENTRADA') {
                $nuevoStock = bcadd($saldoCantidad, $mov['cantidad_entrada'], 4);
                if (bccomp($nuevoStock, '0.0000', 4) > 0) {
                    $valorPrevio = bcmul($saldoCantidad, $costoPromedioActual, 8);
                    $valorEntrante = bcmul($mov['cantidad_entrada'], $mov['costo_unitario'], 8);
                    $costoPromedioActual = bcdiv(bcadd($valorPrevio, $valorEntrante, 8), $nuevoStock, 4);
                }
                $saldoCantidad = $nuevoStock;
            } else {
                $saldoCantidad = bcsub($saldoCantidad, $mov['cantidad_salida'], 4);
            }

            $saldoValorizado = BcMath::round(bcmul($saldoCantidad, $costoPromedioActual, 8), 2);

            $movimientosFormateados[] = [
                'fecha' => $mov['fecha'],
                'tipo' => $mov['tipo'],
                'subtipo' => $mov['subtipo'],
                'referencia' => $mov['referencia'],
                'almacen_id' => $mov['almacen_id'],
                'cantidad_entrada' => (float) BcMath::round($mov['cantidad_entrada'], 2),
                'cantidad_salida' => (float) BcMath::round($mov['cantidad_salida'], 2),
                'costo_unitario' => (float) BcMath::round($mov['costo_unitario'], 4),
                'total_linea' => (float) $mov['total_linea'],
                'saldo_cantidad' => (float) BcMath::round($saldoCantidad, 2),
                'costo_promedio_resultante' => (float) BcMath::round($costoPromedioActual, 4),
                'saldo_valorizado' => (float) $saldoValorizado,
            ];
        }

        $stockActualDb = InventarioProducto::query()
            ->where('producto_id', $productoId)
            ->where('eliminado', false)
            ->when($almacenId !== null, static fn ($q) => $q->where('almacen_id', $almacenId))
            ->whereHas('almacen', static fn ($q) => $q->withoutGlobalScopes()->where('empresa_id', $empresaId))
            ->get();

        $stockTotalDb = '0.0000';
        $valorTotalDb = '0.00000000';
        foreach ($stockActualDb as $invRow) {
            $s = BcMath::decimal($invRow->stock_actual, 4);
            $c = BcMath::decimal($invRow->costo_promedio, 4);
            $stockTotalDb = bcadd($stockTotalDb, $s, 4);
            $valorTotalDb = bcadd($valorTotalDb, bcmul($s, $c, 8), 8);
        }

        $costoPonderadoResumen = bccomp($stockTotalDb, '0.0000', 4) > 0
            ? bcdiv($valorTotalDb, $stockTotalDb, 4)
            : $costoPromedioActual;

        return [
            'producto' => [
                'id' => $producto->id,
                'codigo' => $producto->codigo,
                'nombre' => $producto->nombre,
                'precio_compra_promedio' => (float) BcMath::round(BcMath::decimal($producto->precio_compra ?? 0, 4), 4),
            ],
            'resumen' => [
                'stock_actual' => (float) BcMath::round($stockTotalDb, 2),
                'costo_promedio' => (float) BcMath::round($costoPonderadoResumen, 4),
                'total_movimientos' => count($movimientosFormateados),
            ],
            'movimientos' => $movimientosFormateados,
        ];
    }
}
