<?php

declare(strict_types=1);

namespace App\Services\Contabilidad;

use App\Exceptions\BusinessException;
use App\Models\AsientoContable;
use App\Models\CuentaBancaria;
use App\Models\CuentaContable;
use App\Models\CuentaPorCobrar;
use App\Models\CuentaPorPagar;
use App\Services\AsientoContableService;
use App\Services\TipoCambioHistorialService;
use App\Support\Money\BcMath;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * Servicio de Revaluación Cambiaria NIC 21 (FASE 67.2).
 *
 * Calcula el diferencial cambiario no realizado en `bcmath` al tipo de cambio de cierre
 * sobre partidas monetarias abiertas en moneda extranjera (CxC, CxP y Cuentas Bancarias)
 * y opcionalmente contabiliza el asiento de ajuste balanceado y mayorizado.
 */
class RevaluacionCambiariaService
{
    public function __construct(
        private readonly AsientoContableService $asientoService,
        private readonly TipoCambioHistorialService $tipoCambioService,
    ) {
    }

    /**
     * @param array<string, mixed> $params
     * @return array<string, mixed>
     */
    public function ejecutarRevaluacion(int $empresaId, array $params, ?int $usuarioId = null): array
    {
        $fechaCorte = (string) ($params['fecha_corte'] ?? now()->toDateString());
        $moneda = strtoupper(trim((string) ($params['moneda'] ?? 'USD')));
        $preview = (bool) ($params['preview'] ?? true);

        [$tasaCompraCierre, $tasaVentaCierre] = $this->resolverTasasCierre($moneda, $fechaCorte, $params);

        /** @var list<array<string, mixed>> $partidas */
        $partidas = [];
        $gananciaTotal = '0.00';
        $perdidaTotal = '0.00';
        $deltaCxc = '0.00';
        $deltaCxp = '0.00';
        $deltaBancos = '0.00';

        // 1. Cuentas por Cobrar abiertas en moneda extranjera (activo monetario → tasa compra)
        $cxcs = CuentaPorCobrar::withoutGlobalScopes()
            ->where('empresa_id', $empresaId)
            ->where('eliminado', false)
            ->where('moneda', $moneda)
            ->where('monto_pendiente', '>', 0)
            ->whereNotIn('estado', ['Pagada', 'Anulada'])
            ->get();

        foreach ($cxcs as $cxc) {
            $saldoFx = BcMath::decimal($cxc->getAttribute('monto_pendiente') ?? 0, 6);
            $rawFecha = $cxc->getAttribute('fecha_emision');
            $fechaRef = $rawFecha instanceof CarbonInterface ? $rawFecha->toDateString() : $fechaCorte;
            $tasaHistorica = $this->resolverTasaHistorica($moneda, $fechaRef, 'compra', $tasaCompraCierre);
            $delta = BcMath::round(bcmul($saldoFx, bcsub($tasaCompraCierre, $tasaHistorica, 6), 6), 2);

            if (bccomp($delta, '0.00', 2) === 0) {
                continue;
            }

            $deltaCxc = bcadd($deltaCxc, $delta, 2);
            if (bccomp($delta, '0.00', 2) > 0) {
                $gananciaTotal = bcadd($gananciaTotal, $delta, 2);
            } else {
                $perdidaTotal = bcadd($perdidaTotal, BcMath::abs($delta, 2), 2);
            }

            $partidas[] = [
                'tipo' => 'cxc',
                'id' => $cxc->id,
                'documento' => $cxc->numero_documento,
                'fecha_referencia' => $fechaRef,
                'saldo_moneda_extranjera' => BcMath::round($saldoFx, 2),
                'tasa_historica' => $tasaHistorica,
                'tasa_cierre' => $tasaCompraCierre,
                'diferencial_crc' => $delta,
            ];
        }

        // 2. Cuentas por Pagar abiertas en moneda extranjera (pasivo monetario → tasa venta)
        $cxps = CuentaPorPagar::withoutGlobalScopes()
            ->where('empresa_id', $empresaId)
            ->where('eliminado', false)
            ->where('moneda', $moneda)
            ->where('monto_pendiente', '>', 0)
            ->whereNotIn('estado', ['Pagada', 'Anulada'])
            ->get();

        foreach ($cxps as $cxp) {
            $saldoFx = BcMath::decimal($cxp->getAttribute('monto_pendiente') ?? 0, 6);
            $rawFecha = $cxp->getAttribute('fecha_emision');
            $fechaRef = $rawFecha instanceof CarbonInterface ? $rawFecha->toDateString() : $fechaCorte;
            $tasaHistorica = $this->resolverTasaHistorica($moneda, $fechaRef, 'venta', $tasaVentaCierre);
            // En pasivos, si el TC baja se genera ganancia; si sube se genera pérdida
            $delta = BcMath::round(bcmul($saldoFx, bcsub($tasaHistorica, $tasaVentaCierre, 6), 6), 2);

            if (bccomp($delta, '0.00', 2) === 0) {
                continue;
            }

            $deltaCxp = bcadd($deltaCxp, $delta, 2);
            if (bccomp($delta, '0.00', 2) > 0) {
                $gananciaTotal = bcadd($gananciaTotal, $delta, 2);
            } else {
                $perdidaTotal = bcadd($perdidaTotal, BcMath::abs($delta, 2), 2);
            }

            $partidas[] = [
                'tipo' => 'cxp',
                'id' => $cxp->id,
                'documento' => $cxp->numero_documento,
                'fecha_referencia' => $fechaRef,
                'saldo_moneda_extranjera' => BcMath::round($saldoFx, 2),
                'tasa_historica' => $tasaHistorica,
                'tasa_cierre' => $tasaVentaCierre,
                'diferencial_crc' => $delta,
            ];
        }

        // 3. Cuentas Bancarias en moneda extranjera (activo monetario → tasa compra)
        $bancos = CuentaBancaria::withoutGlobalScopes()
            ->where('empresa_id', $empresaId)
            ->where('eliminado', false)
            ->where('activa', true)
            ->where('moneda', $moneda)
            ->where('saldo_actual', '!=', 0)
            ->get();

        $fechaMesAnterior = Carbon::parse($fechaCorte)->subMonthNoOverflow()->endOfMonth()->toDateString();

        foreach ($bancos as $banco) {
            $saldoFx = BcMath::decimal($banco->getAttribute('saldo_actual') ?? 0, 6);
            $tasaHistorica = $this->resolverTasaHistorica($moneda, $fechaMesAnterior, 'compra', $tasaCompraCierre);
            $delta = BcMath::round(bcmul($saldoFx, bcsub($tasaCompraCierre, $tasaHistorica, 6), 6), 2);

            if (bccomp($delta, '0.00', 2) === 0) {
                continue;
            }

            $deltaBancos = bcadd($deltaBancos, $delta, 2);
            if (bccomp($delta, '0.00', 2) > 0) {
                $gananciaTotal = bcadd($gananciaTotal, $delta, 2);
            } else {
                $perdidaTotal = bcadd($perdidaTotal, BcMath::abs($delta, 2), 2);
            }

            $partidas[] = [
                'tipo' => 'banco',
                'id' => $banco->id,
                'documento' => $banco->banco,
                'fecha_referencia' => $fechaMesAnterior,
                'saldo_moneda_extranjera' => BcMath::round($saldoFx, 2),
                'tasa_historica' => $tasaHistorica,
                'tasa_cierre' => $tasaCompraCierre,
                'diferencial_crc' => $delta,
            ];
        }

        $diferencialNeto = bcsub($gananciaTotal, $perdidaTotal, 2);
        $asiento = null;

        if (! $preview && bccomp($diferencialNeto, '0.00', 2) !== 0) {
            $asiento = $this->contabilizarDiferencial(
                $empresaId,
                $fechaCorte,
                $moneda,
                $deltaCxc,
                $deltaCxp,
                $deltaBancos,
                $params,
                $usuarioId
            );
        }

        return [
            'fecha_corte' => $fechaCorte,
            'moneda' => $moneda,
            'preview' => $preview,
            'tasa_compra_cierre' => $tasaCompraCierre,
            'tasa_venta_cierre' => $tasaVentaCierre,
            'resumen' => [
                'diferencial_cxc' => $deltaCxc,
                'diferencial_cxp' => $deltaCxp,
                'diferencial_bancos' => $deltaBancos,
                'ganancia_cambiaria_total' => $gananciaTotal,
                'perdida_cambiaria_total' => $perdidaTotal,
                'diferencial_neto' => $diferencialNeto,
            ],
            'partidas_evaluadas' => count($partidas),
            'partidas' => $partidas,
            'asiento_id' => $asiento?->id,
            'numero_asiento' => $asiento?->numero_asiento,
        ];
    }

