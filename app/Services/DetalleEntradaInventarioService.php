<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\DetalleEntradaInventario;
use App\Models\EntradaInventario;
use Illuminate\Support\Facades\DB;

class DetalleEntradaInventarioService
{
    /**
     * @param array<string, mixed> $data
     */
    public function crear(EntradaInventario $entrada, array $data): DetalleEntradaInventario
    {
        return DB::transaction(static function () use ($entrada, $data): DetalleEntradaInventario {
            $cantidad = (float) $data['cantidad'];
            $costoUnitario = (float) $data['costo_unitario'];
            $subtotal = isset($data['subtotal']) ? (float) $data['subtotal'] : round($cantidad * $costoUnitario, 2);
            $porcentajeImpuesto = (float) ($data['porcentaje_impuesto'] ?? 0);
            $montoImpuesto = isset($data['monto_impuesto'])
                ? (float) $data['monto_impuesto']
                : round($subtotal * ($porcentajeImpuesto / 100), 2);
            $totalLinea = isset($data['total_linea'])
                ? (float) $data['total_linea']
                : round($subtotal + $montoImpuesto, 2);

            $numeroLinea = isset($data['numero_linea'])
                ? (int) $data['numero_linea']
                : ((int) (DetalleEntradaInventario::where('entrada_inventario_id', $entrada->id)->max('numero_linea') ?? 0)) + 1;

            $detalle = DetalleEntradaInventario::create([
                'entrada_inventario_id' => $entrada->id,
                'producto_id' => $data['producto_id'],
                'numero_linea' => $numeroLinea,
                'cantidad' => $cantidad,
                'costo_unitario' => $costoUnitario,
                'subtotal' => $subtotal,
                'porcentaje_impuesto' => $porcentajeImpuesto,
                'monto_impuesto' => $montoImpuesto,
                'total_linea' => $totalLinea,
                'lote' => $data['lote'] ?? null,
                'fecha_vencimiento' => $data['fecha_vencimiento'] ?? null,
                'observaciones' => $data['observaciones'] ?? null,
            ]);

            $entrada->increment('monto_total', $totalLinea);

            return $detalle->load('producto');
        });
    }

    /**
     * @param array<string, mixed> $data
     */
    public function actualizar(DetalleEntradaInventario $detalle, array $data): DetalleEntradaInventario
    {
        return DB::transaction(static function () use ($detalle, $data): DetalleEntradaInventario {
            $totalAnterior = (float) $detalle->total_linea;
            $cantidad = (float) ($data['cantidad'] ?? $detalle->cantidad);
            $costoUnitario = (float) ($data['costo_unitario'] ?? $detalle->costo_unitario);
            $nuevoSubtotal = round($cantidad * $costoUnitario, 2);
            $porcentajeImpuesto = (float) ($data['porcentaje_impuesto'] ?? $detalle->porcentaje_impuesto);
            $montoImpuesto = round($nuevoSubtotal * ($porcentajeImpuesto / 100), 2);
            $nuevoTotal = round($nuevoSubtotal + $montoImpuesto, 2);

            $detalle->update([
                'cantidad' => $cantidad,
                'costo_unitario' => $costoUnitario,
                'subtotal' => $nuevoSubtotal,
                'porcentaje_impuesto' => $porcentajeImpuesto,
                'monto_impuesto' => $montoImpuesto,
                'total_linea' => $nuevoTotal,
                'lote' => array_key_exists('lote', $data) ? $data['lote'] : $detalle->lote,
                'fecha_vencimiento' => array_key_exists('fecha_vencimiento', $data)
                    ? $data['fecha_vencimiento']
                    : $detalle->fecha_vencimiento,
            ]);

            $diferencia = $nuevoTotal - $totalAnterior;
            $detalle->entradaInventario?->increment('monto_total', $diferencia);

            return $detalle->fresh('producto') ?? $detalle;
        });
    }

    public function eliminar(DetalleEntradaInventario $detalle): bool
    {
        return DB::transaction(static function () use ($detalle): bool {
            $totalLinea = (float) $detalle->total_linea;
            $detalle->entradaInventario?->decrement('monto_total', $totalLinea);

            return (bool) $detalle->delete();
        });
    }
}
