<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\CuentaBancaria;
use App\Models\MovimientoBancario;
use Illuminate\Support\Facades\DB;

class MovimientoBancarioService
{
    /**
     * @param array<string, mixed> $data
     */
    public function crear(array $data, int $empresaId): MovimientoBancario
    {
        return DB::transaction(static function () use ($data, $empresaId): MovimientoBancario {
            $data['empresa_id'] = $empresaId;

            if (!isset($data['saldo_despues'])) {
                $cuentaBancaria = CuentaBancaria::findOrFail($data['cuenta_bancaria_id']);
                $saldoActual = (float) $cuentaBancaria->saldo_actual;
                $monto = (float) $data['monto'];

                $nuevoSaldo = in_array($data['tipo_movimiento'], ['deposito', 'transferencia_entrada', 'interes'], true)
                    ? $saldoActual + $monto
                    : $saldoActual - $monto;

                $data['saldo_despues'] = $nuevoSaldo;
                $cuentaBancaria->update(['saldo_actual' => $nuevoSaldo]);
            }

            $movimiento = MovimientoBancario::create($data);

            return $movimiento->load(['empresa', 'cuentaBancaria', 'asientoContable']);
        });
    }

    /**
     * @param array<string, mixed> $data
     */
    public function actualizar(MovimientoBancario $movimiento, array $data): MovimientoBancario
    {
        return DB::transaction(static function () use ($movimiento, $data): MovimientoBancario {
            $movimiento->update($data);

            return $movimiento->fresh(['empresa', 'cuentaBancaria', 'asientoContable']) ?? $movimiento;
        });
    }

    public function eliminar(MovimientoBancario $movimiento): bool
    {
        return DB::transaction(static function () use ($movimiento): bool {
            $cuentaBancaria = $movimiento->cuentaBancaria;
            if ($cuentaBancaria instanceof CuentaBancaria) {
                $saldoActual = (float) $cuentaBancaria->saldo_actual;
                $monto = (float) $movimiento->monto;
                $nuevoSaldo = $movimiento->esDeposito()
                    ? $saldoActual - $monto
                    : $saldoActual + $monto;

                $cuentaBancaria->update(['saldo_actual' => $nuevoSaldo]);
            }

            $movimiento->update(['eliminado' => true]);

            return true;
        });
    }

    public function conciliar(MovimientoBancario $movimiento): MovimientoBancario
    {
        return DB::transaction(static function () use ($movimiento): MovimientoBancario {
            $movimiento->conciliar();

            return $movimiento;
        });
    }
}