    /**
     * @param array<string, mixed> $params
     * @return array{0: numeric-string, 1: numeric-string}
     */
    private function resolverTasasCierre(string $moneda, string $fechaCorte, array $params): array
    {
        if (isset($params['tipo_cambio_cierre']) && is_numeric($params['tipo_cambio_cierre'])) {
            $tasa = BcMath::decimal($params['tipo_cambio_cierre'], 6);
            if (bccomp($tasa, '0', 6) <= 0) {
                throw BusinessException::withCode('El tipo de cambio de cierre debe ser mayor a cero.', 'FX_RATE_INVALID', 422);
            }

            return [$tasa, $tasa];
        }

        $vigente = $this->tipoCambioService->vigente($moneda, 'CRC', $fechaCorte);
        if ($vigente === null) {
            throw BusinessException::withCode(
                "No existe tipo de cambio registrado para {$moneda}/CRC al {$fechaCorte}.",
                'FX_RATE_NOT_FOUND',
                422
            );
        }

        return [
            BcMath::decimal($vigente->getAttribute('tasa_compra') ?? 0, 6),
            BcMath::decimal($vigente->getAttribute('tasa_venta') ?? 0, 6),
        ];
    }

    /**
     * @param numeric-string $fallback
     * @return numeric-string
     */
    private function resolverTasaHistorica(string $moneda, string $fecha, string $tipo, string $fallback): string
    {
        $registro = $this->tipoCambioService->vigente($moneda, 'CRC', $fecha);
        if ($registro === null) {
            return $fallback;
        }

        $valor = $tipo === 'compra'
            ? $registro->getAttribute('tasa_compra')
            : $registro->getAttribute('tasa_venta');
        $tasa = BcMath::decimal($valor ?? 0, 6);

        return bccomp($tasa, '0', 6) > 0 ? $tasa : $fallback;
    }

