<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\DetalleOrdenCompra;
use App\Models\OrdenCompra;
use Illuminate\Support\Facades\DB;

class DetalleOrdenCompraService
{
    /**
     * @param array<string, mixed> $data
     */
    public function crear(array $data): DetalleOrdenCompra
    {
        return DB::transaction(function () use ($data): DetalleOrdenCompra {
            if (!isset($data['numero_linea'])) {
                $maxLinea = (int) (DetalleOrdenCompra::where('orden_compra_id', $data['orden_compra_id'])->max('numero_linea') ?? 0);
                $data['numero_linea'] = $maxLinea + 1;
            }

            $detalle = DetalleOrdenCompra::create($data);
            $this->actualizarTotalesOrden($detalle->orden_compra_id);

            return $detalle->load(['ordenCompra', 'producto']);
        });
    }

    /**
     * @param array<string, mixed> $data
     */
    public function actualizar(DetalleOrdenCompra $detalle, array $data): DetalleOrdenCompra
    {
        return DB::transaction(function () use ($detalle, $data): DetalleOrdenCompra {
            $detalle->update($data);
            $this->actualizarTotalesOrden($detalle->orden_compra_id);

            return $detalle->fresh(['ordenCompra', 'producto']) ?? $detalle;
        });
    }

    public function eliminar(DetalleOrdenCompra $detalle): bool
    {
        return DB::transaction(function () use ($detalle): bool {
            $ordenId = $detalle->orden_compra_id;
            $detalle->update([
                'eliminado' => true,
                'activo' => false,
            ]);
            $this->actualizarTotalesOrden($ordenId);

            return true;
        });
    }

    private function actualizarTotalesOrden(int|string $ordenId): void
    {
        $orden = OrdenCompra::findOrFail($ordenId);

        $detalles = DetalleOrdenCompra::where('orden_compra_id', $ordenId)
            ->where('activo', true)
            ->where('eliminado', false)
            ->get();

        $orden->update([
            'subtotal' => $detalles->sum('subtotal_linea'),
            'impuesto_total' => $detalles->sum('monto_impuesto'),
            'total_orden' => $detalles->sum('total_linea'),
        ]);
    }
}
