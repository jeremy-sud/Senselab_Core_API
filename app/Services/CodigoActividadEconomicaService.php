<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\CodigoActividadEconomica;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

/**
 * Servicio para Códigos de Actividad Económica CIIU/Hacienda (Regla 2).
 */
class CodigoActividadEconomicaService
{
    /**
     * @param array<string, mixed> $filtros
     * @return LengthAwarePaginator<int, CodigoActividadEconomica>
     */
    public function listar(array $filtros = [], int $perPage = 20): LengthAwarePaginator
    {
        $query = CodigoActividadEconomica::query();

        if (isset($filtros['activo']) && $filtros['activo'] !== '') {
            $query->where('activo', filter_var($filtros['activo'], FILTER_VALIDATE_BOOLEAN));
        }
        if (!empty($filtros['categoria'])) {
            $query->porCategoria($filtros['categoria']);
        }
        if (!empty($filtros['buscar'])) {
            $query->buscar($filtros['buscar']);
        }

        return $query->orderBy('id')->paginate($perPage);
    }

    /**
     * @param array<string, mixed> $data
     */
    public function crear(array $data): CodigoActividadEconomica
    {
        return CodigoActividadEconomica::create($data);
    }

    /**
     * @param array<string, mixed> $data
     */
    public function actualizar(CodigoActividadEconomica $codigo, array $data): CodigoActividadEconomica
    {
        $codigo->update($data);

        return $codigo;
    }

    public function eliminar(CodigoActividadEconomica $codigo): void
    {
        $codigo->update(['eliminado' => true, 'activo' => false]);
    }
}
