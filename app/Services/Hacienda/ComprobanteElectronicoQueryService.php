<?php

declare(strict_types=1);

namespace App\Services\Hacienda;

use App\Models\ComprobanteElectronicoFe;
use Illuminate\Contracts\Pagination\CursorPaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;

/**
 * Consultas paginadas (offset y cursor) para `comprobantes_electronicos_fe` (FASE 69.3).
 */
class ComprobanteElectronicoQueryService
{
    /**
     * @param  array<string, mixed>  $filtros
     * @return LengthAwarePaginator<int, ComprobanteElectronicoFe>
     */
    public function listarConFiltros(int $empresaId, array $filtros = [], int $perPage = 15): LengthAwarePaginator
    {
        return $this->buildFilteredQuery($empresaId, $filtros)
            ->paginate(max(1, min(100, $perPage)));
    }

    /**
     * @param  array<string, mixed>  $filtros
     * @return CursorPaginator<int, ComprobanteElectronicoFe>
     */
    public function listarConFiltrosCursor(
        int $empresaId,
        array $filtros = [],
        int $perPage = 15,
        ?string $cursor = null
    ): CursorPaginator {
        return $this->buildFilteredQuery($empresaId, $filtros)
            ->cursorPaginate(max(1, min(100, $perPage)), ['*'], 'cursor', $cursor);
    }

    /**
     * @param  array<string, mixed>  $filtros
     * @return Builder<ComprobanteElectronicoFe>
     */
    private function buildFilteredQuery(int $empresaId, array $filtros): Builder
    {
        $query = ComprobanteElectronicoFe::with(['empresa', 'lineasDetalle'])
            ->where('empresa_id', $empresaId);

        if (! empty($filtros['tipo_documento'])) {
            $query->where('tipo_documento', $filtros['tipo_documento']);
        }

        if (! empty($filtros['estado'])) {
            $query->where('estado', $filtros['estado']);
        }

        if (! empty($filtros['fecha_desde'])) {
            $query->whereDate('fecha_emision', '>=', $filtros['fecha_desde']);
        }

        if (! empty($filtros['fecha_hasta'])) {
            $query->whereDate('fecha_emision', '<=', $filtros['fecha_hasta']);
        }

        if (! empty($filtros['clave'])) {
            $query->where('clave', 'like', '%' . $filtros['clave'] . '%');
        }

        if (! empty($filtros['consecutivo'])) {
            $query->where('consecutivo', 'like', '%' . $filtros['consecutivo'] . '%');
        }

        if (! empty($filtros['receptor_numero_identificacion'])) {
            $query->where('receptor_numero_identificacion', $filtros['receptor_numero_identificacion']);
        }

        $allowedSorts = ['id', 'clave', 'consecutivo', 'tipo_documento', 'fecha_emision', 'estado', 'total_comprobante', 'creado_en'];
        $requestedSort = is_string($filtros['sort_by'] ?? null) ? $filtros['sort_by'] : 'fecha_emision';
        $sortBy = in_array($requestedSort, $allowedSorts, true) ? $requestedSort : 'fecha_emision';
        $sortOrder = strtolower((string) ($filtros['sort_order'] ?? 'desc')) === 'asc' ? 'asc' : 'desc';

        $query->orderBy($sortBy, $sortOrder);
        if ($sortBy !== 'id') {
            $query->orderBy('id', $sortOrder);
        }

        return $query;
    }
}
