<?php

declare(strict_types=1);

namespace App\Services;

use App\Events\PagoRecibidoEvent;
use App\Models\OutboxEvent;
use App\Services\Outbox\OutboxService;
use App\Exceptions\BusinessException;
use App\Models\CuentaPorCobrar;
use App\Models\CuentaPorPagar;
use App\Models\Pago;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/** @extends BaseService<Pago> */
class PagoService extends BaseService
{
    protected string $modelClass = Pago::class;

    protected array $defaultRelations = ['formaPago', 'proveedor', 'cliente', 'cuentaPorPagar', 'cuentaPorCobrar', 'ordenCompra'];

    protected string $defaultOrderBy = 'fecha_pago';

    protected string $defaultOrderDirection = 'desc';

    /**
     * @param Builder<Pago> $query
     * @param array<string, mixed> $filtros
     */
    protected function applyFilters(Builder $query, array $filtros): void
    {
        $query->where('eliminado', false);

        if (!empty($filtros['empresa_id'])) {
            $query->where('empresa_id', $filtros['empresa_id']);
        }

        if (!empty($filtros['estado'])) {
            $query->where('estado', $filtros['estado']);
        }

        if (!empty($filtros['forma_pago_id'])) {
            $query->where('forma_pago_id', $filtros['forma_pago_id']);
        }

        if (!empty($filtros['proveedor_id'])) {
            $query->where('proveedor_id', $filtros['proveedor_id']);
        }

        if (!empty($filtros['cliente_id'])) {
            $query->where('cliente_id', $filtros['cliente_id']);
        }

        if (!empty($filtros['desde']) && !empty($filtros['hasta'])) {
            $query->whereBetween('fecha_pago', [$filtros['desde'], $filtros['hasta']]);
        }
    }

    public function obtener(int $id): Model
    {
        /** @var Pago */
        return Pago::where('eliminado', false)
            ->with($this->getRelationsForDetail())
            ->findOrFail($id);
    }

    /**
     * @param array<string, mixed> $data
     * @return Pago
     */
    public function crear(array $data): Model
    {
        $montoStr = $this->normalizarDecimal($data['monto'] ?? 0);
        if (bccomp($montoStr, '0.00', 2) <= 0) {
            throw new BusinessException('El monto del pago debe ser mayor a cero.');
        }
        $data['monto'] = $montoStr;
        if (! isset($data['estado']) || ! is_string($data['estado']) || trim($data['estado']) === '') {
            $data['estado'] = 'Pendiente';
        }

        return DB::transaction(function () use ($data, $montoStr) {
            // Adquirir locks y validar saldos antes de persistir el pago
            if (!empty($data['cuenta_por_pagar_id'])) {
                $this->aplicarDeltaCuentaPorPagar((int) $data['cuenta_por_pagar_id'], $montoStr);
            }
            if (!empty($data['cuenta_por_cobrar_id'])) {
                $this->aplicarDeltaCuentaPorCobrar((int) $data['cuenta_por_cobrar_id'], $montoStr);
            }

            /** @var Pago $pago */
            $pago = Pago::createWithTenant($data);
            $pago->load($this->getRelationsForDetail());

            $eventEmpresaId = (int) $pago->empresa_id;
            $eventPayload = [
                'pago_id' => $pago->id,
                'monto' => $pago->monto,
                'estado' => $pago->estado,
                'forma_pago_id' => $pago->forma_pago_id,
                'cliente_id' => $pago->cliente_id,
                'proveedor_id' => $pago->proveedor_id,
            ];

            app(OutboxService::class)->record(
                $eventEmpresaId,
                'pago.recibido',
                $eventPayload,
                'pago',
                $pago->id,
                OutboxEvent::CHANNEL_WEBHOOK
            );

            DB::afterCommit(static function () use ($eventEmpresaId, $eventPayload): void {
                PagoRecibidoEvent::dispatch($eventEmpresaId, $eventPayload, true);
            });

            return $pago;
        });
    }

    /**
     * @param Pago $model
     * @param array<string, mixed> $data
     * @return Pago
     */
    public function actualizar(Model $model, array $data): Model
    {
        return DB::transaction(function () use ($model, $data) {
            /** @var Pago $locked */
            $locked = Pago::where('eliminado', false)
                ->lockForUpdate()
                ->findOrFail($model->getKey());

            if ($locked->estado === 'pagado') {
                throw new BusinessException('No se puede modificar un pago ya procesado');
            }

            // No permitir reasignar cuentas asociadas en una actualización directa
            unset($data['cuenta_por_pagar_id'], $data['cuenta_por_cobrar_id']);

            $montoAnterior = $this->normalizarDecimal($locked->monto);

            if (array_key_exists('monto', $data)) {
                $nuevoMonto = $this->normalizarDecimal($data['monto']);
                if (bccomp($nuevoMonto, '0.00', 2) <= 0) {
                    throw new BusinessException('El monto del pago debe ser mayor a cero.');
                }
                $data['monto'] = $nuevoMonto;

                $diferencia = bcsub($nuevoMonto, $montoAnterior, 2);
                if (bccomp($diferencia, '0.00', 2) !== 0) {
                    if ($locked->cuenta_por_pagar_id) {
                        $this->aplicarDeltaCuentaPorPagar((int) $locked->cuenta_por_pagar_id, $diferencia);
                    }
                    if ($locked->cuenta_por_cobrar_id) {
                        $this->aplicarDeltaCuentaPorCobrar((int) $locked->cuenta_por_cobrar_id, $diferencia);
                    }
                }
            }

            $locked->update($data);

            return $locked->load($this->getRelationsForDetail());
        });
    }

