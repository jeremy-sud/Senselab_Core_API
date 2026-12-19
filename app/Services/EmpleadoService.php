<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Empleado;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;

/**
 * EmpleadoService - Servicio de Gestión de Empleados
 *
 * Encapsula la lógica de negocio para empleados:
 * - CRUD operations con transacciones
 * - Búsqueda por nombre, apellido, identificación
 * - Filtrado por departamento, cargo, estado
 * - Soft delete estándar de Laravel
 *
 * Refactorización FASE 8 - Service Layer Pattern
 */
class EmpleadoService
{
    /**
     * Listar empleados activos con filtros opcionales
     *
     * @param array<string, mixed> $filtros
     * @param int $perPage
     * @return LengthAwarePaginator<int, Empleado><int, \App\Models\Empleado>
     */
    public function listar(array $filtros = [], int $perPage = 15): LengthAwarePaginator
    {
        $query = Empleado::with(['usuario', 'departamento', 'cargo'])
            ->activos();

        if (!empty($filtros['departamento_id'])) {
            $query->where('departamento_id', $filtros['departamento_id']);
        }

        if (!empty($filtros['cargo_id'])) {
            $query->where('cargo_id', $filtros['cargo_id']);
        }

        if (!empty($filtros['search'])) {
            $search = $filtros['search'];
            $query->where(function ($q) use ($search) {
                $q->where('nombre', 'like', "%{$search}%")
                    ->orWhere('primer_apellido', 'like', "%{$search}%")
                    ->orWhere('numero_documento', 'like', "%{$search}%");
            });
        }

        return $query->orderBy('primer_apellido')
            ->orderBy('nombre')
            ->paginate($perPage);
    }

    /**
     * Crear un nuevo empleado
     *
     * @param array<string, mixed> $data
     * @return Empleado
     */
    public function crear(array $data): Empleado
    {
        return DB::transaction(function () use ($data) {
            $empleado = Empleado::createWithTenant($data);

            return $empleado->load(['usuario', 'departamento', 'cargo']);
        });
    }

    /**
     * Obtener empleado por ID con relaciones
     *
     * @param int $id
     * @return Empleado
     */
    public function obtener(int $id): Empleado
    {
        return Empleado::with(['usuario', 'departamento', 'cargo'])->findOrFail($id);
    }

    /**
     * Actualizar un empleado existente
     *
     * @param Empleado $empleado
     * @param array<string, mixed> $data
     * @return Empleado
     */
    public function actualizar(Empleado $empleado, array $data): Empleado
    {
        return DB::transaction(function () use ($empleado, $data) {
            $empleado->update($data);

            return $empleado->fresh(['usuario', 'departamento', 'cargo']) ?? $empleado;
        });
    }

    /**
     * Eliminar un empleado (soft delete)
     *
     * @param Empleado $empleado
     * @return bool
     */
    public function eliminar(Empleado $empleado): bool
    {
        return (bool) $empleado->delete();
    }

    /**
     * Listar empleados activos del tenant actual
     *
     * @return \Illuminate\Database\Eloquent\Collection<int, Empleado>
     */
    public function activos(): \Illuminate\Database\Eloquent\Collection
    {
        return Empleado::with(['departamento', 'cargo'])
            ->where('activo', true)
            ->where('eliminado', false)
            ->orderBy('nombre')
            ->get();
    }

    /**
     * Listar empleados asociados a una sucursal del tenant actual
     *
     * @return \Illuminate\Database\Eloquent\Collection<int, Empleado>
     */
    public function porSucursal(int $sucursalId): \Illuminate\Database\Eloquent\Collection
    {
        $sucursal = \App\Models\Sucursal::findOrFail($sucursalId);

        $query = Empleado::with(['departamento', 'cargo'])
            ->where('empresa_id', $sucursal->empresa_id)
            ->where('eliminado', false);

        if (\Illuminate\Support\Facades\Schema::hasColumn('empleados', 'sucursal_id')) {
            $query->where('sucursal_id', $sucursalId);
        }

        return $query->orderBy('nombre')->get();
    }

    /**
     * Listar empleados filtrados por cargo
     *
     * @return \Illuminate\Database\Eloquent\Collection<int, Empleado>
     */
    public function porCargo(int $cargoId): \Illuminate\Database\Eloquent\Collection
    {
        return Empleado::with(['departamento', 'cargo'])
            ->where('cargo_id', $cargoId)
            ->where('eliminado', false)
            ->orderBy('nombre')
            ->get();
    }
}
