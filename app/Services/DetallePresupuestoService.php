<?php

declare(strict_types=1);

namespace App\Services;

use App\Exceptions\BusinessException;
use App\Models\DetallePresupuesto;
use App\Models\Presupuesto;
use Illuminate\Database\Eloquent\Collection;

/**
 * Servicio para Detalles de Presupuesto (Regla 2).
 */
class DetallePresupuestoService
{
    /**
     * @return Collection<int, DetallePresupuesto>
     */
    public function listarPorPresupuesto(int $empresaId, int $presupuestoId): Collection
    {
        Presupuesto::where('empresa_id', $empresaId)->findOrFail($presupuestoId);

        return DetallePresupuesto::where('presupuesto_id', $presupuestoId)
            ->with('cuentaContable')
            ->get();
    }

    /**
     * @param array<string, mixed> $data
     */
    public function crear(int $empresaId, array $data): DetallePresupuesto
    {
        $presupuesto = Presupuesto::where('empresa_id', $empresaId)
            ->findOrFail((int) $data['presupuesto_id']);

        if ($presupuesto->estado === 'Finalizado') {
            throw BusinessException::withCode('No se pueden agregar cuentas a un presupuesto finalizado', 'PRESUPUESTO_FINALIZADO', 422);
        }

        $detalle = DetallePresupuesto::create([
            'presupuesto_id' => $data['presupuesto_id'],
            'cuenta_contable_id' => $data['cuenta_contable_id'],
            'monto_presupuestado' => $data['monto_presupuestado'],
        ]);

        return $detalle->load('cuentaContable');
    }

    public function obtenerConPresupuesto(int $id): DetallePresupuesto
    {
        return DetallePresupuesto::with(['presupuesto', 'cuentaContable'])->findOrFail($id);
    }

    public function actualizarMonto(DetallePresupuesto $detalle, mixed $montoPresupuestado): DetallePresupuesto
    {
        if ($detalle->presupuesto?->estado === 'Finalizado') {
            throw BusinessException::withCode('No se puede modificar un presupuesto finalizado', 'PRESUPUESTO_FINALIZADO', 422);
        }

        $detalle->update([
            'monto_presupuestado' => $montoPresupuestado,
        ]);

        return $detalle->fresh('cuentaContable') ?? $detalle;
    }

    public function eliminar(DetallePresupuesto $detalle): void
    {
        if ($detalle->presupuesto?->estado === 'Finalizado') {
            throw BusinessException::withCode('No se puede eliminar una cuenta de un presupuesto finalizado', 'PRESUPUESTO_FINALIZADO', 422);
        }

        $detalle->delete();
    }
}
