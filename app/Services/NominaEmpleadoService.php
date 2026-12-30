<?php

declare(strict_types=1);

namespace App\Services;

use App\Exceptions\BusinessException;
use App\Models\Empleado;
use App\Models\Empresa;
use App\Models\NominaEmpleado;
use App\Models\PeriodoNomina;
use App\Services\Payroll\CostaRicaPayrollCalculatorService;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\Carbon;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;

class NominaEmpleadoService
{
    /** @var list<string> */
    private const array ESTADOS_PERIODO_BLOQUEADOS = ['Cerrado', 'Procesado'];

    private readonly CostaRicaPayrollCalculatorService $calculator;

    public function __construct(?CostaRicaPayrollCalculatorService $calculator = null)
    {
        $this->calculator = $calculator ?? new CostaRicaPayrollCalculatorService();
    }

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

        /** @var object{total_empleados: int|string|null, total_bruto: string|int|float|null, total_devengado: string|int|float|null, total_ccss: string|int|float|null, total_renta: string|int|float|null, total_deducciones: string|int|float|null, total_neto: string|int|float|null}|null $agg */
        $agg = NominaEmpleado::query()
            ->where('periodo_nomina_id', $periodoId)
            ->where('eliminado', false)
            ->selectRaw(
                'COUNT(*) as total_empleados, '
                . 'COALESCE(SUM(salario_bruto), 0) as total_bruto, '
                . 'COALESCE(SUM(total_devengado), 0) as total_devengado, '
                . 'COALESCE(SUM(deducciones_ccss), 0) as total_ccss, '
                . 'COALESCE(SUM(deducciones_impuesto_renta), 0) as total_renta, '
                . 'COALESCE(SUM(total_deducciones), 0) as total_deducciones, '
                . 'COALESCE(SUM(salario_neto), 0) as total_neto'
            )
            ->first();

        $totalBruto = bcadd(sprintf('%.2f', (float) ($agg->total_bruto ?? 0)), '0', 2);
        $totalDevengado = bcadd(sprintf('%.2f', (float) ($agg->total_devengado ?? 0)), '0', 2);
        $totalCcss = bcadd(sprintf('%.2f', (float) ($agg->total_ccss ?? 0)), '0', 2);
        $totalRenta = bcadd(sprintf('%.2f', (float) ($agg->total_renta ?? 0)), '0', 2);
        $totalDeducciones = bcadd(sprintf('%.2f', (float) ($agg->total_deducciones ?? 0)), '0', 2);
        $totalNeto = bcadd(sprintf('%.2f', (float) ($agg->total_neto ?? 0)), '0', 2);

