<?php

declare(strict_types=1);

namespace App\Services\Tax;

use App\Models\ComprobanteRecibidoElectronico;
use App\Models\TipoCambioHistorial;
use App\Support\Money\BcMath;

/**
 * Helper compartido de conversión cambiaria CRC en bcmath, cálculo de IVA acreditable y sanitización CSV (FASE 61.2).
 */
class TaxCurrencyConverter
{
    /**
     * Neutraliza fórmulas peligrosas (CSV Injection / DDE) prefijando apóstrofe simple.
     */
    public function sanitizeCsvCell(string $value): string
    {
        if ($value === '') {
            return '';
        }

        $firstChar = $value[0];
        if (in_array($firstChar, ['=', '+', '-', '@', "\t", "\r"], true)) {
            return "'" . $value;
        }

        return $value;
    }

    /**
     * Determina el IVA acreditable de un comprobante recibido respetando `condicion_impuesto` DGT v4.4.
     *
     * @param numeric-string $ivaTotalCrc
     * @param numeric-string $tipoCambio
     * @return numeric-string
     */
    public function calcularIvaAcreditableComprobanteRecibido(
        ComprobanteRecibidoElectronico $comp,
        string $ivaTotalCrc,
        string $tipoCambio,
    ): string {
        $condicion = trim((string) ($comp->condicion_impuesto ?? '01'));

        if ($condicion === '04') {
            return '0.00';
        }

        if (in_array($condicion, ['02', '05'], true)) {
            if ($comp->monto_impuesto_acreditable !== null) {
                $acreditableCrc = $this->convertirACrc($comp->monto_impuesto_acreditable, $tipoCambio);
                if (bccomp($acreditableCrc, '0.00', 2) < 0) {
                    return '0.00';
                }

                return bccomp($acreditableCrc, $ivaTotalCrc, 2) > 0 ? $ivaTotalCrc : $acreditableCrc;
            }

            if (is_string($comp->xml_original) && $comp->xml_original !== '') {
                if (preg_match('/<MontoTotalImpuestoAcreditar>\s*([0-9]+(?:\.[0-9]+)?)\s*<\/MontoTotalImpuestoAcreditar>/', $comp->xml_original, $m) === 1) {
                    $acreditableCrc = $this->convertirACrc($m[1], $tipoCambio);

                    return bccomp($acreditableCrc, $ivaTotalCrc, 2) > 0 ? $ivaTotalCrc : $acreditableCrc;
                }
            }
        }

        return $ivaTotalCrc;
    }

    /**
     * Resuelve el tipo de cambio a CRC para una moneda y fecha dadas.
     *
     * @return numeric-string
     */
    public function resolverTipoCambio(string $moneda, mixed $tipoCambioRegistrado, string $fecha): string
    {
        $monedaNorm = strtoupper(trim($moneda));
        if ($monedaNorm === '' || $monedaNorm === 'CRC') {
            return '1.00000';
        }

        $tcReg = BcMath::decimal($tipoCambioRegistrado ?? 0, 5);
        if (bccomp($tcReg, '0.00000', 5) > 0 && bccomp($tcReg, '1.00000', 5) !== 0) {
            return $tcReg;
        }

        $hist = TipoCambioHistorial::where('moneda_origen', $monedaNorm)
            ->where('moneda_destino', 'CRC')
            ->whereDate('fecha', '<=', $fecha)
            ->orderByDesc('fecha')
            ->first();

        if ($hist !== null) {
            $tasa = $hist->tasa_venta ?? $hist->tasa_compra ?? null;
            if ($tasa !== null && (float) $tasa > 0) {
                return BcMath::decimal($tasa, 5);
            }
        }

        return bccomp($tcReg, '0.00000', 5) > 0 ? $tcReg : '1.00000';
    }

    /**
     * @param numeric-string $tipoCambio
     * @return numeric-string
     */
    public function convertirACrc(mixed $valor, string $tipoCambio): string
    {
        $monto = BcMath::decimal($valor ?? 0, 5);
        if (bccomp($tipoCambio, '1.00000', 5) === 0) {
            return BcMath::round($monto, 2);
        }

        return BcMath::round(bcmul($monto, $tipoCambio, 5), 2);
    }

    public function esNotaCredito(string $tipo): bool
    {
        $norm = strtolower(trim($tipo));

        return in_array($norm, ['03', 'nc', 'nota_credito', 'nota de credito', 'nota de crédito'], true);
    }
}
