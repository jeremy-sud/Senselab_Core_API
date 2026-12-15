<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\DetalleSalidaInventario;
use App\Models\SalidaInventario;
use Illuminate\Support\Facades\DB;

class DetalleSalidaInventarioService
{
    /**
     * @param array<string, mixed> $data
     */
    public function crear(SalidaInventario $salida, array $data): DetalleSalidaInventario
    {
        return DB::transaction(static function () use ($salida, $data): DetalleSalidaInventario {
            $cantidad = (float) $data['cantidad'];
            $costoUnitario = (float) ($data['costo_unitario'] ?? $data['costo_unitario_salida'] ?? 0);
            $totalLinea = isset($data['total_linea'])
                ? (float) $data['total_linea']
                : round($cantidad * $costoUnitario, 2);

            $numeroLinea = isset($data['numero_linea'])
                ? (int) $data['numero_linea']
                : ((int) (DetalleSalidaInventario::where('salida_inventario_id', $salida->id)->max('numero_linea') ?? 0)) + 1;

            $detalle = DetalleSalidaInventario::create([
                'salida_inventario_id' => $salida->id,
                'producto_id' => $data['producto_id'],
                'numero_linea' => $numeroLinea,
                'cantidad' => $cantidad,
                'costo_unitario' => $costoUnitario,
                'total_linea' => $totalLinea,
                'lote' => $data['lote'] ?? null,
                'observaciones' => $data['observaciones'] ?? null,
            ]);

            $salida->increment('monto_total', $totalLinea);

            return $detalle->load('producto');
        });
    }

    /**
     * @param array<string, mixed> $data
     */
    public function actualizar(DetalleSalidaInventario $detalle, array $data): DetalleSalidaInventario
    {
        return DB::transaction(static function () use ($detalle, $data): DetalleSalidaInventario {
            $totalAnterior = (float) $detalle->total_linea;
            $cantidad = (float) ($data['cantidad'] ?? $detalle->cantidad);
            $costoUnitario = (float) ($data['costo_unitario'] ?? $data['costo_unitario_salida'] ?? $detalle->costo_unitario);
            $nuevoTotal = round($cantidad * $costoUnitario, 2);

            $detalle->update([
                'cantidad' => $cantidad,
                'costo_unitario' => $costoUnitario,
                'total_linea' => $nuevoTotal,
                'lote' => array_key_exists('lote', $data) ? $data['lote'] : $detalle->lote,
                'observaciones' => array_key_exists('observaciones', $data)
                    ? $data['observaciones']
                    : $detalle->observaciones,
            ]);

            $diferencia = $nuevoTotal - $totalAnterior;
            $detalle->salidaInventario?->increment('monto_total', $diferencia);

            return $detalle->fresh('producto') ?? $detalle;
        });
    }

    public function eliminar(DetalleSalidaInventario $detalle): bool
    {
        return DB::transaction(static function () use ($detalle): bool {
            $totalLinea = (float) $detalle->total_linea;
            $detalle->salidaInventario?->decrement('monto_total', $totalLinea);

            return (bool) $detalle->delete();
        });
    }
}
