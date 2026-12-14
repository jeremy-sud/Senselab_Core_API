<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\DetalleAsiento;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;

/**
 * Servicio de consultas contables sobre DetalleAsiento (Regla 2).
 */
class DetalleAsientoService
{
    /** @var array<int, string> */
    private const SORTABLE_FIELDS = ['id', 'asiento_contable_id', 'cuenta_contable_id', 'debe', 'haber', 'creado_en', 'actualizado_en'];

    /**
     * @param array<string, mixed> $filtros
     * @return LengthAwarePaginator<int, DetalleAsiento>
     */
    public function listar(int $empresaId, array $filtros = [], int $perPage = 15): LengthAwarePaginator
    {
        $query = DetalleAsiento::whereHas('asientoContable', static function ($q) use ($empresaId): void {
            $q->where('empresa_id', $empresaId);
        })
            ->where('eliminado', 0)
            ->with(['asientoContable', 'cuentaContable']);

        if (!empty($filtros['asiento_contable_id'])) {
            $query->where('asiento_contable_id', $filtros['asiento_contable_id']);
        }
        if (!empty($filtros['cuenta_contable_id'])) {
            $query->where('cuenta_contable_id', $filtros['cuenta_contable_id']);
        }
        if (isset($filtros['solo_debe']) && (int) $filtros['solo_debe'] === 1) {
            $query->where('debe', '>', 0);
        }
        if (isset($filtros['solo_haber']) && (int) $filtros['solo_haber'] === 1) {
            $query->where('haber', '>', 0);
        }

        $requestedSort = is_string($filtros['sort_by'] ?? null) ? $filtros['sort_by'] : 'creado_en';
        if ($requestedSort === 'created_at') {
            $requestedSort = 'creado_en';
        }
        $sortBy = in_array($requestedSort, self::SORTABLE_FIELDS, true) ? $requestedSort : 'creado_en';
        $sortOrder = strtolower((string) ($filtros['sort_order'] ?? 'desc')) === 'asc' ? 'asc' : 'desc';

        return $query->orderBy($sortBy, $sortOrder)->paginate($perPage);
    }

    public function obtener(int $empresaId, int $id): DetalleAsiento
    {
        return DetalleAsiento::whereHas('asientoContable', static function ($q) use ($empresaId): void {
            $q->where('empresa_id', $empresaId);
        })
            ->where('id', $id)
            ->where('eliminado', 0)
            ->with(['asientoContable', 'cuentaContable'])
            ->firstOrFail();
    }

    /**
     * @return array{movimientos: \Illuminate\Database\Eloquent\Collection<int, DetalleAsiento>, total_debe: float, total_haber: float, saldo: float}
     */
    public function porCuenta(int $empresaId, int $cuentaContableId, ?string $desde = null, ?string $hasta = null): array
    {
        $query = DetalleAsiento::whereHas('asientoContable', static function ($q) use ($empresaId): void {
            $q->where('empresa_id', $empresaId)
                ->where('estado', 'Mayorizado');
        })
            ->where('cuenta_contable_id', $cuentaContableId)
            ->where('eliminado', 0)
            ->with(['asientoContable', 'cuentaContable']);

        if ($desde !== null && $hasta !== null) {
            $query->whereHas('asientoContable', static function ($q) use ($desde, $hasta): void {
                $q->whereBetween('fecha', [$desde, $hasta]);
            });
        }

        $detalles = $query->orderBy('creado_en', 'desc')->get();
        $totalDebe = (float) $detalles->sum('debe');
        $totalHaber = (float) $detalles->sum('haber');

        return [
            'movimientos' => $detalles,
            'total_debe' => $totalDebe,
            'total_haber' => $totalHaber,
            'saldo' => $totalDebe - $totalHaber,
        ];
    }

    /**
     * @return Collection<int, array{cuenta_contable: mixed, detalles: mixed, total_debe: float, total_haber: float, saldo: float, cantidad_movimientos: int}>
     */
    public function libroMayor(int $empresaId, ?string $desde = null, ?string $hasta = null): Collection
    {
        $query = DetalleAsiento::whereHas('asientoContable', static function ($q) use ($empresaId, $desde, $hasta): void {
            $q->where('empresa_id', $empresaId)
                ->where('estado', 'Mayorizado');

            if ($desde !== null && $hasta !== null) {
                $q->whereBetween('fecha', [$desde, $hasta]);
            }
        })
            ->where('eliminado', 0)
            ->with(['asientoContable', 'cuentaContable'])
            ->orderBy('cuenta_contable_id')
            ->orderBy('creado_en')
            ->get();

        return $query->groupBy('cuenta_contable_id')->map(static function ($detalles): array {
            $totalDebe = (float) $detalles->sum('debe');
            $totalHaber = (float) $detalles->sum('haber');

            return [
                'cuenta_contable' => $detalles->first()?->cuentaContable,
                'detalles' => $detalles,
                'total_debe' => $totalDebe,
                'total_haber' => $totalHaber,
                'saldo' => $totalDebe - $totalHaber,
                'cantidad_movimientos' => (int) $detalles->count(),
            ];
        })->values();
    }

    /**
     * @return array{balance: Collection<int, array{cuenta_contable: \Illuminate\Database\Eloquent\Model|null, total_debe: float, total_haber: float, saldo_deudor: float, saldo_acreedor: float}>, totales: array<string, float>}
     */
    public function balanceComprobacion(int $empresaId, ?string $desde = null, ?string $hasta = null): array
    {
        $rows = DetalleAsiento::whereHas('asientoContable', static function ($q) use ($empresaId, $desde, $hasta): void {
            $q->where('empresa_id', $empresaId)
                ->where('estado', 'Mayorizado');

            if ($desde !== null && $hasta !== null) {
                $q->whereBetween('fecha', [$desde, $hasta]);
            }
        })
            ->where('eliminado', 0)
            ->selectRaw('cuenta_contable_id, SUM(debe) as total_debe, SUM(haber) as total_haber')
            ->groupBy('cuenta_contable_id')
            ->with('cuentaContable.tipoCuenta')
            ->get();

        $balance = $rows->map(static function (DetalleAsiento $item): array {
            $totalDebe = (float) $item->getAttribute('total_debe');
            $totalHaber = (float) $item->getAttribute('total_haber');
            $saldo = $totalDebe - $totalHaber;

            return [
                'cuenta_contable' => $item->cuentaContable,
                'total_debe' => $totalDebe,
                'total_haber' => $totalHaber,
                'saldo_deudor' => $saldo > 0 ? $saldo : 0.0,
                'saldo_acreedor' => $saldo < 0 ? abs($saldo) : 0.0,
            ];
        });

        $totales = [
            'total_debe' => (float) $rows->sum('total_debe'),
            'total_haber' => (float) $rows->sum('total_haber'),
            'total_saldos_deudores' => (float) $balance->sum('saldo_deudor'),
            'total_saldos_acreedores' => (float) $balance->sum('saldo_acreedor'),
        ];

        return [
            'balance' => $balance,
            'totales' => $totales,
        ];
    }
}
