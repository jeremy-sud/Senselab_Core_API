<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\CuentaBancaria;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;

/**
 * Servicio transaccional para Cuentas Bancarias (Regla 2).
 */
class CuentaBancariaService
{
    /**
     * @param array<string, mixed> $filtros
     * @return LengthAwarePaginator<int, CuentaBancaria>
     */
    public function listar(int $empresaId, array $filtros = [], int $perPage = 15): LengthAwarePaginator
    {
        $query = CuentaBancaria::with(['empresa', 'cuentaContable'])
            ->where('empresa_id', $empresaId)
            ->where('eliminado', false);

        if (!empty($filtros['search']) && is_string($filtros['search'])) {
            $search = $filtros['search'];
            $query->where(function ($q) use ($search): void {
                $q->where('banco', 'like', "%{$search}%")
                    ->orWhere('numero_cuenta', 'like', "%{$search}%")
                    ->orWhere('iban', 'like', "%{$search}%");
            });
        }

        if (array_key_exists('activa', $filtros) || array_key_exists('activas', $filtros)) {
            $esActivo = filter_var($filtros['activa'] ?? false, FILTER_VALIDATE_BOOLEAN)
                || filter_var($filtros['activas'] ?? false, FILTER_VALIDATE_BOOLEAN);
            if ($esActivo) {
                $query->activas();
            } else {
                $query->where('activa', false);
            }
        }

        if (!empty($filtros['moneda'])) {
            $query->porMoneda($filtros['moneda']);
        }

        if (!empty($filtros['principales']) && filter_var($filtros['principales'], FILTER_VALIDATE_BOOLEAN)) {
            $query->principales();
        }

        if (!empty($filtros['tipo_cuenta'])) {
            $query->where('tipo_cuenta', $filtros['tipo_cuenta']);
        }

        if (!empty($filtros['banco']) && is_string($filtros['banco'])) {
            $query->where('banco', 'like', '%' . $filtros['banco'] . '%');
        }

        return $query->orderBy('banco', 'asc')
            ->orderBy('id', 'asc')
            ->paginate($perPage);
    }

    /**
     * Crea una cuenta bancaria garantizando atomicidad de `es_principal` por moneda/empresa.
     *
     * @param array<string, mixed> $data
     */
    public function crear(int $empresaId, array $data): CuentaBancaria
    {
        return DB::transaction(static function () use ($empresaId, $data): CuentaBancaria {
            if (!empty($data['es_principal']) && !empty($data['moneda'])) {
                CuentaBancaria::where('empresa_id', $empresaId)
                    ->where('moneda', $data['moneda'])
                    ->where('es_principal', true)
                    ->lockForUpdate()
                    ->update(['es_principal' => false]);
            }

            unset($data['empresa_id']);
            $cuenta = new CuentaBancaria();
            $cuenta->fill($data);
            $cuenta->empresa_id = max(0, $empresaId);
            $cuenta->save();

            return $cuenta->load(['empresa', 'cuentaContable']);
        });
    }

    public function obtener(int $id): CuentaBancaria
    {
        return CuentaBancaria::with(['empresa', 'cuentaContable'])->findOrFail($id);
    }

    /**
     * Actualiza una cuenta bancaria manteniendo `es_principal` atómico dentro de transacción.
     *
     * @param array<string, mixed> $data
     */
    public function actualizar(CuentaBancaria $cuentaBancaria, array $data): CuentaBancaria
    {
        return DB::transaction(static function () use ($cuentaBancaria, $data): CuentaBancaria {
            if (!empty($data['es_principal'])) {
                $moneda = $data['moneda'] ?? $cuentaBancaria->moneda;
                CuentaBancaria::where('empresa_id', $cuentaBancaria->empresa_id)
                    ->where('moneda', $moneda)
                    ->where('id', '!=', $cuentaBancaria->id)
                    ->where('es_principal', true)
                    ->lockForUpdate()
                    ->update(['es_principal' => false]);
            }

            $cuentaBancaria->update($data);

            return $cuentaBancaria->load(['empresa', 'cuentaContable']);
        });
    }

    public function eliminar(CuentaBancaria $cuentaBancaria): void
    {
        DB::transaction(static function () use ($cuentaBancaria): void {
            $cuentaBancaria->update([
                'activa' => false,
                'eliminado' => true,
            ]);
        });
    }
}
