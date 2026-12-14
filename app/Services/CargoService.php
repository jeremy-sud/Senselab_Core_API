<?php

declare(strict_types=1);

namespace App\Services;

use App\Exceptions\BusinessException;
use App\Models\Cargo;
use Illuminate\Database\Eloquent\Collection;

/**
 * Servicio para Cargos de Empleados (Regla 2 + SEC-21 eliminado = true).
 */
class CargoService
{
    /**
     * @return Collection<int, Cargo>
     */
    public function listar(?bool $activo = null): Collection
    {
        $query = Cargo::query();

        if ($activo !== null) {
            $query->where('activo', $activo);
        }

        return $query->get();
    }

    /**
     * @param array<string, mixed> $data
     */
    public function crear(array $data): Cargo
    {
        return Cargo::create($data);
    }

    public function obtener(int $id): Cargo
    {
        return Cargo::with('empleados')->findOrFail($id);
    }

    public function obtenerPorId(int $id): Cargo
    {
        return Cargo::findOrFail($id);
    }

    /**
     * @param array<string, mixed> $data
     */
    public function actualizar(Cargo $cargo, array $data): Cargo
    {
        $cargo->update($data);

        return $cargo;
    }

    public function eliminar(Cargo $cargo): Cargo
    {
        if ($cargo->empleados()->count() > 0) {
            throw BusinessException::withCode('No se puede eliminar el cargo porque tiene empleados asignados', 'CARGO_CON_EMPLEADOS', 422);
        }

        $cargo->forceFill([
            'eliminado' => true,
            'activo' => false,
        ])->save();

        return $cargo;
    }
}
