<?php

declare(strict_types=1);

namespace App\Services;

use App\Exceptions\BusinessException;
use App\Models\CajaChica;
use App\Models\MovimientoCajaChica;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/** @extends BaseService<MovimientoCajaChica> */
class MovimientoCajaChicaService extends BaseService
{
    protected string $modelClass = MovimientoCajaChica::class;

    protected array $defaultRelations = ['cajaChica', 'cuentaContable'];

    /**
     * @param Builder<MovimientoCajaChica> $query
     * @param array<string, mixed> $filtros
     */
    protected function applyFilters(Builder $query, array $filtros): void
    {
        $query->where('activo', true)->where('eliminado', false);

        if (!empty($filtros['caja_chica_id'])) {
            $query->where('caja_chica_id', $filtros['caja_chica_id']);
        }

        if (!empty($filtros['tipo_movimiento'])) {
            $query->where('tipo_movimiento', $filtros['tipo_movimiento']);
        }

        if (!empty($filtros['fecha_desde']) && !empty($filtros['fecha_hasta'])) {
            $query->whereBetween('fecha_movimiento', [$filtros['fecha_desde'], $filtros['fecha_hasta']]);
        }
    }

    /**
     * @param array<string, mixed> $data
     * @return MovimientoCajaChica
     */
    public function crear(array $data): Model
    {
        return DB::transaction(function () use ($data) {
            /** @var CajaChica $cajaChica */
            $cajaChica = CajaChica::findOrFail((int) $data['caja_chica_id']);

            if (!$cajaChica->estaAbierta()) {
                throw new BusinessException('Solo se pueden registrar movimientos en fondos abiertos');
            }

            if ($data['tipo_movimiento'] === MovimientoCajaChica::TIPO_EGRESO) {
                if ($cajaChica->saldo_actual < $data['monto']) {
                    throw new BusinessException("Saldo insuficiente en caja chica. Saldo actual: {$cajaChica->saldo_actual}");
                }
            }

            /** @var MovimientoCajaChica $movimiento */
            $movimiento = MovimientoCajaChica::create($data);

            if ($data['tipo_movimiento'] === MovimientoCajaChica::TIPO_EGRESO) {
                $cajaChica->decrement('saldo_actual', $data['monto']);
            } else {
                $cajaChica->increment('saldo_actual', $data['monto']);
            }

            return $movimiento->load($this->getRelationsForDetail());
        });
    }

    public function eliminar(Model $model): bool
    {
        /** @var MovimientoCajaChica $model */
        return DB::transaction(function () use ($model): bool {
            $cajaChica = CajaChica::findOrFail($model->caja_chica_id);

            if ($model->tipo_movimiento === MovimientoCajaChica::TIPO_EGRESO) {
                $cajaChica->increment('saldo_actual', (float) $model->monto);
            } else {
                $cajaChica->decrement('saldo_actual', (float) $model->monto);
            }

            $model->update(['activo' => false, 'eliminado' => true]);

            return true;
        });
    }

    /**
     * Listar movimientos de una caja chica específica (aislada por tenant vía cajaChica)
     *
     * @return \Illuminate\Contracts\Pagination\LengthAwarePaginator<int, MovimientoCajaChica>
     */
    public function porCaja(int $cajaChicaId, int $perPage = 15): \Illuminate\Contracts\Pagination\LengthAwarePaginator
    {
        CajaChica::findOrFail($cajaChicaId);

        return MovimientoCajaChica::with($this->getRelationsForDetail())
            ->where('caja_chica_id', $cajaChicaId)
            ->where('eliminado', false)
            ->orderByDesc('fecha_movimiento')
            ->paginate($perPage);
    }

    /**
     * Listar movimientos de caja chica filtrados por tipo (Ingreso/Egreso) del tenant
     *
     * @return \Illuminate\Contracts\Pagination\LengthAwarePaginator<int, MovimientoCajaChica>
     */
    public function porTipo(string $tipo, int $perPage = 15): \Illuminate\Contracts\Pagination\LengthAwarePaginator
    {
        return MovimientoCajaChica::with($this->getRelationsForDetail())
            ->whereHas('cajaChica')
            ->whereRaw('LOWER(tipo_movimiento) = ?', [mb_strtolower(trim($tipo))])
            ->where('eliminado', false)
            ->orderByDesc('fecha_movimiento')
            ->paginate($perPage);
    }

    /**
     * Resumen totalizado de movimientos agrupados por tipo
     *
     * @return array<int, array{tipo_movimiento: string, total_movimientos: int, monto_total: float}>
     */
    public function totalPorTipo(?int $cajaChicaId = null): array
    {
        $query = MovimientoCajaChica::query()
            ->whereHas('cajaChica')
            ->where('eliminado', false);

        if ($cajaChicaId !== null) {
            $query->where('caja_chica_id', $cajaChicaId);
        }

        $rows = $query->selectRaw('tipo_movimiento, COUNT(*) as total_movimientos, COALESCE(SUM(monto), 0) as monto_total')
            ->groupBy('tipo_movimiento')
            ->get();

        $resultado = [];
        foreach ($rows as $row) {
            $resultado[] = [
                'tipo_movimiento' => (string) ($row->tipo_movimiento ?? 'Sin tipo'),
                'total_movimientos' => (int) ($row->getAttribute('total_movimientos') ?? 0),
                'monto_total' => (float) ($row->getAttribute('monto_total') ?? 0),
            ];
        }

        return $resultado;
    }
}
