<?php

declare(strict_types=1);

namespace App\Services;

use App\Exceptions\BusinessException;
use App\Models\PagoNomina;
use Illuminate\Support\Facades\DB;

class PagoNominaService
{
    /**
     * @param array<string, mixed> $filtros
     * @return \Illuminate\Contracts\Pagination\LengthAwarePaginator<int, PagoNomina>
     */
    public function listar(int $empresaId, array $filtros = [], int $perPage = 15): \Illuminate\Contracts\Pagination\LengthAwarePaginator
    {
        $query = PagoNomina::where('empresa_id', $empresaId)
            ->where('eliminado', 0)
            ->with(['empleado', 'periodoNomina', 'metodoPago']);

        if (!empty($filtros['empleado_id'])) {
            $query->where('empleado_id', $filtros['empleado_id']);
        }
        if (!empty($filtros['periodo_nomina_id'])) {
            $query->where('periodo_nomina_id', $filtros['periodo_nomina_id']);
        }
        if (!empty($filtros['estado'])) {
            $query->where('estado', $filtros['estado']);
        }
        if (!empty($filtros['desde']) && !empty($filtros['hasta'])) {
            $query->whereBetween('fecha_pago', [$filtros['desde'], $filtros['hasta']]);
        }

        return $query->orderByDesc('id')->paginate($perPage);
    }

    public function obtener(int $empresaId, int $id): PagoNomina
    {
        return PagoNomina::where('empresa_id', $empresaId)
            ->where('eliminado', 0)
            ->with(['empleado', 'periodoNomina', 'metodoPago'])
            ->findOrFail($id);
    }

    /**
     * @param array<string, mixed> $data
     */
    public function crear(array $data, int $empresaId): PagoNomina
    {
        return DB::transaction(static function () use ($data, $empresaId): PagoNomina {
            $pago = PagoNomina::createForTenant($empresaId, [
                ...$data,
                'estado' => $data['estado'] ?? 'pendiente',
                'activo' => 1,
            ]);

            return $pago->load(['empleado', 'periodoNomina', 'metodoPago']);
        });
    }

    /**
     * @param array<string, mixed> $data
     */
    public function actualizar(PagoNomina $pago, array $data): PagoNomina
    {
        if (strtolower((string) $pago->estado) === 'pagado') {
            throw new BusinessException('No se puede modificar un pago de nómina que ya fue marcado como pagado.');
        }

        return DB::transaction(static function () use ($pago, $data): PagoNomina {
            $pago->update($data);

            return $pago->fresh(['empleado', 'periodoNomina', 'metodoPago']) ?? $pago;
        });
    }

    public function eliminar(PagoNomina $pago): bool
    {
        if (strtolower((string) $pago->estado) === 'pagado') {
            throw new BusinessException('No se puede eliminar un pago de nómina que ya fue marcado como pagado.');
        }

        return DB::transaction(static function () use ($pago): bool {
            $pago->update([
                'eliminado' => 1,
                'activo' => 0,
            ]);

            return true;
        });
    }

    public function marcarPagado(PagoNomina $pago, mixed $fechaPago = null): PagoNomina
    {
        return DB::transaction(static function () use ($pago, $fechaPago): PagoNomina {
            $pago->update([
                'estado' => 'pagado',
                'fecha_pago' => $fechaPago ?? now(),
            ]);

            return $pago->fresh(['empleado', 'periodoNomina', 'metodoPago']) ?? $pago;
        });
    }

    /**
     * @return \Illuminate\Contracts\Pagination\LengthAwarePaginator<int, PagoNomina>
     */
    public function porEmpleado(int $empresaId, int $empleadoId, int $perPage = 15): \Illuminate\Contracts\Pagination\LengthAwarePaginator
    {
        return PagoNomina::where('empresa_id', $empresaId)
            ->where('empleado_id', $empleadoId)
            ->where('eliminado', 0)
            ->with(['periodoNomina', 'metodoPago'])
            ->orderByDesc('fecha_pago')
            ->paginate($perPage);
    }

    /**
     * @return \Illuminate\Database\Eloquent\Collection<int, PagoNomina>
     */
    public function resumenPorMetodoPago(int $empresaId, ?int $periodoNominaId = null): \Illuminate\Database\Eloquent\Collection
    {
        $query = PagoNomina::where('pagos_nomina.empresa_id', $empresaId)->where('pagos_nomina.eliminado', 0);

        if ($periodoNominaId !== null) {
            $query->where('pagos_nomina.periodo_nomina_id', $periodoNominaId);
        }

        return $query->join('formas_pago', 'pagos_nomina.metodo_pago_id', '=', 'formas_pago.id')
            ->selectRaw('formas_pago.id, formas_pago.nombre as metodo_pago, COUNT(*) as total_pagos, SUM(monto_neto_pagado) as total_monto')
            ->groupBy('formas_pago.id', 'formas_pago.nombre')
            ->get();
    }

    /**
     * @return \Illuminate\Database\Eloquent\Collection<int, PagoNomina>
     */
    public function totalesPorPeriodo(int $empresaId, ?int $anio = null): \Illuminate\Database\Eloquent\Collection
    {
        $query = PagoNomina::where('pagos_nomina.empresa_id', $empresaId)->where('pagos_nomina.eliminado', 0);

        if ($anio !== null) {
            $query->whereYear('pagos_nomina.fecha_pago', $anio);
        }

        return $query->join('periodos_nomina', 'pagos_nomina.periodo_nomina_id', '=', 'periodos_nomina.id')
            ->selectRaw('periodos_nomina.id as periodo_id, periodos_nomina.nombre_periodo, periodos_nomina.fecha_inicio, periodos_nomina.fecha_fin, COUNT(*) as total_empleados, SUM(monto_bruto) as total_bruto, SUM(total_deducciones) as total_deducciones, SUM(monto_neto_pagado) as total_neto')
            ->groupBy('periodos_nomina.id', 'periodos_nomina.nombre_periodo', 'periodos_nomina.fecha_inicio', 'periodos_nomina.fecha_fin')
            ->orderByDesc('periodos_nomina.fecha_inicio')
            ->get();
    }
}
