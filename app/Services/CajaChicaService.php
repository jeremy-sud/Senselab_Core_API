<?php

declare(strict_types=1);

namespace App\Services;

use App\Exceptions\BusinessException;
use App\Models\CajaChica;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

class CajaChicaService
{
    /**
     * @param array<string, mixed> $data
     */
    public function crear(array $data): CajaChica
    {
        return DB::transaction(static function () use ($data): CajaChica {
            $data['saldo_actual'] = $data['monto_inicial'];
            $data['estado'] = $data['estado'] ?? CajaChica::ESTADO_ABIERTA;

            $fondo = CajaChica::create($data);

            return $fondo->load(['empresa', 'responsable']);
        });
    }

    /**
     * @param array<string, mixed> $data
     */
    public function actualizar(CajaChica $fondo, array $data): CajaChica
    {
        return DB::transaction(static function () use ($fondo, $data): CajaChica {
            $fondo->update($data);

            return $fondo->fresh(['empresa', 'responsable']) ?? $fondo;
        });
    }

    public function cerrar(CajaChica $fondo): CajaChica
    {
        if (!$fondo->estaAbierta()) {
            throw new BusinessException('Solo se pueden cerrar fondos abiertos');
        }

        return DB::transaction(static function () use ($fondo): CajaChica {
            $fondo->update([
                'estado' => CajaChica::ESTADO_CERRADA,
                'fecha_cierre' => now(),
            ]);

            return $fondo->fresh() ?? $fondo;
        });
    }

    public function eliminar(CajaChica $fondo): bool
    {
        return DB::transaction(static function () use ($fondo): bool {
            $fondo->update([
                'eliminado' => true,
                'activo' => false,
            ]);

            return true;
        });
    }

    /**
     * @return Collection<int, CajaChica>
     */
    public function abiertas(): Collection
    {
        return CajaChica::with(['responsable'])
            ->where('eliminado', false)
            ->whereIn('estado', ['Abierta', 'abierta', 'Activa', 'activa'])
            ->orderByDesc('fecha_apertura')
            ->get();
    }

    /**
     * @return Collection<int, CajaChica>
     */
    public function porResponsable(int $responsableId): Collection
    {
        return CajaChica::with(['responsable'])
            ->where('responsable_id', $responsableId)
            ->where('eliminado', false)
            ->orderByDesc('fecha_apertura')
            ->get();
    }

    public function liquidar(CajaChica $cajaChica): CajaChica
    {
        if (in_array(mb_strtolower((string) $cajaChica->estado), ['liquidada', 'cerrada'], true)) {
            throw new BusinessException('El fondo de caja chica ya se encuentra liquidado o cerrado');
        }

        $cajaChica->update([
            'estado' => 'Liquidada',
            'fecha_cierre' => now()->toDateString(),
        ]);

        return $cajaChica->fresh(['responsable']) ?? $cajaChica;
    }

    public function reabrir(CajaChica $cajaChica): CajaChica
    {
        if (mb_strtolower((string) $cajaChica->estado) === 'abierta') {
            throw new BusinessException('El fondo de caja chica ya se encuentra abierto');
        }

        $cajaChica->update([
            'estado' => 'Abierta',
            'fecha_cierre' => null,
        ]);

        return $cajaChica->fresh(['responsable']) ?? $cajaChica;
    }

    /**
     * @return array<int, array{estado: string, total_fondos: int, monto_inicial_total: float, saldo_actual_total: float}>
     */
    public function resumenPorEstado(): array
    {
        $rows = CajaChica::query()
            ->selectRaw('estado, COUNT(*) as total_fondos, COALESCE(SUM(monto_inicial), 0) as monto_inicial_total, COALESCE(SUM(saldo_actual), 0) as saldo_actual_total')
            ->where('eliminado', false)
            ->groupBy('estado')
            ->get();

        $resultado = [];
        foreach ($rows as $row) {
            $resultado[] = [
                'estado' => (string) ($row->estado ?? 'Sin estado'),
                'total_fondos' => (int) ($row->getAttribute('total_fondos') ?? 0),
                'monto_inicial_total' => (float) ($row->getAttribute('monto_inicial_total') ?? 0),
                'saldo_actual_total' => (float) ($row->getAttribute('saldo_actual_total') ?? 0),
            ];
        }

        return $resultado;
    }
}