    public function eliminar(Model $model): bool
    {
        return DB::transaction(function () use ($model): bool {
            /** @var Pago|null $locked */
            $locked = Pago::withTrashed()
                ->whereKey($model->getKey())
                ->lockForUpdate()
                ->first();

            if ($locked === null || $locked->trashed()) {
                // Idempotente: evitar revertir dos veces el saldo de la cuenta
                return false;
            }

            if ($locked->estado === 'pagado') {
                throw new BusinessException('No se puede eliminar un pago ya procesado');
            }

            $montoNegativo = bcsub('0.00', $this->normalizarDecimal($locked->monto), 2);

            if ($locked->cuenta_por_pagar_id) {
                $this->aplicarDeltaCuentaPorPagar((int) $locked->cuenta_por_pagar_id, $montoNegativo);
            }
            if ($locked->cuenta_por_cobrar_id) {
                $this->aplicarDeltaCuentaPorCobrar((int) $locked->cuenta_por_cobrar_id, $montoNegativo);
            }

            $locked->update(['activo' => false, 'eliminado' => true]);

            return true;
        });
    }

    /**
     * Resumen de pagos agrupados por forma de pago.
     *
     * @return \Illuminate\Database\Eloquent\Collection<int, Pago>
     */
    public function resumenPorFormaPago(int $empresaId): \Illuminate\Database\Eloquent\Collection
    {
        /** @var \Illuminate\Database\Eloquent\Collection<int, Pago> */
        return Pago::where('empresa_id', $empresaId)
            ->where('eliminado', false)
            ->where('estado', 'pagado')
            ->select('forma_pago_id', DB::raw('COUNT(*) as cantidad'), DB::raw('SUM(monto) as total'))
            ->groupBy('forma_pago_id')
            ->with('formaPago')
            ->get();
    }

    /**
     * @param numeric-string $delta
     */
    private function aplicarDeltaCuentaPorPagar(int $cuentaId, string $delta): void
    {
        /** @var CuentaPorPagar $cuenta */
        $cuenta = CuentaPorPagar::whereKey($cuentaId)->lockForUpdate()->firstOrFail();

        if ($cuenta->estado === 'Anulada') {
            throw new BusinessException('No se pueden aplicar pagos sobre una cuenta por pagar anulada.');
        }

        $montoOriginal = $this->normalizarDecimal($cuenta->monto_original);
        $pagadoActual = $this->normalizarDecimal($cuenta->monto_pagado);
        $pendienteActual = bcsub($montoOriginal, $pagadoActual, 2);

        if (bccomp($delta, '0.00', 2) > 0 && bccomp($delta, $pendienteActual, 2) > 0) {
            throw new BusinessException("El monto del pago excede el saldo pendiente ({$pendienteActual}).");
        }

        $nuevoPagado = bcadd($pagadoActual, $delta, 2);
        if (bccomp($nuevoPagado, '0.00', 2) < 0) {
            $nuevoPagado = '0.00';
        }
        $nuevoPendiente = bcsub($montoOriginal, $nuevoPagado, 2);
        $nuevoEstado = $this->resolverEstadoCuenta($montoOriginal, $nuevoPagado, $cuenta->fecha_vencimiento);

        $cuenta->update([
            'monto_pagado' => $nuevoPagado,
            'monto_pendiente' => $nuevoPendiente,
            'estado' => $nuevoEstado,
        ]);
    }

    /**
     * @param numeric-string $delta
     */
    private function aplicarDeltaCuentaPorCobrar(int $cuentaId, string $delta): void
    {
        /** @var CuentaPorCobrar $cuenta */
        $cuenta = CuentaPorCobrar::whereKey($cuentaId)->lockForUpdate()->firstOrFail();

        if ($cuenta->estado === 'Anulada') {
            throw new BusinessException('No se pueden aplicar pagos sobre una cuenta por cobrar anulada.');
        }

        $montoOriginal = $this->normalizarDecimal($cuenta->monto_original);
        $pagadoActual = $this->normalizarDecimal($cuenta->monto_pagado);
        $pendienteActual = bcsub($montoOriginal, $pagadoActual, 2);

        if (bccomp($delta, '0.00', 2) > 0 && bccomp($delta, $pendienteActual, 2) > 0) {
            throw new BusinessException("El monto del pago excede el saldo pendiente ({$pendienteActual}).");
        }

        $nuevoPagado = bcadd($pagadoActual, $delta, 2);
        if (bccomp($nuevoPagado, '0.00', 2) < 0) {
            $nuevoPagado = '0.00';
        }
        $nuevoPendiente = bcsub($montoOriginal, $nuevoPagado, 2);
        $nuevoEstado = $this->resolverEstadoCuenta($montoOriginal, $nuevoPagado, $cuenta->fecha_vencimiento);

        $cuenta->update([
            'monto_pagado' => $nuevoPagado,
            'monto_pendiente' => $nuevoPendiente,
            'estado' => $nuevoEstado,
        ]);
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
