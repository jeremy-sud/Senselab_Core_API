<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\DeduccionLegal;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

/**
 * Servicio para Deducciones Legales de Nómina (Regla 2).
 */
class DeduccionLegalService
{
    /**
     * @param array<string, mixed> $filtros
     * @return LengthAwarePaginator<int, DeduccionLegal>
     */
    public function listar(array $filtros = [], int $perPage = 20): LengthAwarePaginator
    {
        $query = DeduccionLegal::query();

        if (isset($filtros['activa']) && $filtros['activa'] !== '') {
            $query->where('activa', filter_var($filtros['activa'], FILTER_VALIDATE_BOOLEAN));
        }
        if (!empty($filtros['tipo'])) {
            $query->porTipo($filtros['tipo']);
        }
        if (isset($filtros['obligatoria']) && $filtros['obligatoria'] !== '') {
            $query->where('es_obligatoria', filter_var($filtros['obligatoria'], FILTER_VALIDATE_BOOLEAN));
        }

        return $query->orderBy('id')->paginate($perPage);
    }

    /**
     * @param array<string, mixed> $data
     */
    public function crear(array $data): DeduccionLegal
    {
        return DeduccionLegal::create($data);
    }

    /**
     * @param array<string, mixed> $data
     */
    public function actualizar(DeduccionLegal $deduccion, array $data): DeduccionLegal
    {
        $deduccion->update($data);

        return $deduccion;
    }

    public function eliminar(DeduccionLegal $deduccion): void
    {
        $deduccion->update(['eliminado' => true, 'activa' => false]);
    }
}
