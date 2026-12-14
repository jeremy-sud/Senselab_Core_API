<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\ZonaGeografica;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

/**
 * Servicio para Zonas Geográficas (Regla 2).
 */
class ZonaGeograficaService
{
    /**
     * @param array<string, mixed> $filtros
     * @return LengthAwarePaginator<int, ZonaGeografica>
     */
    public function listar(int $empresaId, array $filtros = [], int $perPage = 15): LengthAwarePaginator
    {
        $query = ZonaGeografica::with(['empresa', 'zonaPadre', 'vendedorAsignado'])
            ->where('empresa_id', $empresaId)
            ->where('eliminado', false);

        if (!empty($filtros['search']) && is_string($filtros['search'])) {
            $search = $filtros['search'];
            $query->where(function ($q) use ($search): void {
                $q->where('nombre', 'like', "%{$search}%")
                    ->orWhere('codigo', 'like', "%{$search}%");
            });
        }

        if (array_key_exists('activa', $filtros) || array_key_exists('activas', $filtros)) {
            $esActivo = filter_var($filtros['activa'] ?? false, FILTER_VALIDATE_BOOLEAN)
                || filter_var($filtros['activas'] ?? false, FILTER_VALIDATE_BOOLEAN);
            if ($esActivo) {
                $query->activas();
            } else {
                $query->where('activa', false);
            }
        }

        if (!empty($filtros['tipo'])) {
            $query->porTipo($filtros['tipo']);
        }
        if (!empty($filtros['provincias']) && filter_var($filtros['provincias'], FILTER_VALIDATE_BOOLEAN)) {
            $query->provincias();
        }
        if (!empty($filtros['cantones']) && filter_var($filtros['cantones'], FILTER_VALIDATE_BOOLEAN)) {
            $query->cantones();
        }
        if (!empty($filtros['zonas_ventas']) && filter_var($filtros['zonas_ventas'], FILTER_VALIDATE_BOOLEAN)) {
            $query->zonasVentas();
        }
        if (!empty($filtros['zona_padre_id'])) {
            $query->where('zona_padre_id', $filtros['zona_padre_id']);
        }
        if (!empty($filtros['vendedor_asignado_id'])) {
            $query->where('vendedor_asignado_id', $filtros['vendedor_asignado_id']);
        }

        return $query->orderBy('nombre', 'asc')->paginate($perPage);
    }

    /**
     * @param array<string, mixed> $data
     */
    public function crear(int $empresaId, array $data): ZonaGeografica
    {
        unset($data['empresa_id']);
        $zona = new ZonaGeografica();
        $zona->fill($data);
        $zona->empresa_id = max(0, $empresaId);
        $zona->save();

        return $zona->load(['empresa', 'zonaPadre', 'vendedorAsignado']);
    }

    public function obtenerDetalle(int $id): ZonaGeografica
    {
        return ZonaGeografica::with(['empresa', 'zonaPadre', 'zonasHijas', 'vendedorAsignado'])->findOrFail($id);
    }

    public function obtenerPorId(int $id): ZonaGeografica
    {
        return ZonaGeografica::findOrFail($id);
    }

    /**
     * @param array<string, mixed> $data
     */
    public function actualizar(ZonaGeografica $zona, array $data): ZonaGeografica
    {
        $zona->update($data);

        return $zona->load(['empresa', 'zonaPadre', 'vendedorAsignado']);
    }

    public function eliminar(ZonaGeografica $zona): void
    {
        $zona->update([
            'activa' => false,
            'eliminado' => true,
        ]);
    }
}
