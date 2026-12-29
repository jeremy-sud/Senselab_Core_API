<?php

declare(strict_types=1);

namespace App\Services\Ventas;

use App\Models\Almacen;
use App\Models\DetalleSalidaInventario;
use App\Models\DetalleVenta;
use App\Models\InventarioProducto;
use App\Models\Producto;
use App\Models\SalidaInventario;
use App\Models\Venta;
use App\Support\Money\BcMath;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Validation\ValidationException;

/**
 * Procesador atómico de validación/bloqueo de stock, detalles de venta y salida de inventario (FASE 61.2).
 */
class VentaStockDetailProcessor
{
    /**
     * Valida cantidades/precios, agrega por `producto_id` y adquiere locks `lockForUpdate()` en orden ascendente.
     *
     * @param array<int, mixed> $detalles
     * @return array<int, InventarioProducto>
     */
    public function validarYBloquearStock(array $detalles, ?Almacen $almacen): array
    {
        /** @var array<int, numeric-string> $cantidadesPorProducto */
        $cantidadesPorProducto = [];
        foreach ($detalles as $detalle) {
            $pid = (int) ($detalle['producto_id'] ?? 0);
            $qtyStr = BcMath::decimal($detalle['cantidad'] ?? 0, 4);
            $precioStr = BcMath::decimal($detalle['precio_unitario'] ?? 0, 5);
            $descStr = BcMath::decimal($detalle['descuento'] ?? 0, 5);

            if (bccomp($qtyStr, '0.0000', 4) <= 0) {
                throw ValidationException::withMessages([
                    'detalles' => ["La cantidad del producto #{$pid} debe ser mayor a cero."],
                ]);
            }
            if (bccomp($precioStr, '0.00000', 5) < 0 || bccomp($descStr, '0.00000', 5) < 0) {
                throw ValidationException::withMessages([
                    'detalles' => ["El precio unitario y el descuento del producto #{$pid} no pueden ser negativos."],
                ]);
            }

            $cantidadesPorProducto[$pid] = bcadd($cantidadesPorProducto[$pid] ?? '0.0000', $qtyStr, 4);
        }
        ksort($cantidadesPorProducto);

        /** @var array<int, InventarioProducto> $inventariosBloqueados */
        $inventariosBloqueados = [];
        if ($almacen !== null) {
            foreach ($cantidadesPorProducto as $productoId => $qtyTotalStr) {
                $inv = InventarioProducto::query()
                    ->where('almacen_id', $almacen->id)
                    ->where('producto_id', $productoId)
                    ->where('eliminado', false)
                    ->lockForUpdate()
                    ->first();

                $stockActualStr = $inv !== null ? BcMath::decimal($inv->stock_actual, 4) : '0.0000';
                if ($inv === null || bccomp($stockActualStr, $qtyTotalStr, 4) < 0) {
                    throw ValidationException::withMessages([
                        'stock' => ["Stock insuficiente para producto ID {$productoId} (disponible: {$stockActualStr}, solicitado: {$qtyTotalStr})"],
                    ]);
                }
                $inventariosBloqueados[$productoId] = $inv;
            }
        }

        return $inventariosBloqueados;
    }

