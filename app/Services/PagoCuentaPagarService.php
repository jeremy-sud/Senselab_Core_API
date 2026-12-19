<?php

declare(strict_types=1);

namespace App\Services;

use App\Exceptions\BusinessException;
use App\Models\CuentaPorPagar;
use App\Models\PagoCuentaPagar;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/** @extends BaseService<PagoCuentaPagar> */
class PagoCuentaPagarService extends BaseService
{
    protected string $modelClass = PagoCuentaPagar::class;

    protected array $defaultRelations = ['cuentaPorPagar', 'formaPago'];

    /**
     * @param Builder<PagoCuentaPagar> $query
     * @param array<string, mixed> $filtros
     */
    protected function applyFilters(Builder $query, array $filtros): void
    {
        $query->where('activo', true)->where('eliminado', false);

        if (!empty($filtros['cuenta_por_pagar_id'])) {
            $query->where('cuenta_por_pagar_id', $filtros['cuenta_por_pagar_id']);
        }

        if (!empty($filtros['forma_pago_id'])) {
            $query->where('forma_pago_id', $filtros['forma_pago_id']);
        }

        if (!empty($filtros['fecha_desde']) && !empty($filtros['fecha_hasta'])) {
            $query->whereBetween('fecha_pago', [$filtros['fecha_desde'], $filtros['fecha_hasta']]);
        }
    }

    /**
     * @param array<string, mixed> $data
     * @return PagoCuentaPagar
     */
    public function crear(array $data): Model
    {
        $montoPago = $this->normalizarDecimal($data['monto_pago'] ?? 0);
        if (bccomp($montoPago, '0.00', 2) <= 0) {
            throw new BusinessException('El monto del pago debe ser mayor a cero.');
        }
        $data['monto_pago'] = $montoPago;

        return DB::transaction(function () use ($data, $montoPago) {
            /** @var CuentaPorPagar $cuenta */
            $cuenta = CuentaPorPagar::whereKey((int) $data['cuenta_por_pagar_id'])
                ->lockForUpdate()
                ->firstOrFail();

            if ($cuenta->estado === 'Anulada') {
                throw new BusinessException('No se pueden registrar pagos sobre una cuenta por pagar anulada.');
            }

            $montoOriginal = $this->normalizarDecimal($cuenta->monto_original);
            $pagadoActual = $this->normalizarDecimal($cuenta->monto_pagado);
            $saldoPendiente = bcsub($montoOriginal, $pagadoActual, 2);

            if (bccomp($montoPago, $saldoPendiente, 2) > 0) {
                throw new BusinessException("El monto del pago excede el saldo pendiente ({$saldoPendiente})");
            }

            /** @var PagoCuentaPagar $pago */
            $pago = PagoCuentaPagar::create($data);

            $nuevoPagado = bcadd($pagadoActual, $montoPago, 2);
            $nuevoPendiente = bcsub($montoOriginal, $nuevoPagado, 2);

            $cuenta->update([
                'monto_pagado' => $nuevoPagado,
                'monto_pendiente' => $nuevoPendiente,
                'estado' => $this->resolverEstadoCuenta($montoOriginal, $nuevoPagado, $cuenta->fecha_vencimiento),
            ]);

            return $pago->load($this->getRelationsForDetail());
        });
    }

    /**
     * @param PagoCuentaPagar $model
     * @param array<string, mixed> $data
     * @return PagoCuentaPagar
     */
    public function actualizar(Model $model, array $data): Model
    {
        return DB::transaction(function () use ($model, $data) {
            /** @var PagoCuentaPagar $locked */
            $locked = PagoCuentaPagar::where('eliminado', false)
                ->lockForUpdate()
                ->findOrFail($model->getKey());

            unset($data['cuenta_por_pagar_id']);

            if (array_key_exists('monto_pago', $data)) {
                $nuevoMonto = $this->normalizarDecimal($data['monto_pago']);
                if (bccomp($nuevoMonto, '0.00', 2) <= 0) {
                    throw new BusinessException('El monto del pago debe ser mayor a cero.');
                }
                $data['monto_pago'] = $nuevoMonto;

                $montoAnterior = $this->normalizarDecimal($locked->monto_pago);
                $delta = bcsub($nuevoMonto, $montoAnterior, 2);

                if (bccomp($delta, '0.00', 2) !== 0) {
                    /** @var CuentaPorPagar $cuenta */
                    $cuenta = CuentaPorPagar::whereKey($locked->cuenta_por_pagar_id)
                        ->lockForUpdate()
                        ->firstOrFail();

                    $montoOriginal = $this->normalizarDecimal($cuenta->monto_original);
                    $pagadoActual = $this->normalizarDecimal($cuenta->monto_pagado);
                    $pendienteActual = bcsub($montoOriginal, $pagadoActual, 2);

                    if (bccomp($delta, '0.00', 2) > 0 && bccomp($delta, $pendienteActual, 2) > 0) {
                        throw new BusinessException("El monto del pago excede el saldo pendiente ({$pendienteActual})");
                    }

                    $nuevoPagado = bcadd($pagadoActual, $delta, 2);
                    if (bccomp($nuevoPagado, '0.00', 2) < 0) {
                        $nuevoPagado = '0.00';
                    }
                    $nuevoPendiente = bcsub($montoOriginal, $nuevoPagado, 2);

                    $cuenta->update([
                        'monto_pagado' => $nuevoPagado,
                        'monto_pendiente' => $nuevoPendiente,
                        'estado' => $this->resolverEstadoCuenta($montoOriginal, $nuevoPagado, $cuenta->fecha_vencimiento),
                    ]);
                }
            }

            $locked->update($data);

            return $locked->load($this->getRelationsForDetail());
        });
    }

