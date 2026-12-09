<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\PlanillaCcss;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;

class PlanillaCcssService
{
    /**
     * @param array<string, mixed> $filtros
     * @return LengthAwarePaginator<int, PlanillaCcss>
     */
    public function listar(int $empresaId, array $filtros = [], int $perPage = 20): LengthAwarePaginator
    {
        $query = PlanillaCcss::query()
            ->where('empresa_id', $empresaId)
            ->where('eliminado', false)
            ->with(['periodoNomina']);

        if (!empty($filtros['estado'])) {
            $query->where('estado', $filtros['estado']);
        }

        if (!empty($filtros['periodo'])) {
            $query->porPeriodo((string) $filtros['periodo']);
        }

        if (!empty($filtros['fecha_desde'])) {
            $query->where('fecha_generacion', '>=', $filtros['fecha_desde']);
        }

        if (!empty($filtros['fecha_hasta'])) {
            $query->where('fecha_generacion', '<=', $filtros['fecha_hasta']);
        }

        return $query->orderBy('periodo', 'desc')->paginate($perPage);
    }

    /**
     * @param array<string, mixed> $data
     */
    public function crear(int $empresaId, array $data): PlanillaCcss
    {
        return DB::transaction(static function () use ($empresaId, $data): PlanillaCcss {
            $data['empresa_id'] = $empresaId;
            $data['estado'] = $data['estado'] ?? 'borrador';

            return PlanillaCcss::create($data);
        });
    }

    /**
     * @param array<string, mixed> $data
     */
    public function actualizar(PlanillaCcss $planillaCcss, array $data): PlanillaCcss
    {
        return DB::transaction(static function () use ($planillaCcss, $data): PlanillaCcss {
            $planillaCcss->update($data);

            return $planillaCcss->fresh() ?? $planillaCcss;
        });
    }

    public function eliminar(PlanillaCcss $planillaCcss): bool
    {
        return (bool) $planillaCcss->update(['eliminado' => true]);
    }
}
