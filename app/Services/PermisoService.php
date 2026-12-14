<?php

declare(strict_types=1);

namespace App\Services;

use App\Exceptions\BusinessException;
use App\Models\Permiso;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Collection as SupportCollection;

/**
 * Servicio para Permisos RBAC (Regla 2 + SEC-21 eliminado = true).
 */
class PermisoService
{
    /**
     * @return Collection<int, Permiso>
     */
    public function listar(?bool $activo = null, ?string $modulo = null): Collection
    {
        $query = Permiso::query();

        if ($activo !== null) {
            $query->where('activo', $activo);
        }
        if ($modulo !== null && $modulo !== '') {
            $query->where('modulo', $modulo);
        }

        return $query->get();
    }

    /**
     * @return SupportCollection<int|string, SupportCollection<int, array{id: int, nombre: string, slug: string, descripcion: string|null}>>
     */
    public function grouped(): SupportCollection
    {
        return Permiso::where('activo', true)
            ->where('eliminado', false)
            ->get()
            ->groupBy('modulo')
            ->map(static function (SupportCollection $group): SupportCollection {
                return $group->map(static function (Permiso $permiso): array {
                    return [
                        'id' => $permiso->id,
                        'nombre' => $permiso->nombre,
                        'slug' => $permiso->slug,
                        'descripcion' => $permiso->descripcion,
                    ];
                })->values();
            });
    }

    /**
     * @param array<string, mixed> $data
     */
    public function crear(array $data): Permiso
    {
        return Permiso::create($data);
    }

    public function obtener(int $id): Permiso
    {
        return Permiso::with('roles')->findOrFail($id);
    }

    public function obtenerPorId(int $id): Permiso
    {
        return Permiso::findOrFail($id);
    }

    /**
     * @param array<string, mixed> $data
     */
    public function actualizar(Permiso $permiso, array $data): Permiso
    {
        $permiso->update($data);

        return $permiso;
    }

    public function eliminar(Permiso $permiso): Permiso
    {
        if ($permiso->roles()->count() > 0) {
            throw BusinessException::withCode(
                'No se puede eliminar el permiso porque está asignado a uno o más roles',
                'PERMISO_ASIGNADO_A_ROLES',
                422
            );
        }

        // SEC-21: columna booleana (nunca now())
        $permiso->forceFill([
            'eliminado' => true,
            'activo' => false,
        ])->save();

        return $permiso;
    }

    /**
     * @return SupportCollection<int, string>
     */
    public function modulos(): SupportCollection
    {
        return Permiso::select('modulo')
            ->whereNotNull('modulo')
            ->distinct()
            ->pluck('modulo');
    }
}
