<?php

declare(strict_types=1);

namespace App\Services;

use App\Exceptions\BusinessException;
use App\Models\PlanillaCcss;
use App\Services\Payroll\SicereExportService;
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
}