    public function eliminar(Model $model): bool
    {
        return DB::transaction(function () use ($model): bool {
            /** @var PagoCuentaPagar|null $locked */
            $locked = PagoCuentaPagar::withTrashed()
                ->whereKey($model->getKey())
                ->lockForUpdate()
                ->first();

            if ($locked === null || $locked->trashed()) {
                return false;
            }

            /** @var CuentaPorPagar $cuenta */
            $cuenta = CuentaPorPagar::whereKey($locked->cuenta_por_pagar_id)
                ->lockForUpdate()
                ->firstOrFail();

            $montoOriginal = $this->normalizarDecimal($cuenta->monto_original);
            $pagadoActual = $this->normalizarDecimal($cuenta->monto_pagado);
            $montoPago = $this->normalizarDecimal($locked->monto_pago);

            $nuevoPagado = bcsub($pagadoActual, $montoPago, 2);
            if (bccomp($nuevoPagado, '0.00', 2) < 0) {
                $nuevoPagado = '0.00';
            }
            $nuevoPendiente = bcsub($montoOriginal, $nuevoPagado, 2);

            $cuenta->update([
                'monto_pagado' => $nuevoPagado,
                'monto_pendiente' => $nuevoPendiente,
                'estado' => $this->resolverEstadoCuenta($montoOriginal, $nuevoPagado, $cuenta->fecha_vencimiento),
            ]);

            $locked->update(['activo' => false, 'eliminado' => true]);

            return true;
        });
    }

    /**
     * Listar pagos de una cuenta por pagar específica
     *
     * @return \Illuminate\Contracts\Pagination\LengthAwarePaginator<int, PagoCuentaPagar>
     */
    public function porCuenta(int $cuentaId, int $perPage = 15): \Illuminate\Contracts\Pagination\LengthAwarePaginator
    {
        CuentaPorPagar::findOrFail($cuentaId);

        return PagoCuentaPagar::with($this->getRelationsForDetail())
            ->where('cuenta_por_pagar_id', $cuentaId)
            ->where('eliminado', false)
            ->orderByDesc('fecha_pago')
            ->paginate($perPage);
    }

    /**
     * Listar pagos por forma de pago filtrados al tenant actual vía cuenta por pagar
     *
     * @return \Illuminate\Contracts\Pagination\LengthAwarePaginator<int, PagoCuentaPagar>
     */
    public function porFormaPago(int $formaPagoId, int $perPage = 15): \Illuminate\Contracts\Pagination\LengthAwarePaginator
    {
        return PagoCuentaPagar::with($this->getRelationsForDetail())
            ->whereHas('cuentaPorPagar')
            ->where('forma_pago_id', $formaPagoId)
            ->where('eliminado', false)
            ->orderByDesc('fecha_pago')
            ->paginate($perPage);
    }

    /**
     * Resumen de pagos a cuentas por pagar agrupados por fecha
     *
     * @return array<int, array{fecha: string, total_pagos: int, monto_total: float}>
     */
    public function resumenPorFecha(?string $fechaInicio = null, ?string $fechaFin = null): array
    {
        $query = PagoCuentaPagar::query()
            ->whereHas('cuentaPorPagar')
            ->where('eliminado', false);

        if ($fechaInicio) {
            $query->whereDate('fecha_pago', '>=', $fechaInicio);
        }
        if ($fechaFin) {
            $query->whereDate('fecha_pago', '<=', $fechaFin);
        }

        $rows = $query->selectRaw('DATE(fecha_pago) as fecha, COUNT(*) as total_pagos, COALESCE(SUM(monto_pago), 0) as monto_total')
            ->groupByRaw('DATE(fecha_pago)')
            ->orderByDesc('fecha')
            ->get();

        $resultado = [];
        foreach ($rows as $row) {
            $resultado[] = [
                'fecha' => (string) ($row->getAttribute('fecha') ?? ''),
                'total_pagos' => (int) ($row->getAttribute('total_pagos') ?? 0),
                'monto_total' => (float) ($row->getAttribute('monto_total') ?? 0),
            ];
        }

        return $resultado;
    }

    /**
     * @param numeric-string $montoOriginal
     * @param numeric-string $nuevoPagado
     */
    private function resolverEstadoCuenta(string $montoOriginal, string $nuevoPagado, ?\Carbon\CarbonInterface $fechaVencimiento): string
    {
        if (bccomp($montoOriginal, '0.00', 2) > 0 && bccomp($nuevoPagado, $montoOriginal, 2) >= 0) {
            return 'Pagada Totalmente';
        }

        if (bccomp($nuevoPagado, '0.00', 2) > 0) {
            return 'Pagada Parcialmente';
        }

        if ($fechaVencimiento !== null && $fechaVencimiento->isPast()) {
            return 'Vencida';
        }

        return 'Pendiente';
    }

    /**
     * @return numeric-string
     */
    private function normalizarDecimal(mixed $valor): string
    {
        return \App\Support\Money\BcMath::decimal($valor, 2);
    }
}
