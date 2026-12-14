<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\TipoComprobanteFe;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

/**
 * Servicio para Tipos de Comprobante FE (Regla 2).
 */
class TipoComprobanteFeService
{
    /**
     * @param array<string, mixed> $filtros
     * @return LengthAwarePaginator<int, TipoComprobanteFe>
     */
    public function listar(array $filtros = [], int $perPage = 15): LengthAwarePaginator
    {
        $query = TipoComprobanteFe::where('eliminado', false);

        if (!empty($filtros['search']) && is_string($filtros['search'])) {
            $search = $filtros['search'];
            $query->where(function ($q) use ($search): void {
                $q->where('nombre', 'like', "%{$search}%")
                    ->orWhere('codigo_dgt', 'like', "%{$search}%")
                    ->orWhere('descripcion', 'like', "%{$search}%");
            });
        }

        if (array_key_exists('activo', $filtros) || array_key_exists('activos', $filtros)) {
            $esActivo = filter_var($filtros['activo'] ?? false, FILTER_VALIDATE_BOOLEAN)
                || filter_var($filtros['activos'] ?? false, FILTER_VALIDATE_BOOLEAN);
            if ($esActivo) {
                $query->activos();
            } else {
                $query->where('activo', false);
            }
        }

        if (!empty($filtros['requiere_referencia']) && filter_var($filtros['requiere_referencia'], FILTER_VALIDATE_BOOLEAN)) {
            $query->queRequierenReferencia();
        }
        if (!empty($filtros['permite_exportacion']) && filter_var($filtros['permite_exportacion'], FILTER_VALIDATE_BOOLEAN)) {
            $query->permiteExportacion();
        }
        if (!empty($filtros['codigo_dgt'])) {
            $query->porCodigo($filtros['codigo_dgt']);
        }

        return $query->orderBy('codigo_dgt', 'asc')->paginate($perPage);
    }

    /**
     * @param array<string, mixed> $data
     */
    public function crear(array $data): TipoComprobanteFe
    {
        return TipoComprobanteFe::create($data);
    }

    public function obtener(int $id): TipoComprobanteFe
    {
        return TipoComprobanteFe::findOrFail($id);
    }

    /**
     * @param array<string, mixed> $data
     */
    public function actualizar(TipoComprobanteFe $tipoComprobante, array $data): TipoComprobanteFe
    {
        $tipoComprobante->update($data);

        return $tipoComprobante;
    }

    public function eliminar(TipoComprobanteFe $tipoComprobante): void
    {
        $tipoComprobante->update([
            'activo' => false,
            'eliminado' => true,
        ]);
    }
}
