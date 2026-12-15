<?php

declare(strict_types=1);

namespace App\Services;

use App\Exceptions\BusinessException;
use App\Models\Empleado;
use App\Models\NominaEmpleado;
use App\Models\PeriodoNomina;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;

class NominaEmpleadoService
{
    /** @var list<string> */
    private const array ESTADOS_PERIODO_BLOQUEADOS = ['Cerrado', 'Procesado'];

    /**
     * @param array<string, mixed> $data
     */
    public function crear(array $data): NominaEmpleado
    {
        return DB::transaction(static function () use ($data): NominaEmpleado {
            $periodo = PeriodoNomina::findOrFail((int) $data['periodo_nomina_id']);
            if (in_array((string) $periodo->estado, self::ESTADOS_PERIODO_BLOQUEADOS, true)) {
                throw new BusinessException(
                    "No se pueden agregar registros de nómina a un período en estado '{$periodo->estado}'."
                );
            }

            $exists = NominaEmpleado::where('periodo_nomina_id', $periodo->id)
                ->where('empleado_id', (int) $data['empleado_id'])
                ->where('activo', true)
                ->where('eliminado', false)
                ->exists();

            if ($exists) {
                throw new BusinessException('Ya existe una nómina activa para este empleado en este periodo');
            }

            $data['horas_extras'] = $data['horas_extras'] ?? '0.00';
            $data['monto_horas_extras'] = $data['monto_horas_extras'] ?? '0.00';
            $data['bonificaciones'] = $data['bonificaciones'] ?? '0.00';
            $data['deducciones_ccss'] = $data['deducciones_ccss'] ?? '0.00';
            $data['deducciones_impuesto_renta'] = $data['deducciones_impuesto_renta'] ?? '0.00';
            $data['otras_deducciones'] = $data['otras_deducciones'] ?? '0.00';

            $nomina = NominaEmpleado::createForTenant((int) $periodo->empresa_id, $data);

            return $nomina->load(['periodoNomina', 'empleado']);
        });
    }

    /**
     * @param array<string, mixed> $data
     */
    public function actualizar(NominaEmpleado $nomina, array $data): NominaEmpleado
    {
        $periodo = $nomina->periodoNomina;
        if ($periodo !== null && in_array((string) $periodo->estado, self::ESTADOS_PERIODO_BLOQUEADOS, true)) {
            throw new BusinessException(
                "No se puede modificar una nómina perteneciente a un período en estado '{$periodo->estado}'."
            );
        }

        return DB::transaction(static function () use ($nomina, $data): NominaEmpleado {
            $nomina->update($data);

            return $nomina->fresh(['periodoNomina', 'empleado']) ?? $nomina;
        });
    }

    public function eliminar(NominaEmpleado $nomina): bool
    {
        $periodo = $nomina->periodoNomina;
        if ($periodo !== null && in_array((string) $periodo->estado, self::ESTADOS_PERIODO_BLOQUEADOS, true)) {
            throw new BusinessException(
                "No se puede eliminar una nómina perteneciente a un período en estado '{$periodo->estado}'."
            );
        }

        return DB::transaction(static function () use ($nomina): bool {
            $nomina->update([
                'eliminado' => true,
                'activo' => false,
            ]);

            return true;
        });
    }

    /**
     * @return LengthAwarePaginator<int, NominaEmpleado>
     */
    public function porPeriodo(int $periodoId, int $perPage = 15): LengthAwarePaginator
    {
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
     * Resumen consolidado de nómina en `bcmath` para un período específico.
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

        $totalBruto = '0.00';
        $totalDevengado = '0.00';
        $totalCcss = '0.00';
        $totalRenta = '0.00';
        $totalDeducciones = '0.00';
        $totalNeto = '0.00';

        foreach ($registros as $nomina) {
            /** @var numeric-string $bruto */
            $bruto = bcadd((string) ($nomina->salario_bruto ?? '0'), '0', 2);
            /** @var numeric-string $devengado */
            $devengado = bcadd((string) ($nomina->total_devengado ?? '0'), '0', 2);
            /** @var numeric-string $ccss */
            $ccss = bcadd((string) ($nomina->deducciones_ccss ?? '0'), '0', 2);
            /** @var numeric-string $renta */
            $renta = bcadd((string) ($nomina->deducciones_impuesto_renta ?? '0'), '0', 2);
            /** @var numeric-string $deducciones */
            $deducciones = bcadd((string) ($nomina->total_deducciones ?? '0'), '0', 2);
            /** @var numeric-string $neto */
            $neto = bcadd((string) ($nomina->salario_neto ?? '0'), '0', 2);

            $totalBruto = bcadd($totalBruto, $bruto, 2);
            $totalDevengado = bcadd($totalDevengado, $devengado, 2);
            $totalCcss = bcadd($totalCcss, $ccss, 2);
            $totalRenta = bcadd($totalRenta, $renta, 2);
            $totalDeducciones = bcadd($totalDeducciones, $deducciones, 2);
            $totalNeto = bcadd($totalNeto, $neto, 2);
        }

        return [
            'periodo_nomina_id' => $periodo->id,
            'total_empleados' => $registros->count(),
            'total_salario_bruto' => (float) $totalBruto,
            'total_devengado' => (float) $totalDevengado,
            'total_deducciones_ccss' => (float) $totalCcss,
            'total_deducciones_renta' => (float) $totalRenta,
            'total_deducciones' => (float) $totalDeducciones,
            'total_salario_neto' => (float) $totalNeto,
        ];
    }
}
