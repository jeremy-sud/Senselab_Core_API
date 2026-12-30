<?php

declare(strict_types=1);

namespace App\Services;

use App\Exceptions\BusinessException;
use App\Models\NominaEmpleado;
use App\Models\PlanillaCcss;
use App\Services\Payroll\SicereExportService;
use App\Support\Money\BcMath;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;

class PlanillaCcssService
{
    /** @var list<string> */
    private const array ESTADOS_INMUTABLES = ['enviada', 'pagada'];

    public function __construct(
        private readonly SicereExportService $sicereExportService
    ) {
    }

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
            $data['estado'] = $data['estado'] ?? 'borrador';

            return PlanillaCcss::createForTenant($empresaId, $data);
        });
    }

    /**
     * Bloquea edición de planillas CCSS ya enviadas o pagadas (DOM-12).
     *
     * @param array<string, mixed> $data
     */
    public function actualizar(PlanillaCcss $planillaCcss, array $data): PlanillaCcss
    {
        if (in_array(strtolower((string) $planillaCcss->estado), self::ESTADOS_INMUTABLES, true)) {
            throw new BusinessException(
                "No se puede modificar una planilla CCSS en estado '{$planillaCcss->estado}'."
            );
        }

        return DB::transaction(static function () use ($planillaCcss, $data): PlanillaCcss {
            $planillaCcss->update($data);

            return $planillaCcss->fresh() ?? $planillaCcss;
        });
    }

    /**
     * Bloquea eliminación de planillas CCSS ya enviadas o pagadas (DOM-12).
     */
    public function eliminar(PlanillaCcss $planillaCcss): bool
    {
        if (in_array(strtolower((string) $planillaCcss->estado), self::ESTADOS_INMUTABLES, true)) {
            throw new BusinessException(
                "No se puede eliminar una planilla CCSS en estado '{$planillaCcss->estado}'."
            );
        }

        return (bool) $planillaCcss->update(['eliminado' => true]);
    }

    /**
     * Genera el archivo plano SICERE (CCSS Costa Rica) para la planilla indicada.
     *
     * @return array{
     *     filename: string,
     *     periodo: string,
     *     total_trabajadores: int,
     *     masa_salarial: string,
     *     total_cuota_obrera: string,
     *     total_cuota_patronal: string,
     *     total_a_pagar: string,
     *     sha256: string,
     *     content: string
     * }
     */
    public function exportarSicere(PlanillaCcss $planillaCcss): array
    {
        return $this->sicereExportService->generarArchivoPlano($planillaCcss);
    }

    /**
     * Genera el resumen anual D-152 (Declaración Anual Resumen de Retenciones de Impuesto Único
     * sobre el Salario Art. 33 LISR Costa Rica) agrupado por empleado en `bcmath` (FASE 67.3).
     *
     * @return array<string, mixed>
     */
    public function generarDeclaracionD152(int $empresaId, int $anio): array
    {
        $desde = "{$anio}-01-01";
        $hasta = "{$anio}-12-31";

        $filas = NominaEmpleado::withoutGlobalScopes()
            ->select([
                'nomina_empleados.empleado_id',
                'empleados.numero_documento',
                'empleados.nombre',
                'empleados.primer_apellido',
                'empleados.segundo_apellido',
            ])
            ->selectRaw('COUNT(nomina_empleados.id) as periodos_reportados')
            ->selectRaw('COALESCE(SUM(nomina_empleados.salario_bruto), 0) as salario_bruto_anual')
            ->selectRaw('COALESCE(SUM(nomina_empleados.total_devengado), 0) as total_devengado_anual')
            ->selectRaw('COALESCE(SUM(nomina_empleados.deducciones_ccss), 0) as total_ccss_obrera_anual')
            ->selectRaw('COALESCE(SUM(nomina_empleados.deducciones_impuesto_renta), 0) as total_impuesto_renta_retenido')
            ->selectRaw('COALESCE(SUM(nomina_empleados.salario_neto), 0) as salario_neto_anual')
            ->join('periodos_nomina', 'nomina_empleados.periodo_nomina_id', '=', 'periodos_nomina.id')
            ->join('empleados', 'nomina_empleados.empleado_id', '=', 'empleados.id')
            ->where('nomina_empleados.empresa_id', $empresaId)
            ->where('nomina_empleados.eliminado', false)
            ->whereDate('periodos_nomina.fecha_fin', '>=', $desde)
            ->whereDate('periodos_nomina.fecha_fin', '<=', $hasta)
            ->groupBy(
                'nomina_empleados.empleado_id',
                'empleados.numero_documento',
                'empleados.nombre',
                'empleados.primer_apellido',
                'empleados.segundo_apellido'
            )
            ->orderBy('empleados.numero_documento')
            ->get();

        $masaSalarialAnual = '0.00';
        $totalRetencionesRenta = '0.00';
        $totalCcssObrera = '0.00';
        /** @var list<array<string, mixed>> $detalle */
        $detalle = [];

        foreach ($filas as $row) {
            $devengado = BcMath::decimal($row->getAttribute('total_devengado_anual') ?? 0, 2);
            $renta = BcMath::decimal($row->getAttribute('total_impuesto_renta_retenido') ?? 0, 2);
            $ccss = BcMath::decimal($row->getAttribute('total_ccss_obrera_anual') ?? 0, 2);
            $bruto = BcMath::decimal($row->getAttribute('salario_bruto_anual') ?? 0, 2);
            $neto = BcMath::decimal($row->getAttribute('salario_neto_anual') ?? 0, 2);

            $masaSalarialAnual = bcadd($masaSalarialAnual, $devengado, 2);
            $totalRetencionesRenta = bcadd($totalRetencionesRenta, $renta, 2);
            $totalCcssObrera = bcadd($totalCcssObrera, $ccss, 2);

            $nombreCompleto = trim(sprintf(
                '%s %s %s',
                (string) ($row->getAttribute('nombre') ?? ''),
                (string) ($row->getAttribute('primer_apellido') ?? ''),
                (string) ($row->getAttribute('segundo_apellido') ?? '')
            ));

            $detalle[] = [
                'empleado_id' => (int) $row->getAttribute('empleado_id'),
                'numero_documento' => (string) ($row->getAttribute('numero_documento') ?? ''),
                'nombre_completo' => $nombreCompleto,
                'periodos_reportados' => (int) ($row->getAttribute('periodos_reportados') ?? 0),
                'salario_bruto_anual' => $bruto,
                'total_devengado_anual' => $devengado,
                'total_ccss_obrera_anual' => $ccss,
                'total_impuesto_renta_retenido' => $renta,
                'salario_neto_anual' => $neto,
            ];
        }

        return [
            'formulario' => 'D-152',
            'descripcion' => 'Declaración Anual Resumen de Retenciones Impuesto Único sobre el Salario (Art. 33 LISR CR)',
            'anio_fiscal' => $anio,
            'fecha_generacion' => now('America/Costa_Rica')->toDateString(),
            'resumen' => [
                'total_empleados' => count($detalle),
                'masa_salarial_anual' => $masaSalarialAnual,
                'total_ccss_obrera_anual' => $totalCcssObrera,
                'total_retenciones_renta_d152' => $totalRetencionesRenta,
            ],
            'empleados' => $detalle,
        ];
    }
}
