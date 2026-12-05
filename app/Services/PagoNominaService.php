<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\PagoNomina;
use Illuminate\Support\Facades\DB;

class PagoNominaService
{
    /**
     * @param array<string, mixed> $data
     */
    public function crear(array $data, int $empresaId): PagoNomina
    {
        return DB::transaction(static function () use ($data, $empresaId): PagoNomina {
            $pago = PagoNomina::create([
                'empresa_id' => $empresaId,
                ...$data,
                'estado' => $data['estado'] ?? 'pendiente',
                'activo' => 1,
            ]);

            return $pago->load(['empleado', 'periodoNomina', 'metodoPago']);
        });
    }

    /**
     * @param array<string, mixed> $data
     */
    public function actualizar(PagoNomina $pago, array $data): PagoNomina
    {
        return DB::transaction(static function () use ($pago, $data): PagoNomina {
            $pago->update($data);

            return $pago->fresh(['empleado', 'periodoNomina', 'metodoPago']) ?? $pago;
        });
    }

    public function eliminar(PagoNomina $pago): bool
    {
        return DB::transaction(static function () use ($pago): bool {
            $pago->update([
                'eliminado' => 1,
                'activo' => 0,
            ]);

            return true;
        });
    }

    public function marcarPagado(PagoNomina $pago, mixed $fechaPago = null): PagoNomina
    {
        return DB::transaction(static function () use ($pago, $fechaPago): PagoNomina {
            $pago->update([
                'estado' => 'pagado',
                'fecha_pago' => $fechaPago ?? now(),
            ]);

            return $pago->fresh(['empleado', 'periodoNomina', 'metodoPago']) ?? $pago;
        });
    }
}
