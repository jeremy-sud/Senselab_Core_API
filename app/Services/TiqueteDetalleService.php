<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\HorarioRuta;
use App\Models\TiqueteDetalle;
use Illuminate\Support\Facades\DB;

class TiqueteDetalleService
{
    /**
     * @param array<string, mixed> $data
     */
    public function crear(array $data): TiqueteDetalle
    {
        return DB::transaction(static function () use ($data): TiqueteDetalle {
            $tiquete = TiqueteDetalle::create([
                'detalle_venta_id' => $data['detalle_venta_id'],
                'horario_ruta_id' => $data['horario_ruta_id'],
                'asiento_numero' => $data['asiento_numero'],
                'nombre_pasajero' => $data['nombre_pasajero'],
                'identificacion_pasajero' => $data['identificacion_pasajero'] ?? null,
                'precio_final_tiquete' => $data['precio_final_tiquete'],
                'estado' => $data['estado'] ?? 'Vendido',
                'activo' => $data['activo'] ?? 1,
            ]);

            $horario = HorarioRuta::findOrFail($data['horario_ruta_id']);
            $horario->decrement('asientos_disponibles');

            return $tiquete->load(['horarioRuta.ruta', 'horarioRuta.bus']);
        });
    }

    /**
     * @param array<string, mixed> $data
     */
    public function actualizar(TiqueteDetalle $tiquete, array $data): TiqueteDetalle
    {
        return DB::transaction(static function () use ($tiquete, $data): TiqueteDetalle {
            $tiquete->update($data);

            return $tiquete->load(['horarioRuta.ruta', 'horarioRuta.bus']);
        });
    }

    public function cancelar(TiqueteDetalle $tiquete): TiqueteDetalle
    {
        return DB::transaction(static function () use ($tiquete): TiqueteDetalle {
            $tiquete->update(['estado' => 'Cancelado']);
            $tiquete->horarioRuta->increment('asientos_disponibles');

            return $tiquete->fresh(['horarioRuta.ruta', 'horarioRuta.bus']) ?? $tiquete;
        });
    }

    public function marcarUsado(TiqueteDetalle $tiquete): TiqueteDetalle
    {
        return DB::transaction(static function () use ($tiquete): TiqueteDetalle {
            $tiquete->update(['estado' => 'Usado']);

            return $tiquete->load(['horarioRuta.ruta', 'horarioRuta.bus']);
        });
    }
}
