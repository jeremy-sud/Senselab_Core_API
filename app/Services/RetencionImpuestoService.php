<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\RetencionImpuesto;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;

/**
 * Servicio para Retenciones de Impuestos (Regla 2).
 */
class RetencionImpuestoService
{
    /**
     * @param array<string, mixed> $filtros
     * @return LengthAwarePaginator<int, RetencionImpuesto>
     */
    public function listar(int $empresaId, array $filtros = [], int $perPage = 15): LengthAwarePaginator
    {
        $query = RetencionImpuesto::with(['empresa', 'proveedor'])
            ->where('empresa_id', $empresaId)
            ->where('eliminado', false);

        if (!empty($filtros['search']) && is_string($filtros['search'])) {
            $search = $filtros['search'];
            $query->where(function ($q) use ($search): void {
                $q->where('numero_comprobante', 'like', "%{$search}%")
                    ->orWhere('notas', 'like', "%{$search}%")
                    ->orWhereHas('proveedor', static function ($sq) use ($search): void {
                        $sq->where('nombre', 'like', "%{$search}%");
                    });
            });
        }

        if (!empty($filtros['proveedor_id'])) {
            $query->where('proveedor_id', $filtros['proveedor_id']);
        }
        if (!empty($filtros['tipo_retencion'])) {
            $query->porTipo($filtros['tipo_retencion']);
        }
        if (!empty($filtros['declaradas']) && filter_var($filtros['declaradas'], FILTER_VALIDATE_BOOLEAN)) {
            $query->declaradas();
        }
        if (!empty($filtros['pendientes_declaracion']) && filter_var($filtros['pendientes_declaracion'], FILTER_VALIDATE_BOOLEAN)) {
            $query->pendientesDeclaracion();
        }

        $periodoValue = $filtros['periodo_declaracion'] ?? $filtros['periodo'] ?? null;
        if (!empty($periodoValue)) {
            $query->porPeriodo($periodoValue);
        }

        if (!empty($filtros['fecha_desde'])) {
            $query->where('fecha_retencion', '>=', $filtros['fecha_desde']);
        }
        if (!empty($filtros['fecha_hasta'])) {
            $query->where('fecha_retencion', '<=', $filtros['fecha_hasta']);
        }
        if (isset($filtros['monto_minimo']) && $filtros['monto_minimo'] !== '') {
            $query->where('monto_retenido', '>=', $filtros['monto_minimo']);
        }

        return $query->orderBy('fecha_retencion', 'desc')
            ->orderBy('created_at', 'desc')
            ->paginate($perPage);
    }

    /**
     * @param array<string, mixed> $data
     */
    public function crear(int $empresaId, array $data): RetencionImpuesto
    {
        return DB::transaction(static function () use ($empresaId, $data): RetencionImpuesto {
            if (!isset($data['monto_retenido']) && isset($data['monto_base'], $data['porcentaje_retencion'])) {
                $base = number_format((float) $data['monto_base'], 4, '.', '');
                $porcentaje = number_format((float) $data['porcentaje_retencion'], 4, '.', '');
                $data['monto_retenido'] = (float) bcdiv(bcmul($base, $porcentaje, 4), '100', 2);
            }

            unset($data['empresa_id']);
            $retencion = new RetencionImpuesto();
            $retencion->fill($data);
            $retencion->empresa_id = max(0, $empresaId);
            $retencion->save();

            return $retencion->load(['empresa', 'proveedor']);
        });
    }

    public function obtener(int $id): RetencionImpuesto
    {
        return RetencionImpuesto::with(['empresa', 'proveedor'])->findOrFail($id);
    }

    /**
     * @param array<string, mixed> $data
     */
    public function actualizar(RetencionImpuesto $retencion, array $data): RetencionImpuesto
    {
        return DB::transaction(static function () use ($retencion, $data): RetencionImpuesto {
            if ((isset($data['monto_base']) || isset($data['porcentaje_retencion'])) && !isset($data['monto_retenido'])) {
                $base = number_format((float) ($data['monto_base'] ?? $retencion->monto_base), 4, '.', '');
                $porcentaje = number_format((float) ($data['porcentaje_retencion'] ?? $retencion->porcentaje_retencion), 4, '.', '');
                $data['monto_retenido'] = (float) bcdiv(bcmul($base, $porcentaje, 4), '100', 2);
            }

            $retencion->update($data);

            return $retencion->load(['empresa', 'proveedor']);
        });
    }

    public function eliminar(RetencionImpuesto $retencion): void
    {
        $retencion->update(['eliminado' => true]);
    }

    public function marcarComoDeclarada(RetencionImpuesto $retencion): RetencionImpuesto
    {
        $retencion->marcarComoDeclarada();

        return $retencion;
    }
}