    /**
     * @param numeric-string $deltaCxc
     * @param numeric-string $deltaCxp
     * @param numeric-string $deltaBancos
     * @param array<string, mixed> $params
     */
    private function contabilizarDiferencial(
        int $empresaId,
        string $fechaCorte,
        string $moneda,
        string $deltaCxc,
        string $deltaCxp,
        string $deltaBancos,
        array $params,
        ?int $usuarioId,
    ): AsientoContable {
        $ctaGanancia = $this->resolverCuenta($empresaId, isset($params['cuenta_ganancia_cambiaria_id']) ? (int) $params['cuenta_ganancia_cambiaria_id'] : null, ['Ingresos', 'Ingreso'], 'diferencial');
        $ctaPerdida = $this->resolverCuenta($empresaId, isset($params['cuenta_perdida_cambiaria_id']) ? (int) $params['cuenta_perdida_cambiaria_id'] : null, ['Gastos', 'Gasto'], 'diferencial');
        $ctaActivo = $this->resolverCuenta($empresaId, isset($params['cuenta_contrapartida_activo_id']) ? (int) $params['cuenta_contrapartida_activo_id'] : null, ['Activo', 'Activos'], 'cobrar');
        $ctaPasivo = $this->resolverCuenta($empresaId, isset($params['cuenta_contrapartida_pasivo_id']) ? (int) $params['cuenta_contrapartida_pasivo_id'] : null, ['Pasivo', 'Pasivos'], 'pagar');

        /** @var list<array<string, mixed>> $detalles */
        $detalles = [];

        $deltaActivos = bcadd($deltaCxc, $deltaBancos, 2);
        if (bccomp($deltaActivos, '0.00', 2) > 0) {
            $detalles[] = ['cuenta_contable_id' => $ctaActivo->id, 'debe' => $deltaActivos, 'haber' => '0.00', 'descripcion' => "Revaluación activos {$moneda} NIC 21"];
            $detalles[] = ['cuenta_contable_id' => $ctaGanancia->id, 'debe' => '0.00', 'haber' => $deltaActivos, 'descripcion' => "Ganancia cambiaria activos {$moneda}"];
        } elseif (bccomp($deltaActivos, '0.00', 2) < 0) {
            $abs = BcMath::abs($deltaActivos, 2);
            $detalles[] = ['cuenta_contable_id' => $ctaPerdida->id, 'debe' => $abs, 'haber' => '0.00', 'descripcion' => "Pérdida cambiaria activos {$moneda}"];
            $detalles[] = ['cuenta_contable_id' => $ctaActivo->id, 'debe' => '0.00', 'haber' => $abs, 'descripcion' => "Ajuste activos {$moneda} NIC 21"];
        }

        if (bccomp($deltaCxp, '0.00', 2) > 0) {
            $detalles[] = ['cuenta_contable_id' => $ctaPasivo->id, 'debe' => $deltaCxp, 'haber' => '0.00', 'descripcion' => "Reducción pasivos {$moneda} NIC 21"];
            $detalles[] = ['cuenta_contable_id' => $ctaGanancia->id, 'debe' => '0.00', 'haber' => $deltaCxp, 'descripcion' => "Ganancia cambiaria pasivos {$moneda}"];
        } elseif (bccomp($deltaCxp, '0.00', 2) < 0) {
            $abs = BcMath::abs($deltaCxp, 2);
            $detalles[] = ['cuenta_contable_id' => $ctaPerdida->id, 'debe' => $abs, 'haber' => '0.00', 'descripcion' => "Pérdida cambiaria pasivos {$moneda}"];
            $detalles[] = ['cuenta_contable_id' => $ctaPasivo->id, 'debe' => '0.00', 'haber' => $abs, 'descripcion' => "Incremento pasivos {$moneda} NIC 21"];
        }

        return DB::transaction(function () use ($empresaId, $fechaCorte, $moneda, $detalles, $usuarioId): AsientoContable {
            $borrador = $this->asientoService->crear([
                'empresa_id' => $empresaId,
                'fecha_asiento' => $fechaCorte,
                'tipo_asiento' => 'Automático',
                'origen' => 'RevaluacionCambiaria',
                'concepto' => "Revaluación cambiaria NIC 21 ({$moneda}) al {$fechaCorte}",
                'usuario_id' => $usuarioId ?? Auth::id(),
                'detalles' => $detalles,
            ]);

            return $this->asientoService->mayorizar($borrador);
        });
    }

