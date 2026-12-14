<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\AuditoriaActividad;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

/**
 * Servicio de consultas, estadísticas (compatibles con MySQL ONLY_FULL_GROUP_BY)
 * y exportación CSV segura de AuditoriaActividad (Regla 2).
 */
class AuditoriaActividadService
{
    /**
     * @param array<string, mixed> $filtros
     * @return LengthAwarePaginator<int, AuditoriaActividad>
     */
    public function listar(array $filtros = [], int $perPage = 15): LengthAwarePaginator
    {
        $query = AuditoriaActividad::with(['usuario', 'empresa']);

        if (!empty($filtros['usuario_id'])) {
            $query->porUsuario($filtros['usuario_id']);
        }
        if (!empty($filtros['accion'])) {
            $query->accion($filtros['accion']);
        }
        if (!empty($filtros['tabla'])) {
            $query->tabla($filtros['tabla']);
        }
        if (!empty($filtros['fecha_inicio']) && !empty($filtros['fecha_fin'])) {
            $query->entreFechas($filtros['fecha_inicio'], $filtros['fecha_fin']);
        }

        $auditorias = $query->orderBy('id', 'desc')->paginate($perPage);

        $auditorias->getCollection()->transform(static function (AuditoriaActividad $auditoria): AuditoriaActividad {
            $auditoria->setAttribute('cambios', $auditoria->cambios);
            return $auditoria;
        });

        return $auditorias;
    }

    public function obtener(string|int $id): AuditoriaActividad
    {
        $auditoria = AuditoriaActividad::with(['usuario', 'empresa'])->findOrFail($id);
        $auditoria->setAttribute('cambios', $auditoria->cambios);

        return $auditoria;
    }

    /**
     * Calcula estadísticas clonando el builder en cada agregación para evitar fallos
     * de ONLY_FULL_GROUP_BY en MySQL 8.0.
     *
     * @return array<string, mixed>
     */
    public function estadisticas(?string $fechaInicio = null, ?string $fechaFin = null): array
    {
        $baseQuery = AuditoriaActividad::query();

        if ($fechaInicio !== null && $fechaFin !== null && $fechaInicio !== '' && $fechaFin !== '') {
            $baseQuery->entreFechas($fechaInicio, $fechaFin);
        }

        $topUsersRows = (clone $baseQuery)
            ->with('usuario')
            ->selectRaw('usuario_id, COUNT(*) as total')
            ->groupBy('usuario_id')
            ->orderByDesc('total')
            ->limit(10)
            ->get();

        $usuariosMasActivos = [];
        foreach ($topUsersRows as $item) {
            $usuariosMasActivos[] = [
                'usuario' => $item->usuario ? $item->usuario->nombre : 'Usuario eliminado',
                'total' => (int) $item->getAttribute('total'),
            ];
        }

        return [
            'total_actividades' => (clone $baseQuery)->count(),
            'por_accion' => (clone $baseQuery)
                ->selectRaw('accion, COUNT(*) as total')
                ->groupBy('accion')
                ->pluck('total', 'accion'),
            'por_tabla' => (clone $baseQuery)
                ->selectRaw('tabla, COUNT(*) as total')
                ->groupBy('tabla')
                ->orderByDesc('total')
                ->limit(10)
                ->pluck('total', 'tabla'),
            'usuarios_mas_activos' => $usuariosMasActivos,
        ];
    }

    /**
     * Genera exportación CSV neutralizando celdas contra CSV Injection.
     *
     * @param array<string, mixed> $filtros
     */
    public function exportarCsv(array $filtros = []): string
    {
        $query = AuditoriaActividad::with(['usuario', 'empresa']);

        if (!empty($filtros['fecha_inicio']) && !empty($filtros['fecha_fin'])) {
            $query->entreFechas($filtros['fecha_inicio'], $filtros['fecha_fin']);
        }
        if (!empty($filtros['usuario_id'])) {
            $query->porUsuario($filtros['usuario_id']);
        }
        if (!empty($filtros['tabla'])) {
            $query->tabla($filtros['tabla']);
        }

        $auditorias = $query->orderBy('creado_en', 'desc')->get();
        $csv = "ID,Fecha,Usuario,Empresa,Acción,Tabla,Registro ID,IP,User Agent\n";

        foreach ($auditorias as $auditoria) {
            $csv .= sprintf(
                "%d,%s,%s,%s,%s,%s,%s,%s,%s\n",
                $auditoria->id,
                ($auditoria->creado_en ?? now())->format('Y-m-d H:i:s'),
                $this->sanitizeCsvCell($auditoria->usuario ? $auditoria->usuario->nombre : 'N/A'),
                $this->sanitizeCsvCell($auditoria->empresa ? $auditoria->empresa->nombre : 'N/A'),
                $this->sanitizeCsvCell((string) $auditoria->accion),
                $this->sanitizeCsvCell((string) $auditoria->tabla),
                $this->sanitizeCsvCell((string) ($auditoria->registro_id ?? 'N/A')),
                $this->sanitizeCsvCell((string) ($auditoria->ip_address ?? 'N/A')),
                $this->sanitizeCsvCell(str_replace(',', ';', (string) ($auditoria->user_agent ?? 'N/A')))
            );
        }

        return $csv;
    }

    private function sanitizeCsvCell(string $value): string
    {
        $clean = str_replace(["\r", "\n", ','], [' ', ' ', ';'], $value);
        if ($clean !== '' && in_array($clean[0], ['=', '+', '-', '@', "\t"], true)) {
            $clean = "'" . $clean;
        }

        return $clean;
    }
}
