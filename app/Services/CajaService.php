<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Caja;
use Illuminate\Database\Eloquent\Collection;

class CajaService
{
    /**
     * @return Collection<int, Caja>
     */
    public function porSucursal(int $sucursalId): Collection
    {
        return Caja::with(['sucursal', 'usuario'])
            ->where('sucursal_id', $sucursalId)
            ->where('eliminado', false)
            ->orderBy('nombre')
            ->get();
    }

    /**
     * @return Collection<int, Caja>
     */
    public function activas(): Collection
    {
        return Caja::with(['sucursal', 'usuario'])
            ->where('activo', true)
            ->where('eliminado', false)
            ->orderBy('nombre')
            ->get();
    }

    public function toggleActivo(Caja $caja): Caja
    {
        $caja->activo = !$caja->activo;
        $caja->save();

        return $caja->fresh(['sucursal', 'usuario']) ?? $caja;
    }
}
