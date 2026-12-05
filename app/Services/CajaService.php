<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Caja;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

class CajaService
{
    /**
     * @param array<string, mixed> $data
     */
    public function crear(array $data): Caja
    {
        return DB::transaction(static function () use ($data): Caja {
            $caja = Caja::create($data);

            return $caja->load('sucursal');
        });
    }

    /**
     * @param array<string, mixed> $data
     */
    public function actualizar(Caja $caja, array $data): Caja
    {
        return DB::transaction(static function () use ($caja, $data): Caja {
            $caja->update($data);

            return $caja->fresh('sucursal') ?? $caja;
        });
    }

    public function eliminar(Caja $caja): bool
    {
        return DB::transaction(static function () use ($caja): bool {
            $caja->update([
                'eliminado' => true,
                'activo' => false,
            ]);

            return true;
        });
    }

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
