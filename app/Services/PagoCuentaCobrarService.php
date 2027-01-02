<?php

declare(strict_types=1);

namespace App\Services;

use App\Events\PagoCxcRegistradoEvent;
use App\Events\PagoRecibidoEvent;
use App\Models\OutboxEvent;
use App\Services\Outbox\OutboxService;
use App\Exceptions\BusinessException;
use App\Models\CuentaPorCobrar;
use App\Models\PagoCuentaCobrar;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/** @extends BaseService<PagoCuentaCobrar> */
class PagoCuentaCobrarService extends BaseService
{
    protected string $modelClass = PagoCuentaCobrar::class;

    protected array $defaultRelations = ['cuentaPorCobrar', 'formaPago'];

    /**
     * @param Builder<PagoCuentaCobrar> $query
     * @param array<string, mixed> $filtros
     */
    protected function applyFilters(Builder $query, array $filtros): void
    {
        $query->where('activo', true)->where('eliminado', false);

        if (!empty($filtros['cuenta_por_cobrar_id'])) {
            $query->where('cuenta_por_cobrar_id', $filtros['cuenta_por_cobrar_id']);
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
     * @return PagoCuentaCobrar
     */
    public function crear(array $data): Model
    {
        $montoPago = $this->normalizarDecimal($data['monto_pago'] ?? 0);
        if (bccomp($montoPago, '0.00', 2) <= 0) {
            throw new BusinessException('El monto del pago debe ser mayor a cero.');
        }
        $data['monto_pago'] = $montoPago;

        return DB::transaction(function () use ($data, $montoPago) {
            /** @var CuentaPorCobrar $cuenta */
            $cuenta = CuentaPorCobrar::whereKey((int) $data['cuenta_por_cobrar_id'])
                ->lockForUpdate()
                ->firstOrFail();

            if ($cuenta->estado === 'Anulada') {
                throw new BusinessException('No se pueden registrar pagos sobre una cuenta por cobrar anulada.');
            }

            $montoOriginal = $this->normalizarDecimal($cuenta->monto_original);
            $pagadoActual = $this->normalizarDecimal($cuenta->monto_pagado);
            $saldoPendiente = bcsub($montoOriginal, $pagadoActual, 2);

            if (bccomp($montoPago, $saldoPendiente, 2) > 0) {
                throw new BusinessException("El monto del pago excede el saldo pendiente ({$saldoPendiente})");
            }

            /** @var PagoCuentaCobrar $pago */
            $pago = PagoCuentaCobrar::create($data);

            $nuevoPagado = bcadd($pagadoActual, $montoPago, 2);
            $nuevoPendiente = bcsub($montoOriginal, $nuevoPagado, 2);
            $nuevoEstado = $this->resolverEstadoCuenta($montoOriginal, $nuevoPagado, $cuenta->fecha_vencimiento);

            $cuenta->update([
                'monto_pagado' => $nuevoPagado,
                'monto_pendiente' => $nuevoPendiente,
                'estado' => $nuevoEstado,
            ]);

            $empresaId = (int) $cuenta->empresa_id;
            $eventPayload = [
                'pago_cuenta_cobrar_id' => $pago->id,
                'cuenta_por_cobrar_id' => $cuenta->id,
                'monto' => $pago->monto_pago,
                'forma_pago_id' => $pago->forma_pago_id,
                'cliente_id' => $cuenta->cliente_id,
            ];
            $outbox = app(OutboxService::class);
            $outbox->record(
                $empresaId,
                'pago.recibido',
                $eventPayload,
                'pago_cuenta_cobrar',
                $pago->id,
                OutboxEvent::CHANNEL_WEBHOOK
            );
            $outbox->record(
                $empresaId,
                'pago_cxc.registrado',
                $eventPayload,
                'pago_cuenta_cobrar',
                $pago->id,
                OutboxEvent::CHANNEL_WEBHOOK
            );

            DB::afterCommit(static function () use ($empresaId, $eventPayload): void {
                PagoRecibidoEvent::dispatch($empresaId, $eventPayload, true);
                PagoCxcRegistradoEvent::dispatch($empresaId, $eventPayload, true);
            });

            return $pago->load($this->getRelationsForDetail());
        });
    }

    /**
     * @param PagoCuentaCobrar $model
     * @param array<string, mixed> $data
     * @return PagoCuentaCobrar
     */
    public function actualizar(Model $model, array $data): Model
    {
        return DB::transaction(function () use ($model, $data) {
            /** @var PagoCuentaCobrar $locked */
            $locked = PagoCuentaCobrar::where('eliminado', false)
                ->lockForUpdate()
                ->findOrFail($model->getKey());

            unset($data['cuenta_por_cobrar_id']);

            if (array_key_exists('monto_pago', $data)) {
                $nuevoMonto = $this->normalizarDecimal($data['monto_pago']);
                if (bccomp($nuevoMonto, '0.00', 2) <= 0) {
                    throw new BusinessException('El monto del pago debe ser mayor a cero.');
                }
                $data['monto_pago'] = $nuevoMonto;

                $montoAnterior = $this->normalizarDecimal($locked->monto_pago);
                $delta = bcsub($nuevoMonto, $montoAnterior, 2);

                if (bccomp($delta, '0.00', 2) !== 0) {
                    /** @var CuentaPorCobrar $cuenta */
                    $cuenta = CuentaPorCobrar::whereKey($locked->cuenta_por_cobrar_id)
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
            /** @var PagoCuentaCobrar|null $locked */
            $locked = PagoCuentaCobrar::withTrashed()
                ->whereKey($model->getKey())
                ->lockForUpdate()
                ->first();

            if ($locked === null || $locked->trashed()) {
                return false;
            }

            /** @var CuentaPorCobrar $cuenta */
            $cuenta = CuentaPorCobrar::whereKey($locked->cuenta_por_cobrar_id)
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
     * Listar pagos de una cuenta por cobrar específica (aislada por tenant vía cuenta)
     *
     * @return \Illuminate\Contracts\Pagination\LengthAwarePaginator<int, PagoCuentaCobrar>
     */
    public function porCuenta(int $cuentaId, int $perPage = 15): \Illuminate\Contracts\Pagination\LengthAwarePaginator
    {
        CuentaPorCobrar::findOrFail($cuentaId);

        return PagoCuentaCobrar::with($this->getRelationsForDetail())
            ->where('cuenta_por_cobrar_id', $cuentaId)
            ->where('eliminado', false)
            ->orderByDesc('fecha_pago')
            ->paginate($perPage);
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
