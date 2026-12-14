<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\ReporteProgramado;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

/**
 * Servicio para Reportes Programados (Regla 2).
 */
class ReporteProgramadoService
{
    /**
     * @return LengthAwarePaginator<int, ReporteProgramado>
     */
    public function listar(int $empresaId, int $perPage = 15): LengthAwarePaginator
    {
        return ReporteProgramado::where('empresa_id', $empresaId)
            ->where('activo', true)
            ->where('eliminado', false)
            ->with('usuario:id,nombre,apellidos')
            ->orderBy('creado_en', 'desc')
            ->paginate($perPage);
    }

    /**
     * @param array<string, mixed> $validated
     */
    public function crear(int $empresaId, int $usuarioId, array $validated): ReporteProgramado
    {
        unset($validated['empresa_id']);

        $reporte = new ReporteProgramado();
        $reporte->fill([
            ...$validated,
            'usuario_id' => $usuarioId,
        ]);
        $reporte->empresa_id = max(0, $empresaId);
        $reporte->save();

        return $reporte->load('usuario:id,nombre,apellidos');
    }

    public function obtener(int $id): ReporteProgramado
    {
        return ReporteProgramado::with('usuario:id,nombre,apellidos')->findOrFail($id);
    }

    /**
     * @param array<string, mixed> $validated
     */
    public function actualizar(int $id, array $validated): ReporteProgramado
    {
        $reporte = ReporteProgramado::findOrFail($id);
        $reporte->update($validated);

        return $reporte->fresh('usuario:id,nombre,apellidos') ?? $reporte;
    }

    public function eliminar(int $id): void
    {
        $reporte = ReporteProgramado::findOrFail($id);
        $reporte->delete();
    }
}