    /**
     * @param array<int, mixed> $detalles
     * @param Collection<int, Producto> $productos
     * @param array<int, InventarioProducto> $inventariosBloqueados
     * @return array{
     *     subtotal: numeric-string,
     *     descuentos: numeric-string,
     *     impuestos: numeric-string,
     *     mercancias_gravadas: numeric-string,
     *     mercancias_exentas: numeric-string,
     *     lineas_fe: list<array<string, mixed>>,
     *     bajo_stock: list<array<string, mixed>>
     * }
     */
    public function procesarDetallesYStock(
        Venta $venta,
        array $detalles,
        Collection $productos,
        ?Almacen $almacen,
        array $inventariosBloqueados,
    ): array {
        $subtotal = '0.00';
        $descuentos = '0.00';
        $impuestos = '0.00';
        $mercanciasGravadas = '0.00';
        $mercanciasExentas = '0.00';
        $lineasFe = [];
        $bajoStock = [];
        $costoTotalSalida = '0.00';

        $salidaInventario = null;
        if ($almacen !== null) {
            $salidaInventario = SalidaInventario::withoutGlobalScopes()->forceCreate([
                'empresa_id' => $venta->empresa_id,
                'almacen_id' => $almacen->id,
                'cliente_id' => $venta->cliente_id,
                'venta_id' => $venta->id,
                'fecha_salida' => $venta->fecha_venta ?? now(),
                'tipo_salida' => 'Venta',
                'documento_referencia' => $venta->numero_comprobante,
                'estado' => 'Procesada',
                'monto_total' => '0.00',
                'observaciones' => "Salida automática por venta {$venta->numero_comprobante}",
                'activo' => true,
                'eliminado' => false,
            ]);
        }

        /** @var array<int, numeric-string> $descontadoPorProducto */
        $descontadoPorProducto = [];

        foreach ($detalles as $index => $detalle) {
            $productoId = (int) $detalle['producto_id'];
            /** @var Producto $producto */
            $producto = $productos->get($productoId);

            $cantidadStr = BcMath::decimal($detalle['cantidad'], 3);
            $precioUnitarioStr = BcMath::decimal($detalle['precio_unitario'], 5);
            $montoDescuentoStr = BcMath::decimal($detalle['descuento'] ?? 0, 5);
            $tasaImpuestoStr = BcMath::decimal($detalle['porcentaje_impuesto'] ?? 0, 2);

            $subtotalLinea5 = bcmul($cantidadStr, $precioUnitarioStr, 5);
            $subtotalConDescuento5 = bcsub($subtotalLinea5, $montoDescuentoStr, 5);
            if (bccomp($subtotalConDescuento5, '0.00000', 5) < 0) {
                $subtotalConDescuento5 = '0.00000';
            }

            $impuestoLinea5 = bcdiv(bcmul($subtotalConDescuento5, $tasaImpuestoStr, 7), '100', 5);
            $totalLinea5 = bcadd($subtotalConDescuento5, $impuestoLinea5, 5);

            $subtotalLinea2 = BcMath::round($subtotalLinea5, 2);
            $montoDescuento2 = BcMath::round($montoDescuentoStr, 2);
            $subtotalConDescuento2 = BcMath::round($subtotalConDescuento5, 2);
            $impuestoLinea2 = BcMath::round($impuestoLinea5, 2);
            $totalLinea2 = bcadd($subtotalConDescuento2, $impuestoLinea2, 2);

            $porcentajeDescuento = bccomp($subtotalLinea5, '0.00000', 5) > 0
                ? BcMath::round(bcdiv(bcmul($montoDescuentoStr, '100', 7), $subtotalLinea5, 5), 2)
                : '0.00';

            $subtotal = bcadd($subtotal, $subtotalLinea2, 2);
            $descuentos = bcadd($descuentos, $montoDescuento2, 2);
            $impuestos = bcadd($impuestos, $impuestoLinea2, 2);

            if (bccomp($tasaImpuestoStr, '0.00', 2) > 0) {
                $mercanciasGravadas = bcadd($mercanciasGravadas, $subtotalLinea2, 2);
            } else {
                $mercanciasExentas = bcadd($mercanciasExentas, $subtotalLinea2, 2);
            }

            DetalleVenta::create([
                'venta_id' => $venta->id,
                'producto_id' => $producto->id,
                'numero_linea' => $index + 1,
                'cantidad' => BcMath::round($cantidadStr, 2),
                'precio_unitario' => BcMath::round($precioUnitarioStr, 2),
                'subtotal_linea' => $subtotalLinea2,
                'porcentaje_descuento' => $porcentajeDescuento,
                'monto_descuento' => $montoDescuento2,
                'subtotal_con_descuento' => $subtotalConDescuento2,
                'tasa_impuesto' => $tasaImpuestoStr,
                'monto_impuesto' => $impuestoLinea2,
                'total_linea' => $totalLinea2,
                'detalle_adicional' => $detalle['descripcion'] ?? null,
            ]);

            $cabysCode = $producto->cabys !== null && preg_match('/^\d{13}$/', (string) $producto->cabys->codigo) === 1
                ? (string) $producto->cabys->codigo
                : '8314100000000';

            $lineasFe[] = [
                'numero_linea' => $index + 1,
                'codigo' => (string) ($producto->codigo ?? ('PROD-' . $producto->id)),
                'codigo_cabys' => $cabysCode,
                'cantidad' => $cantidadStr,
                'unidad_medida' => 'Unid',
                'detalle' => (string) ($detalle['descripcion'] ?? $producto->nombre),
                'precio_unitario' => $precioUnitarioStr,
                'monto_total' => $subtotalLinea5,
                'monto_descuento' => $montoDescuentoStr,
                'subtotal' => $subtotalConDescuento5,
                'impuesto_tarifa' => $tasaImpuestoStr,
                'impuesto_monto' => $impuestoLinea5,
                'monto_total_linea' => $totalLinea5,
            ];

            if ($salidaInventario !== null && isset($inventariosBloqueados[$productoId])) {
                $inv = $inventariosBloqueados[$productoId];
                $costoUnitStr = BcMath::decimal($inv->costo_promedio ?? $producto->precio_compra ?? 0, 4);
                $subCosto2 = BcMath::round(bcmul($cantidadStr, $costoUnitStr, 6), 2);
                $costoTotalSalida = bcadd($costoTotalSalida, $subCosto2, 2);

                DetalleSalidaInventario::create([
                    'salida_inventario_id' => $salidaInventario->id,
                    'producto_id' => $productoId,
                    'numero_linea' => $index + 1,
                    'cantidad' => BcMath::round($cantidadStr, 2),
                    'costo_unitario' => BcMath::round($costoUnitStr, 2),
                    'precio_unitario' => BcMath::round($precioUnitarioStr, 2),
                    'subtotal' => $subCosto2,
                    'total_linea' => $subCosto2,
                    'activo' => true,
                    'eliminado' => false,
                ]);

                $descontadoPorProducto[$productoId] = bcadd(
                    $descontadoPorProducto[$productoId] ?? '0.0000',
                    BcMath::decimal($cantidadStr, 4),
                    4
                );
            }
        }

        if ($salidaInventario !== null) {
            foreach ($descontadoPorProducto as $productoId => $qtyTotalStr) {
                $inv = $inventariosBloqueados[$productoId];
                $nuevoStock = BcMath::round(bcsub(BcMath::decimal($inv->stock_actual, 4), $qtyTotalStr, 4), 2);
                $inv->update(['stock_actual' => $nuevoStock]);

                /** @var Producto $prod */
                $prod = $productos->get($productoId);
                $stockMin = BcMath::decimal($prod->stock_minimo ?? 0, 2);
                if (bccomp($stockMin, '0.00', 2) > 0 && bccomp($nuevoStock, $stockMin, 2) <= 0) {
                    $bajoStock[] = [
                        'producto_id' => $prod->id,
                        'nombre' => $prod->nombre,
                        'codigo' => $prod->codigo,
                        'stock_actual' => (float) $nuevoStock,
                        'stock_minimo' => (float) $stockMin,
                        'almacen_id' => $salidaInventario->almacen_id,
                    ];
                }
            }

            $salidaInventario->update(['monto_total' => $costoTotalSalida]);
        }

        return [
            'subtotal' => $subtotal,
            'descuentos' => $descuentos,
            'impuestos' => $impuestos,
            'mercancias_gravadas' => $mercanciasGravadas,
            'mercancias_exentas' => $mercanciasExentas,
            'lineas_fe' => $lineasFe,
            'bajo_stock' => $bajoStock,
        ];
    }
}
