<?php

declare(strict_types=1);

namespace App\Services;

use App\Exceptions\BusinessException;
use App\Models\DeclaracionTributaria;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;

/**
 * Servicio para Declaraciones Tributarias (Regla 2).
 */
class DeclaracionTributariaService
{
    /**
     * @param array<string, mixed> $filtros
     * @return LengthAwarePaginator<int, DeclaracionTributaria>
     */
    public function listar(int $empresaId, array $filtros = [], int $perPage = 15): LengthAwarePaginator
    {
        $query = DeclaracionTributaria::with(['empresa'])
            ->where('empresa_id', $empresaId)
            ->where('eliminado', false);

        if (!empty($filtros['search']) && is_string($filtros['search'])) {
            $search = $filtros['search'];
            $query->where(function ($q) use ($search): void {
                $q->where('periodo_fiscal', 'like', "%{$search}%")
                    ->orWhere('numero_confirmacion', 'like', "%{$search}%")
                    ->orWhere('notas', 'like', "%{$search}%");
            });
        }

        if (!empty($filtros['tipo_declaracion'])) {
            $query->porTipo($filtros['tipo_declaracion']);
        }
        if (!empty($filtros['solo_iva']) && filter_var($filtros['solo_iva'], FILTER_VALIDATE_BOOLEAN)) {
            $query->porTipo('D104');
        }
        if (!empty($filtros['solo_renta']) && filter_var($filtros['solo_renta'], FILTER_VALIDATE_BOOLEAN)) {
            $query->porTipo('D101');
        }

        if (!empty($filtros['estado'])) {
            match ($filtros['estado']) {
                'borrador' => $query->borradores(),
                'enviada' => $query->enviadas(),
                'aceptada' => $query->aceptadas(),
                default => null,
            };
        }

        $periodoValue = $filtros['periodo_fiscal'] ?? $filtros['periodo'] ?? null;
        if (!empty($periodoValue)) {
            $query->porPeriodo($periodoValue);
        }

        if (!empty($filtros['anio_fiscal'])) {
            $query->where('periodo_fiscal', 'like', $filtros['anio_fiscal'] . '%');
        }
        if (!empty($filtros['fecha_desde'])) {
            $query->where('fecha_inicio_periodo', '>=', $filtros['fecha_desde']);
        }
        if (!empty($filtros['fecha_hasta'])) {
            $query->where('fecha_fin_periodo', '<=', $filtros['fecha_hasta']);
        }
        if (!empty($filtros['con_saldo_pagar']) && filter_var($filtros['con_saldo_pagar'], FILTER_VALIDATE_BOOLEAN)) {
            $query->where('monto_a_pagar', '>', 0);
        }
        if (!empty($filtros['con_saldo_favor']) && filter_var($filtros['con_saldo_favor'], FILTER_VALIDATE_BOOLEAN)) {
            $query->where('monto_a_favor', '>', 0);
        }

        return $query->orderBy('fecha_inicio_periodo', 'desc')
            ->orderBy('created_at', 'desc')
            ->paginate($perPage);
    }

    /**
     * @param array<string, mixed> $data
     */
    public function crear(int $empresaId, array $data): DeclaracionTributaria
    {
        return DB::transaction(static function () use ($empresaId, $data): DeclaracionTributaria {
            if (!isset($data['estado'])) {
                $data['estado'] = 'borrador';
            }

            if (!isset($data['monto_a_pagar']) && !isset($data['monto_a_favor'])) {
                $debitos = number_format((float) ($data['monto_debitos'] ?? 0), 2, '.', '');
                $creditos = number_format((float) ($data['monto_creditos'] ?? 0), 2, '.', '');
                $saldoNeto = bcsub($debitos, $creditos, 2);

                if (bccomp($saldoNeto, '0.00', 2) > 0) {
                    $data['monto_a_pagar'] = (float) $saldoNeto;
                    $data['monto_a_favor'] = 0;
                } else {
                    $data['monto_a_pagar'] = 0;
                    $data['monto_a_favor'] = abs((float) $saldoNeto);
                }
            }

            unset($data['empresa_id']);
            $declaracion = new DeclaracionTributaria();
            $declaracion->fill($data);
            $declaracion->empresa_id = max(0, $empresaId);
            $declaracion->save();

            return $declaracion->load(['empresa']);
        });
    }

    public function obtener(int $id): DeclaracionTributaria
    {
        return DeclaracionTributaria::with(['empresa'])->findOrFail($id);
    }

    /**
     * @param array<string, mixed> $data
     */
    public function actualizar(DeclaracionTributaria $declaracion, array $data): DeclaracionTributaria
    {
        if ($declaracion->fueAceptada()) {
            throw BusinessException::withCode('No se puede editar una declaración aceptada por Hacienda', 'DECLARACION_ACEPTADA', 422);
        }

        return DB::transaction(static function () use ($declaracion, $data): DeclaracionTributaria {
            if (
                (isset($data['monto_debitos']) || isset($data['monto_creditos']))
                && !isset($data['monto_a_pagar'])
                && !isset($data['monto_a_favor'])
            ) {
                $debitos = number_format((float) ($data['monto_debitos'] ?? $declaracion->monto_debitos), 2, '.', '');
                $creditos = number_format((float) ($data['monto_creditos'] ?? $declaracion->monto_creditos), 2, '.', '');
                $saldoNeto = bcsub($debitos, $creditos, 2);

                if (bccomp($saldoNeto, '0.00', 2) > 0) {
                    $data['monto_a_pagar'] = (float) $saldoNeto;
                    $data['monto_a_favor'] = 0;
                } else {
                    $data['monto_a_pagar'] = 0;
                    $data['monto_a_favor'] = abs((float) $saldoNeto);
                }
            }

            $declaracion->update($data);

            return $declaracion->load(['empresa']);
        });
    }

    public function eliminar(DeclaracionTributaria $declaracion): void
    {
        if ($declaracion->fueAceptada()) {
            throw BusinessException::withCode('No se puede eliminar una declaración aceptada por Hacienda', 'DECLARACION_ACEPTADA', 422);
        }

        $declaracion->update(['eliminado' => true]);
    }
}
