<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Empleado;
use App\Models\NominaEmpleado;
use App\Models\PeriodoNomina;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

class NominaEmpleadoService
{
    /**
     * @return LengthAwarePaginator<int, NominaEmpleado>
     */
    public function porPeriodo(int $periodoId, int $perPage = 15): LengthAwarePaginator
    {
        // Garantiza aislamiento multi-tenant validando el período del tenant actual
        PeriodoNomina::findOrFail($periodoId);

        return NominaEmpleado::with(['empleado', 'periodoNomina'])
            ->where('periodo_nomina_id', $periodoId)
            ->where('eliminado', false)
            ->orderBy('id')
            ->paginate($perPage);
    }

    /**
     * @return LengthAwarePaginator<int, NominaEmpleado>
     */
    public function porEmpleado(int $empleadoId, int $perPage = 15): LengthAwarePaginator
    {
        Empleado::findOrFail($empleadoId);

        return NominaEmpleado::with(['empleado', 'periodoNomina'])
            ->where('empleado_id', $empleadoId)
            ->where('eliminado', false)
            ->orderByDesc('id')
            ->paginate($perPage);
    }

    /**
     * Resumen consolidado de nómina para un período específico
     *
     * @return array<string, mixed>
     */
    public function resumenPorPeriodo(int $periodoId): array
    {
        $periodo = PeriodoNomina::findOrFail($periodoId);

        $registros = NominaEmpleado::query()
            ->where('periodo_nomina_id', $periodoId)
            ->where('eliminado', false)
            ->get();

        $totalBruto = 0.0;
        $totalDevengado = 0.0;
        $totalCcss = 0.0;
        $totalRenta = 0.0;
        $totalDeducciones = 0.0;
        $totalNeto = 0.0;

        foreach ($registros as $nomina) {
            $totalBruto += (float) ($nomina->salario_bruto ?? 0);
            $totalDevengado += (float) ($nomina->total_devengado ?? 0);
            $totalCcss += (float) ($nomina->deducciones_ccss ?? 0);
            $totalRenta += (float) ($nomina->deducciones_impuesto_renta ?? 0);
            $totalDeducciones += (float) ($nomina->total_deducciones ?? 0);
            $totalNeto += (float) ($nomina->salario_neto ?? 0);
        }

        return [
            'periodo_nomina_id' => $periodo->id,
            'total_empleados' => $registros->count(),
            'total_salario_bruto' => round($totalBruto, 2),
            'total_devengado' => round($totalDevengado, 2),
            'total_deducciones_ccss' => round($totalCcss, 2),
            'total_deducciones_renta' => round($totalRenta, 2),
            'total_deducciones' => round($totalDeducciones, 2),
            'total_salario_neto' => round($totalNeto, 2),
        ];
    }
}
