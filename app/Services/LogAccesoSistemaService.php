<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\LogAccesoSistema;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

/**
 * Servicio para Logs de Acceso del Sistema (Regla 2).
 */
class LogAccesoSistemaService
{
    /**
     * @param array<string, mixed> $filtros
     * @return LengthAwarePaginator<int, LogAccesoSistema>
     */
    public function listar(array $filtros = [], int $perPage = 50): LengthAwarePaginator
    {
        $query = LogAccesoSistema::with('usuario');

        if (!empty($filtros['tipo_evento'])) {
            $query->where('tipo_evento', $filtros['tipo_evento']);
        }
        if (!empty($filtros['usuario_id'])) {
            $query->porUsuario($filtros['usuario_id']);
        }
        if (!empty($filtros['ip_address'])) {
            $query->porIP($filtros['ip_address']);
        }

        $dias = (int) ($filtros['dias'] ?? 30);
        $query->ultimos($dias);

        return $query->orderBy('creado_en', 'desc')->paginate($perPage);
    }

    /**
     * @param array<string, mixed> $data
     */
    public function crear(array $data): LogAccesoSistema
    {
        return LogAccesoSistema::create($data);
    }

    /**
     * @param array<string, mixed> $data
     */
    public function actualizar(LogAccesoSistema $log, array $data): LogAccesoSistema
    {
        $log->update($data);

        return $log;
    }

    public function eliminar(LogAccesoSistema $log): void
    {
        $log->delete();
    }
}
