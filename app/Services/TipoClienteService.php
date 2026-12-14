<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\TipoCliente;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

/**
 * Servicio para Tipos de Cliente (Regla 2).
 */
class TipoClienteService
{
    /**
     * @param array<string, mixed> $filtros
     * @return LengthAwarePaginator<int, TipoCliente>
     */
    public function listar(array $filtros = [], int $perPage = 15): LengthAwarePaginator
    {
        $query = TipoCliente::where('eliminado', false);

        if (!empty($filtros['search']) && is_string($filtros['search'])) {
            $search = $filtros['search'];
            $query->where(function ($q) use ($search): void {
                $q->where('nombre', 'like', "%{$search}%")
                    ->orWhere('codigo', 'like', "%{$search}%")
                    ->orWhere('descripcion', 'like', "%{$search}%");
            });
        }

        if (array_key_exists('activo', $filtros) || array_key_exists('activos', $filtros)) {
            $esActivo = filter_var($filtros['activo'] ?? false, FILTER_VALIDATE_BOOLEAN)
                || filter_var($filtros['activos'] ?? false, FILTER_VALIDATE_BOOLEAN);
            if ($esActivo) {
                $query->activos();
            } else {
                $query->where('activo', false);
            }
        }

        if (!empty($filtros['con_descuento']) && filter_var($filtros['con_descuento'], FILTER_VALIDATE_BOOLEAN)) {
            $query->conDescuento();
        }
        if (!empty($filtros['con_credito']) && filter_var($filtros['con_credito'], FILTER_VALIDATE_BOOLEAN)) {
            $query->conCredito();
        }

        return $query->orderBy('nombre', 'asc')->paginate($perPage);
    }

    /**
     * @param array<string, mixed> $data
     */
    public function crear(array $data): TipoCliente
    {
        return TipoCliente::create($data);
    }

    public function obtener(int $id): TipoCliente
    {
        return TipoCliente::findOrFail($id);
    }

    /**
     * @param array<string, mixed> $data
     */
    public function actualizar(TipoCliente $tipoCliente, array $data): TipoCliente
    {
        $tipoCliente->update($data);
        $tipoCliente->refresh();

        return $tipoCliente;
    }

    public function eliminar(TipoCliente $tipoCliente): void
    {
        $tipoCliente->update([
            'activo' => false,
            'eliminado' => true,
        ]);
    }
}
