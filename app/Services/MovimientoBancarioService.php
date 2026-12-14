<?php

declare(strict_types=1);

namespace App\Services;

use App\Exceptions\BusinessException;
use App\Models\CuentaBancaria;
use App\Models\MovimientoBancario;
use Illuminate\Support\Facades\DB;

/**
 * Servicio de Movimientos Bancarios (Endurecido en FASE 50 — PERF-09).
 *
 * - Serializa mutaciones sobre `cuentas_bancarias.saldo_actual` con `SELECT ... FOR UPDATE`.
 * - Aritmética monetaria 100% `bcmath` (escala 2) en crear, actualizar y eliminar.
 * - Eliminación idempotente para evitar doble reversión de saldo bancario.
 */
class MovimientoBancarioService
{
    /** @var list<string> */
    private const TIPOS_INGRESO = ['deposito', 'transferencia_entrada', 'interes'];

    /**
     * @param array<string, mixed> $data
     */
    public function crear(array $data, int $empresaId): MovimientoBancario
    {
        $montoStr = $this->normalizarDecimal($data['monto'] ?? 0);
        if (bccomp($montoStr, '0.00', 2) <= 0) {
            throw new BusinessException('El monto del movimiento bancario debe ser mayor a cero.');
        }
        $data['monto'] = $montoStr;

        return DB::transaction(function () use ($data, $empresaId, $montoStr): MovimientoBancario {
            /** @var CuentaBancaria $cuentaBancaria */
            $cuentaBancaria = CuentaBancaria::withoutGlobalScopes()
                ->where('empresa_id', $empresaId)
                ->where('eliminado', false)
                ->whereKey((int) $data['cuenta_bancaria_id'])
                ->lockForUpdate()
                ->firstOrFail();

            $saldoActual = $this->normalizarDecimal($cuentaBancaria->saldo_actual);
            $tipo = strtolower(trim((string) ($data['tipo_movimiento'] ?? '')));

            $nuevoSaldo = $this->esIngreso($tipo)
                ? bcadd($saldoActual, $montoStr, 2)
                : bcsub($saldoActual, $montoStr, 2);

            if (!isset($data['saldo_despues'])) {
                $data['saldo_despues'] = $nuevoSaldo;
                $cuentaBancaria->update(['saldo_actual' => $nuevoSaldo]);
            }

            unset($data['empresa_id']);

            /** @var MovimientoBancario $movimiento */
            $movimiento = MovimientoBancario::createForTenant($empresaId, $data);

            return $movimiento->load(['empresa', 'cuentaBancaria', 'asientoContable']);
        });
    }

    /**
     * @param array<string, mixed> $data
     */
    public function actualizar(MovimientoBancario $movimiento, array $data): MovimientoBancario
    {
        return DB::transaction(function () use ($movimiento, $data): MovimientoBancario {
            /** @var MovimientoBancario $locked */
            $locked = MovimientoBancario::withoutGlobalScopes()
                ->whereKey($movimiento->getKey())
                ->where('eliminado', false)
                ->lockForUpdate()
                ->firstOrFail();

            unset($data['empresa_id'], $data['cuenta_bancaria_id']);

            $montoCambia = array_key_exists('monto', $data);
            $tipoCambia = array_key_exists('tipo_movimiento', $data);

            if ($montoCambia || $tipoCambia) {
                $nuevoMonto = $montoCambia
                    ? $this->normalizarDecimal($data['monto'])
                    : $this->normalizarDecimal($locked->monto);

                if (bccomp($nuevoMonto, '0.00', 2) <= 0) {
                    throw new BusinessException('El monto del movimiento bancario debe ser mayor a cero.');
                }

                $nuevoTipo = $tipoCambia
                    ? strtolower(trim((string) $data['tipo_movimiento']))
                    : strtolower(trim((string) $locked->tipo_movimiento));

                $viejoMonto = $this->normalizarDecimal($locked->monto);
                $viejoTipo = strtolower(trim((string) $locked->tipo_movimiento));

                $impactoViejo = $this->esIngreso($viejoTipo) ? $viejoMonto : bcsub('0.00', $viejoMonto, 2);
                $impactoNuevo = $this->esIngreso($nuevoTipo) ? $nuevoMonto : bcsub('0.00', $nuevoMonto, 2);
                $delta = bcsub($impactoNuevo, $impactoViejo, 2);

                if (bccomp($delta, '0.00', 2) !== 0) {
                    /** @var CuentaBancaria $cuentaBancaria */
                    $cuentaBancaria = CuentaBancaria::withoutGlobalScopes()
                        ->where('empresa_id', $locked->empresa_id)
                        ->whereKey($locked->cuenta_bancaria_id)
                        ->lockForUpdate()
                        ->firstOrFail();

                    $saldoActual = $this->normalizarDecimal($cuentaBancaria->saldo_actual);
                    $nuevoSaldo = bcadd($saldoActual, $delta, 2);
                    $cuentaBancaria->update(['saldo_actual' => $nuevoSaldo]);
                    $data['saldo_despues'] = $nuevoSaldo;
                }

                $data['monto'] = $nuevoMonto;
            }

            $locked->update($data);

            return $locked->fresh(['empresa', 'cuentaBancaria', 'asientoContable']) ?? $locked;
        });
    }

    public function eliminar(MovimientoBancario $movimiento): bool
    {
        return DB::transaction(function () use ($movimiento): bool {
            /** @var MovimientoBancario|null $locked */
            $locked = MovimientoBancario::withoutGlobalScopes()
                ->whereKey($movimiento->getKey())
                ->lockForUpdate()
                ->first();

            if ($locked === null || $locked->trashed()) {
                return false;
            }

            /** @var CuentaBancaria|null $cuentaBancaria */
            $cuentaBancaria = CuentaBancaria::withoutGlobalScopes()
                ->where('empresa_id', $locked->empresa_id)
                ->whereKey($locked->cuenta_bancaria_id)
                ->lockForUpdate()
                ->first();

            if ($cuentaBancaria !== null) {
                $saldoActual = $this->normalizarDecimal($cuentaBancaria->saldo_actual);
                $monto = $this->normalizarDecimal($locked->monto);
                $nuevoSaldo = $this->esIngreso(strtolower(trim((string) $locked->tipo_movimiento)))
                    ? bcsub($saldoActual, $monto, 2)
                    : bcadd($saldoActual, $monto, 2);

                $cuentaBancaria->update(['saldo_actual' => $nuevoSaldo]);
            }

            $locked->update(['eliminado' => true]);

            return true;
        });
    }

    public function conciliar(MovimientoBancario $movimiento): MovimientoBancario
    {
        return DB::transaction(static function () use ($movimiento): MovimientoBancario {
            /** @var MovimientoBancario $locked */
            $locked = MovimientoBancario::withoutGlobalScopes()
                ->whereKey($movimiento->getKey())
                ->where('eliminado', false)
                ->lockForUpdate()
                ->firstOrFail();

            $locked->conciliar();

            return $locked->fresh() ?? $locked;
        });
    }

    private function esIngreso(string $tipo): bool
    {
        return in_array($tipo, self::TIPOS_INGRESO, true);
    }

    private function normalizarDecimal(mixed $valor): string
    {
        if (is_string($valor) && is_numeric(trim($valor))) {
            return bcadd(trim($valor), '0', 2);
        }

        return number_format((float) $valor, 2, '.', '');
    }
}