        return [
            'periodo_nomina_id' => $periodo->id,
            'total_empleados' => (int) ($agg->total_empleados ?? 0),
            'total_salario_bruto' => (float) $totalBruto,
            'total_devengado' => (float) $totalDevengado,
            'total_deducciones_ccss' => (float) $totalCcss,
            'total_deducciones_renta' => (float) $totalRenta,
            'total_deducciones' => (float) $totalDeducciones,
            'total_salario_neto' => (float) $totalNeto,
        ];
    }

    /**
     * Calcula el Aguinaldo (Ley 2412 CR: 1/12 de salarios devengados dic–nov, 100% exento).
     *
     * @param array<string, mixed> $params
     * @return array<string, mixed>
     */
    public function calcularAguinaldoEmpleado(int $empresaId, int $empleadoId, array $params = []): array
    {
        /** @var Empleado $empleado */
        $empleado = Empleado::withoutGlobalScopes()
            ->where('empresa_id', $empresaId)
            ->where('eliminado', false)
            ->findOrFail($empleadoId);

        $anio = (int) ($params['anio'] ?? now('America/Costa_Rica')->year);
        $desde = sprintf('%04d-12-01', $anio - 1);
        $hasta = sprintf('%04d-11-30', $anio);

        $fuente = 'historico_nominas';
        /** @var array<int, string|int|float> $salarios */
        $salarios = [];

        if (is_array($params['salarios_mensuales'] ?? null) && $params['salarios_mensuales'] !== []) {
            $salarios = array_values($params['salarios_mensuales']);
            $fuente = 'parametro_manual';
        } else {
            /** @var array<int, string> $historicos */
            $historicos = NominaEmpleado::withoutGlobalScopes()
                ->join('periodos_nomina', 'nomina_empleados.periodo_nomina_id', '=', 'periodos_nomina.id')
                ->where('nomina_empleados.empresa_id', $empresaId)
                ->where('nomina_empleados.empleado_id', $empleado->id)
                ->where('nomina_empleados.eliminado', false)
                ->whereDate('periodos_nomina.fecha_fin', '>=', $desde)
                ->whereDate('periodos_nomina.fecha_fin', '<=', $hasta)
                ->pluck('nomina_empleados.total_devengado')
                ->map(static fn (mixed $v): string => (string) $v)
                ->all();

            if ($historicos !== []) {
                $salarios = $historicos;
            } else {
                $meses = isset($params['meses_trabajados'])
                    ? max(1, min(12, (int) $params['meses_trabajados']))
                    : $this->calcularMesesEnPeriodoAguinaldo($empleado, $desde, $hasta);
                $salarios = array_fill(0, $meses, (string) ($empleado->salario ?? '0.00'));
                $fuente = 'proyeccion_salario_base';
            }
        }

        $calculo = $this->calculator->calcularAguinaldo($salarios);

        return [
            'empleado_id' => $empleado->id,
            'empleado_nombre' => $empleado->nombre_completo,
            'anio' => $anio,
            'periodo_legal' => ['desde' => $desde, 'hasta' => $hasta],
            'fuente_calculo' => $fuente,
            'periodos_considerados' => count($salarios),
            ...$calculo,
        ];
    }

    /**
     * Calcula días y monto de vacaciones acumuladas (Art. 153 Código de Trabajo CR).
     *
     * @param array<string, mixed> $params
     * @return array<string, mixed>
     */
    public function calcularVacacionesEmpleado(int $empresaId, int $empleadoId, array $params = []): array
    {
        /** @var Empleado $empleado */
        $empleado = Empleado::withoutGlobalScopes()
            ->where('empresa_id', $empresaId)
            ->where('eliminado', false)
            ->findOrFail($empleadoId);

        $fechaCorte = isset($params['fecha_corte'])
            ? Carbon::parse((string) $params['fecha_corte'])
            : Carbon::now('America/Costa_Rica');

        $meses = isset($params['meses_trabajados'])
            ? (int) $params['meses_trabajados']
            : $this->calcularMesesAntiguedad($empleado, $fechaCorte);

        $salario = isset($params['salario_mensual'])
            ? (string) $params['salario_mensual']
            : (string) ($empleado->salario ?? '0.00');

        $diasDisfrutados = (string) ($params['dias_disfrutados'] ?? '0');

        $calculo = $this->calculator->calcularVacaciones($salario, $meses, $diasDisfrutados);

        return [
            'empleado_id' => $empleado->id,
            'empleado_nombre' => $empleado->nombre_completo,
            'fecha_corte' => $fechaCorte->toDateString(),
            'meses_trabajados' => $meses,
            ...$calculo,
        ];
    }

    /**
     * Calcula liquidación laboral completa (Preaviso Art. 28 + Cesantía Art. 29 tope 8 años + prestaciones proporcionales opcionales).
     *
     * @param array<string, mixed> $params
     * @return array<string, mixed>
     */
    public function calcularLiquidacionEmpleado(int $empresaId, int $empleadoId, array $params = []): array
    {
        /** @var Empleado $empleado */
        $empleado = Empleado::withoutGlobalScopes()
            ->where('empresa_id', $empresaId)
            ->where('eliminado', false)
            ->findOrFail($empleadoId);

        $fechaSalida = isset($params['fecha_salida'])
            ? Carbon::parse((string) $params['fecha_salida'])
            : Carbon::now('America/Costa_Rica');

        $mesesAntiguedad = isset($params['meses_antiguedad'])
            ? (int) $params['meses_antiguedad']
            : $this->calcularMesesAntiguedad($empleado, $fechaSalida);

        $salarioPromedio = isset($params['salario_promedio_mensual'])
            ? (string) $params['salario_promedio_mensual']
            : (string) ($empleado->salario ?? '0.00');

        $conResponsabilidad = (bool) ($params['con_responsabilidad_patronal'] ?? true);
        $preavisoTrabajado = (bool) ($params['preaviso_trabajado'] ?? false);

        $liquidacion = $this->calculator->calcularLiquidacion(
            $salarioPromedio,
            $mesesAntiguedad,
            $fechaSalida,
            $conResponsabilidad,
            $preavisoTrabajado
        );

        $incluirProporcionales = (bool) ($params['incluir_prestaciones_proporcionales'] ?? true);
        $aguinaldoProporcional = '0.00';
        $vacacionesPendientes = '0.00';

        if ($incluirProporcionales) {
            $aguinaldo = $this->calcularAguinaldoEmpleado($empresaId, $empleado->id, [
                'anio' => $fechaSalida->year,
            ]);
            $vacaciones = $this->calcularVacacionesEmpleado($empresaId, $empleado->id, [
                'salario_mensual' => $salarioPromedio,
                'meses_trabajados' => $mesesAntiguedad,
                'dias_disfrutados' => (string) ($params['dias_vacaciones_disfrutados'] ?? '0'),
                'fecha_corte' => $fechaSalida->toDateString(),
            ]);

            /** @var numeric-string $agNeto */
            $agNeto = (string) $aguinaldo['aguinaldo_neto'];
            /** @var numeric-string $vacMonto */
            $vacMonto = (string) $vacaciones['monto_vacaciones'];
            $aguinaldoProporcional = $agNeto;
            $vacacionesPendientes = $vacMonto;
        }

        /** @var numeric-string $baseTotal */
        $baseTotal = (string) $liquidacion['total_liquidacion'];
        $granTotal = bcadd(bcadd($baseTotal, $aguinaldoProporcional, 2), $vacacionesPendientes, 2);

        return [
            'empleado_id' => $empleado->id,
            'empleado_nombre' => $empleado->nombre_completo,
            'fecha_salida' => $fechaSalida->toDateString(),
            'meses_antiguedad' => $mesesAntiguedad,
            'con_responsabilidad_patronal' => $conResponsabilidad,
            'preaviso_trabajado' => $preavisoTrabajado,
            ...$liquidacion,
            'aguinaldo_proporcional' => $aguinaldoProporcional,
            'vacaciones_pendientes' => $vacacionesPendientes,
            'gran_total_liquidacion' => $granTotal,
        ];
    }

    /**
     * Genera la colilla de pago individual en PDF mediante DomPDF + plantilla Blade `reports.colilla_nomina`.
     *
     * @return array{filename: string, content: string}
     */
    public function generarColillaPdf(int $empresaId, int $nominaEmpleadoId): array
    {
        /** @var NominaEmpleado $nomina */
        $nomina = NominaEmpleado::withoutGlobalScopes()
            ->where('empresa_id', $empresaId)
            ->where('eliminado', false)
            ->with(['empleado', 'periodoNomina'])
            ->findOrFail($nominaEmpleadoId);

        /** @var Empresa $empresa */
        $empresa = Empresa::findOrFail($empresaId);

        $pdf = Pdf::loadView('reports.colilla_nomina', [
            'empresa' => $empresa,
            'empleado' => $nomina->empleado,
            'periodo' => $nomina->periodoNomina,
            'nomina' => $nomina,
        ])->setPaper('letter', 'portrait');

        return [
            'filename' => "colilla-nomina-{$nomina->id}.pdf",
            'content' => $pdf->output(),
        ];
    }

    private function calcularMesesAntiguedad(Empleado $empleado, Carbon $fechaCorte): int
    {
        $rawIngreso = $empleado->getAttribute('fecha_ingreso');
        if (! $rawIngreso instanceof \Carbon\CarbonInterface) {
            return 0;
        }

        if ($rawIngreso->greaterThan($fechaCorte)) {
            return 0;
        }

        return max(0, (int) $rawIngreso->diffInMonths($fechaCorte));
    }

    private function calcularMesesEnPeriodoAguinaldo(Empleado $empleado, string $desde, string $hasta): int
    {
        $inicio = Carbon::parse($desde);
        $fin = Carbon::parse($hasta);
        $rawIngreso = $empleado->getAttribute('fecha_ingreso');

        if ($rawIngreso instanceof \Carbon\CarbonInterface && $rawIngreso->greaterThan($inicio)) {
            $inicio = $rawIngreso->copy();
        }

        if ($inicio->greaterThan($fin)) {
            return 1;
        }

        return max(1, min(12, (int) ceil($inicio->diffInDays($fin) / 30)));
    }
}