    /**
     * @param list<string> $tiposPermitidos
     */
    private function resolverCuenta(int $empresaId, ?int $cuentaId, array $tiposPermitidos, string $keyword): CuentaContable
    {
        if ($cuentaId !== null) {
            /** @var CuentaContable|null $cuenta */
            $cuenta = CuentaContable::withoutGlobalScopes()
                ->where('empresa_id', $empresaId)
                ->where('id', $cuentaId)
                ->where('activo', true)
                ->where('eliminado', false)
                ->where('permite_movimientos', true)
                ->first();

            if ($cuenta === null) {
                throw BusinessException::withCode(
                    "Cuenta contable #{$cuentaId} inválida para revaluación cambiaria.",
                    'FX_ACCOUNT_INVALID',
                    422
                );
            }

            return $cuenta;
        }

        /** @var CuentaContable|null $auto */
        $auto = CuentaContable::withoutGlobalScopes()
            ->select('cuentas_contables.*')
            ->join('tipos_cuentas', 'cuentas_contables.tipo_cuenta_id', '=', 'tipos_cuentas.id')
            ->where('cuentas_contables.empresa_id', $empresaId)
            ->where('cuentas_contables.activo', true)
            ->where('cuentas_contables.eliminado', false)
            ->where('cuentas_contables.permite_movimientos', true)
            ->whereIn('tipos_cuentas.nombre', $tiposPermitidos)
            ->orderByRaw('CASE WHEN LOWER(cuentas_contables.nombre) LIKE ? THEN 0 ELSE 1 END', ["%{$keyword}%"])
            ->orderBy('cuentas_contables.codigo')
            ->first();

        if ($auto === null) {
            throw BusinessException::withCode(
                'Falta configurar una cuenta contable activa para contabilizar el diferencial cambiario NIC 21.',
                'FX_ACCOUNT_MISSING',
                422
            );
        }

        return $auto;
    }
}
