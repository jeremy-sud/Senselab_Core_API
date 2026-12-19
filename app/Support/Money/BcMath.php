<?php

declare(strict_types=1);

namespace App\Support\Money;

/**
 * Normalización y redondeo aritmético estricto (`numeric-string`) para ext-bcmath.
 */
final class BcMath
{
    /**
     * Convierte un valor numérico arbitrario en `numeric-string` con `$scale` decimales.
     *
     * @return numeric-string
     */
    public static function decimal(mixed $valor, int $scale = 2): string
    {
        if ($valor === null || $valor === '') {
            return bcadd('0', '0', $scale);
        }

        if (is_int($valor)) {
            return bcadd((string) $valor, '0', $scale);
        }

        if (is_string($valor)) {
            $trimmed = trim($valor);
            if (is_numeric($trimmed) && ! str_contains(strtolower($trimmed), 'e')) {
                return bcadd($trimmed, '0', $scale);
            }
        }

        $formatted = number_format((float) $valor, $scale, '.', '');

        return is_numeric($formatted) ? $formatted : bcadd('0', '0', $scale);
    }

    /**
     * Redondeo mitad hacia arriba (half-away-from-zero) en precisión arbitraria.
     *
     * @param numeric-string $number
     * @return numeric-string
     */
    public static function round(string $number, int $precision = 2): string
    {
        $neg = str_starts_with($number, '-');
        $absRaw = $neg ? substr($number, 1) : $number;
        $abs = is_numeric($absRaw) ? $absRaw : '0';
        $halfRaw = '0.' . str_repeat('0', $precision) . '5';
        $half = is_numeric($halfRaw) ? $halfRaw : '0.005';
        $rounded = bcadd($abs, $half, $precision);
        $zeroRaw = '0.' . str_repeat('0', $precision);
        $zero = is_numeric($zeroRaw) ? $zeroRaw : '0.00';

        if ($neg && bccomp($rounded, $zero, $precision) > 0) {
            $negated = '-' . $rounded;

            return is_numeric($negated) ? $negated : $rounded;
        }

        return $rounded;
    }

    /**
     * Valor absoluto en precisión arbitraria.
     *
     * @param numeric-string $number
     * @return numeric-string
     */
    public static function abs(string $number, int $scale = 2): string
    {
        $normalized = bcadd($number, '0', $scale);
        if (str_starts_with($normalized, '-')) {
            $positive = substr($normalized, 1);

            return is_numeric($positive) ? $positive : bcadd('0', '0', $scale);
        }

        return $normalized;
    }
}
