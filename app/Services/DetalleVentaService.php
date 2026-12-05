<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\DetalleVenta;
use App\Models\Venta;
use Illuminate\Support\Facades\DB;

class DetalleVentaService
{
    /**
     * @param array<string, mixed> $data
     */
    public function crear(array $data): DetalleVenta
    {
        return DB::transaction(function () use ($data): DetalleVenta {
            if (!isset($data['numero_linea'])) {
                $maxLinea = (int) (DetalleVenta::where('venta_id', $data['venta_id'])->max('numero_linea') ?? 0);
                $data['numero_linea'] = $maxLinea + 1;
            }

            $detalle = DetalleVenta::create($data);
            $this->actualizarTotalesVenta($detalle->venta_id);

            return $detalle->load(['venta', 'producto', 'tipoImpuesto']);
        });
    }

    /**
     * @param array<string, mixed> $data
     */
    public function actualizar(DetalleVenta $detalle, array $data): DetalleVenta
    {
        return DB::transaction(function () use ($detalle, $data): DetalleVenta {
            $detalle->update($data);
            $this->actualizarTotalesVenta($detalle->venta_id);

            return $detalle->fresh(['venta', 'producto', 'tipoImpuesto']) ?? $detalle;
        });
    }

    public function eliminar(DetalleVenta $detalle): bool
    {
        return DB::transaction(function () use ($detalle): bool {
            $ventaId = $detalle->venta_id;
            $detalle->update([
                'eliminado' => true,
                'activo' => false,
            ]);
            $this->actualizarTotalesVenta($ventaId);

            return true;
        });
    }

    private function actualizarTotalesVenta(int|string $ventaId): void
    {
        $venta = Venta::findOrFail($ventaId);

        $detalles = DetalleVenta::where('venta_id', $ventaId)
            ->where('activo', true)
            ->where('eliminado', false)
            ->get();

        $venta->update([
            'subtotal_bruto_total' => $detalles->sum('subtotal_linea'),
            'monto_descuento_total' => $detalles->sum('monto_descuento'),
            'subtotal_neto_total' => $detalles->sum('subtotal_con_descuento'),
            'monto_impuesto_total' => $detalles->sum('monto_impuesto'),
            'monto_total_venta' => $detalles->sum('total_linea'),
        ]);
    }
}
