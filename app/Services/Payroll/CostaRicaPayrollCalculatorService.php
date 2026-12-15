<?php

declare(strict_types=1);

namespace App\Services\Payroll;

use App\Exceptions\BusinessException;
use App\Models\ParametroPlanilla;
use Carbon\Carbon;
use Carbon\CarbonInterface;

/**
 * Motor regulatorio de cálculo de planilla de Costa Rica 100% en aritmética exacta `bcmath`
 * y 100% conducido por la tabla paramétrica versionada `parametros_planilla` (FASE 56 — DOM-12 / FASE 26.1).
 *
 * Cubre:
 * - Cargas sociales CCSS (Cuota Obrera + Cuota Patronal + LPT + INS Riesgos del Trabajo)
 * - Impuesto Único sobre el Salario por tramos progresivos (Art. 33 LISR) y créditos familiares (Art. 34)
 * - Horas extra ordinarias (1.5x Art. 139 CT) y dobles en feriado/descanso (2.0x Art. 148 CT)
 * - Provisión y cálculo de Aguinaldo (1/12 Ley 2412, exento de CCSS y Renta)
 * - Vacaciones (Art. 153 CT) y Liquidación laboral (Preaviso Art. 28 + Cesantía Art. 29 tope 8 años)
 */
class CostaRicaPayrollCalculatorService
{
    private const int SCALE_INTERMEDIATE = 6;
    private const int SCALE_CURRENCY = 2;

    /**
     * Calcula el monto de horas extra simples (1.5x) y dobles (2.0x) en `bcmath`.
     *
     * @return array{valor_hora_ordinaria: numeric-string, monto_horas_simples: numeric-string, monto_horas_dobles: numeric-string, monto_total_horas_extras: numeric-string}
     */
    public function calcularHorasExtra(
        string $salarioMensual,
        CarbonInterface|string $fecha,
        string $horasExtraSimples = '0',
        string $horasExtraDobles = '0',
        int $horasMensualesBase = 240
    ): array {
        $salario = $this->normalizeAmount($salarioMensual);
        $simples = $this->normalizeAmount($horasExtraSimples);
        $dobles = $this->normalizeAmount($horasExtraDobles);

        if ($horasMensualesBase <= 0) {
            throw new BusinessException('Las horas mensuales base deben ser mayores a cero.');
        }

        if (bccomp($salario, '0.00', self::SCALE_CURRENCY) < 0 || bccomp($simples, '0.00', self::SCALE_CURRENCY) < 0 || bccomp($dobles, '0.00', self::SCALE_CURRENCY) < 0) {
            throw new BusinessException('El salario y las horas extra no pueden ser negativos.');
        }

        $prestaciones = ParametroPlanilla::obtenerVigentesPorTipo(ParametroPlanilla::TIPO_PRESTACION, $fecha)
            ->keyBy('clave');

        $paramSimple = $prestaciones->get('hora_extra_simple');
        $paramDoble = $prestaciones->get('hora_extra_doble');
        $factorSimplePct = $this->normalizeAmount(
            $paramSimple instanceof ParametroPlanilla && $paramSimple->porcentaje !== null ? (string) $paramSimple->porcentaje : '150.0000',
            4
        );
        $factorDoblePct = $this->normalizeAmount(
            $paramDoble instanceof ParametroPlanilla && $paramDoble->porcentaje !== null ? (string) $paramDoble->porcentaje : '200.0000',
            4
        );

        $factorSimple = bcdiv($factorSimplePct, '100', self::SCALE_INTERMEDIATE);
        $factorDoble = bcdiv($factorDoblePct, '100', self::SCALE_INTERMEDIATE);

        $divisor = (string) $horasMensualesBase;
        $valorHora = bcdiv($salario, $divisor, self::SCALE_INTERMEDIATE);

        $montoSimplesRaw = bcmul(bcmul($valorHora, $simples, self::SCALE_INTERMEDIATE), $factorSimple, self::SCALE_INTERMEDIATE);
        $montoDoblesRaw = bcmul(bcmul($valorHora, $dobles, self::SCALE_INTERMEDIATE), $factorDoble, self::SCALE_INTERMEDIATE);

        $montoSimples = $this->bcRound($montoSimplesRaw, self::SCALE_CURRENCY);
        $montoDobles = $this->bcRound($montoDoblesRaw, self::SCALE_CURRENCY);
        $total = bcadd($montoSimples, $montoDobles, self::SCALE_CURRENCY);

        return [
            'valor_hora_ordinaria' => $this->bcRound($valorHora, self::SCALE_CURRENCY),
            'monto_horas_simples' => $montoSimples,
            'monto_horas_dobles' => $montoDobles,
            'monto_total_horas_extras' => $total,
        ];
    }

    /**
     * Calcula el Impuesto Único sobre el Salario mensual por tramos progresivos (Art. 33 LISR)
     * aplicando créditos fiscales familiares (Art. 34 LISR) en `bcmath`.
     *
     * @return array{
     *     impuesto_bruto: numeric-string,
     *     creditos_fiscales: numeric-string,
     *     impuesto_neto: numeric-string,
     *     tramos: array<int, array{clave: string, porcentaje: numeric-string, base_gravada: numeric-string, impuesto: numeric-string}>
     * }
     */
    public function calcularImpuestoSalario(
        string $salarioGravableMensual,
        CarbonInterface|string $fecha,
        int $cantidadHijos = 0,
        bool $aplicaConyuge = false
    ): array {
        $salario = $this->normalizeAmount($salarioGravableMensual);
        if (bccomp($salario, '0.00', self::SCALE_CURRENCY) <= 0) {
            return [
                'impuesto_bruto' => '0.00',
                'creditos_fiscales' => '0.00',
                'impuesto_neto' => '0.00',
                'tramos' => [],
            ];
        }

        $tramos = ParametroPlanilla::obtenerVigentesPorTipo(ParametroPlanilla::TIPO_LISR_TRAMO, $fecha);
        if ($tramos->isEmpty()) {
            throw new BusinessException('No existen parámetros vigentes de tramos LISR en parametros_planilla.');
        }

        $impuestoBrutoRaw = '0.000000';
        $desgloseTramos = [];

        foreach ($tramos as $tramo) {
            $desde = $this->normalizeAmount((string) ($tramo->monto_desde ?? '0.00'));
            $hasta = $tramo->monto_hasta !== null ? $this->normalizeAmount((string) $tramo->monto_hasta) : null;
            $porcentaje = $this->normalizeAmount((string) ($tramo->porcentaje ?? '0.0000'), 4);

            if (bccomp($salario, $desde, self::SCALE_CURRENCY) <= 0) {
                continue;
            }

            $techoAplicable = $hasta !== null && bccomp($salario, $hasta, self::SCALE_CURRENCY) > 0
                ? $hasta
                : $salario;

            $baseTramo = bcsub($techoAplicable, $desde, self::SCALE_CURRENCY);
            if (bccomp($baseTramo, '0.00', self::SCALE_CURRENCY) <= 0) {
                continue;
            }

            $tasa = bcdiv($porcentaje, '100', self::SCALE_INTERMEDIATE);
            $impuestoTramoRaw = bcmul($baseTramo, $tasa, self::SCALE_INTERMEDIATE);
            $impuestoBrutoRaw = bcadd($impuestoBrutoRaw, $impuestoTramoRaw, self::SCALE_INTERMEDIATE);

            $desgloseTramos[] = [
                'clave' => (string) $tramo->clave,
                'porcentaje' => $porcentaje,
                'base_gravada' => $baseTramo,
                'impuesto' => $this->bcRound($impuestoTramoRaw, self::SCALE_CURRENCY),
            ];
        }

        $impuestoBruto = $this->bcRound($impuestoBrutoRaw, self::SCALE_CURRENCY);

        // Créditos fiscales familiares (Art. 34 LISR)
        $creditosConfig = ParametroPlanilla::obtenerVigentesPorTipo(ParametroPlanilla::TIPO_LISR_CREDITO, $fecha)
            ->keyBy('clave');

        $paramHijo = $creditosConfig->get('credito_hijo');
        $paramConyuge = $creditosConfig->get('credito_conyuge');
        $creditoHijo = $this->normalizeAmount(
            $paramHijo instanceof ParametroPlanilla && $paramHijo->monto_fijo !== null ? (string) $paramHijo->monto_fijo : '0.00'
        );
        $creditoConyuge = $this->normalizeAmount(
            $paramConyuge instanceof ParametroPlanilla && $paramConyuge->monto_fijo !== null ? (string) $paramConyuge->monto_fijo : '0.00'
        );

        /** @var numeric-string $hijosStr */
        $hijosStr = (string) max(0, $cantidadHijos);
        $totalCreditos = bcmul($creditoHijo, $hijosStr, self::SCALE_CURRENCY);
        if ($aplicaConyuge) {
            $totalCreditos = bcadd($totalCreditos, $creditoConyuge, self::SCALE_CURRENCY);
        }

        $neto = bcsub($impuestoBruto, $totalCreditos, self::SCALE_CURRENCY);
        if (bccomp($neto, '0.00', self::SCALE_CURRENCY) < 0) {
            $neto = '0.00';
        }

        return [
            'impuesto_bruto' => $impuestoBruto,
            'creditos_fiscales' => $totalCreditos,
            'impuesto_neto' => $neto,
            'tramos' => $desgloseTramos,
        ];
    }

    /**
     * Calcula la planilla completa de un empleado (devengado, cargas obreras/patronales CCSS,
     * INS Riesgos del Trabajo, Impuesto al Salario, salario neto y provisiones de aguinaldo/vacaciones).
     *
     * @return array<string, mixed>
     */
    public function calcularNominaEmpleado(
        string $salarioBase,
        CarbonInterface|string $fecha,
        string $horasExtraSimples = '0',
        string $horasExtraDobles = '0',
        string $bonificaciones = '0',
        string $otrasDeducciones = '0',
        int $cantidadHijos = 0,
        bool $aplicaConyuge = false,
        ?string $porcentajeInsRiesgos = null
    ): array {
        $fechaCarbon = $fecha instanceof CarbonInterface ? $fecha : Carbon::parse($fecha);
        $salario = $this->normalizeAmount($salarioBase);
        $bonif = $this->normalizeAmount($bonificaciones);
        $otras = $this->normalizeAmount($otrasDeducciones);

        if (bccomp($salario, '0.00', self::SCALE_CURRENCY) < 0 || bccomp($bonif, '0.00', self::SCALE_CURRENCY) < 0 || bccomp($otras, '0.00', self::SCALE_CURRENCY) < 0) {
            throw new BusinessException('Los montos salariales y deducciones no pueden ser negativos.');
        }

        $extras = $this->calcularHorasExtra($salario, $fechaCarbon, $horasExtraSimples, $horasExtraDobles);
        $totalDevengado = bcadd(bcadd($salario, $extras['monto_total_horas_extras'], self::SCALE_CURRENCY), $bonif, self::SCALE_CURRENCY);

        // 1. CCSS Obrero (sumatoria de rubros activos en parametros_planilla)
        $rubrosObreros = ParametroPlanilla::obtenerVigentesPorTipo(ParametroPlanilla::TIPO_CCSS_OBRERO, $fechaCarbon);
        if ($rubrosObreros->isEmpty()) {
            throw new BusinessException('No existen parámetros vigentes de CCSS obrero en parametros_planilla.');
        }

        $tasaObreraTotal = '0.0000';
        $desgloseObrero = [];
        foreach ($rubrosObreros as $rubro) {
            $pct = $this->normalizeAmount((string) ($rubro->porcentaje ?? '0.0000'), 4);
            $tasaObreraTotal = bcadd($tasaObreraTotal, $pct, 4);
            $montoRubro = $this->bcRound(
                bcmul($totalDevengado, bcdiv($pct, '100', self::SCALE_INTERMEDIATE), self::SCALE_INTERMEDIATE),
                self::SCALE_CURRENCY
            );
            $desgloseObrero[$rubro->clave] = [
                'nombre' => $rubro->nombre,
                'porcentaje' => $pct,
                'monto' => $montoRubro,
            ];
        }
        $ccssObrero = $this->bcRound(
            bcmul($totalDevengado, bcdiv($tasaObreraTotal, '100', self::SCALE_INTERMEDIATE), self::SCALE_INTERMEDIATE),
            self::SCALE_CURRENCY
        );

        // 2. CCSS Patronal + LPT + Instituciones
        $rubrosPatronales = ParametroPlanilla::obtenerVigentesPorTipo(ParametroPlanilla::TIPO_CCSS_PATRONAL, $fechaCarbon);
        if ($rubrosPatronales->isEmpty()) {
            throw new BusinessException('No existen parámetros vigentes de CCSS patronal en parametros_planilla.');
        }

        $tasaPatronalTotal = '0.0000';
        $desglosePatronal = [];
        foreach ($rubrosPatronales as $rubro) {
            $pct = $this->normalizeAmount((string) ($rubro->porcentaje ?? '0.0000'), 4);
            $tasaPatronalTotal = bcadd($tasaPatronalTotal, $pct, 4);
            $montoRubro = $this->bcRound(
                bcmul($totalDevengado, bcdiv($pct, '100', self::SCALE_INTERMEDIATE), self::SCALE_INTERMEDIATE),
                self::SCALE_CURRENCY
            );
            $desglosePatronal[$rubro->clave] = [
                'nombre' => $rubro->nombre,
                'porcentaje' => $pct,
                'monto' => $montoRubro,
            ];
        }
        $ccssPatronal = $this->bcRound(
            bcmul($totalDevengado, bcdiv($tasaPatronalTotal, '100', self::SCALE_INTERMEDIATE), self::SCALE_INTERMEDIATE),
            self::SCALE_CURRENCY
        );

        // 3. INS Riesgos del Trabajo (patronal)
        $insParams = ParametroPlanilla::obtenerVigentesPorTipo(ParametroPlanilla::TIPO_INS_RIESGOS, $fechaCarbon);
        $primerIns = $insParams->first();
        $pctIns = $porcentajeInsRiesgos !== null
            ? $this->normalizeAmount($porcentajeInsRiesgos, 4)
            : $this->normalizeAmount(
                $primerIns instanceof ParametroPlanilla && $primerIns->porcentaje !== null ? (string) $primerIns->porcentaje : '1.0000',
                4
            );

        $insRiesgos = $this->bcRound(
            bcmul($totalDevengado, bcdiv($pctIns, '100', self::SCALE_INTERMEDIATE), self::SCALE_INTERMEDIATE),
            self::SCALE_CURRENCY
        );

        // 4. Impuesto Único sobre el Salario (Art. 33–34 LISR sobre total devengado)
        $renta = $this->calcularImpuestoSalario($totalDevengado, $fechaCarbon, $cantidadHijos, $aplicaConyuge);

        // 5. Totales y validación estricta de salario neto >= 0
        $totalDeducciones = bcadd(
            bcadd($ccssObrero, $renta['impuesto_neto'], self::SCALE_CURRENCY),
            $otras,
            self::SCALE_CURRENCY
        );
        $salarioNeto = bcsub($totalDevengado, $totalDeducciones, self::SCALE_CURRENCY);

        if (bccomp($salarioNeto, '0.00', self::SCALE_CURRENCY) < 0) {
            throw new BusinessException(
                "El salario neto calculado ({$salarioNeto}) no puede ser negativo; revise las deducciones aplicadas."
            );
        }

        // 6. Provisiones mensuales (Aguinaldo 1/12 exento de cargas/renta, Vacaciones Art. 153)
        $prestaciones = ParametroPlanilla::obtenerVigentesPorTipo(ParametroPlanilla::TIPO_PRESTACION, $fechaCarbon)
            ->keyBy('clave');

        $paramAguinaldo = $prestaciones->get('aguinaldo_provision');
        $paramVacaciones = $prestaciones->get('vacaciones_provision');
        $pctAguinaldo = $this->normalizeAmount(
            $paramAguinaldo instanceof ParametroPlanilla && $paramAguinaldo->porcentaje !== null ? (string) $paramAguinaldo->porcentaje : '8.3333',
            4
        );
        $pctVacaciones = $this->normalizeAmount(
            $paramVacaciones instanceof ParametroPlanilla && $paramVacaciones->porcentaje !== null ? (string) $paramVacaciones->porcentaje : '4.1667',
            4
        );

        $provisionAguinaldo = $this->bcRound(bcdiv($totalDevengado, '12', self::SCALE_INTERMEDIATE), self::SCALE_CURRENCY);
        $provisionVacaciones = $this->bcRound(
            bcmul($totalDevengado, bcdiv($pctVacaciones, '100', self::SCALE_INTERMEDIATE), self::SCALE_INTERMEDIATE),
            self::SCALE_CURRENCY
        );

        return [
            'fecha_calculo' => $fechaCarbon->toDateString(),
            'salario_bruto' => $salario,
            'horas_extras_simples' => $this->normalizeAmount($horasExtraSimples),
            'horas_extras_dobles' => $this->normalizeAmount($horasExtraDobles),
            'horas_extras_total' => bcadd($this->normalizeAmount($horasExtraSimples), $this->normalizeAmount($horasExtraDobles), self::SCALE_CURRENCY),
            'monto_horas_extras' => $extras['monto_total_horas_extras'],
            'bonificaciones' => $bonif,
            'total_devengado' => $totalDevengado,
            'tasa_ccss_obrero_pct' => $tasaObreraTotal,
            'tasa_ccss_patronal_pct' => $tasaPatronalTotal,
            'tasa_ins_riesgos_pct' => $pctIns,
            'ccss_obrero' => $ccssObrero,
            'ccss_patronal' => $ccssPatronal,
            'ins_riesgos' => $insRiesgos,
            'impuesto_renta' => $renta['impuesto_neto'],
            'otras_deducciones' => $otras,
            'total_deducciones' => $totalDeducciones,
            'salario_neto' => $salarioNeto,
            'provision_aguinaldo' => $provisionAguinaldo,
            'provision_aguinaldo_pct' => $pctAguinaldo,
            'provision_vacaciones' => $provisionVacaciones,
            'desglose_ccss_obrero' => $desgloseObrero,
            'desglose_ccss_patronal' => $desglosePatronal,
            'desglose_renta' => $renta,
        ];
    }

    /**
     * Calcula el Aguinaldo (Ley 2412: suma de salarios devengados dic–nov dividido entre 12).
     * El aguinaldo en Costa Rica está 100% exento de cargas sociales CCSS e Impuesto al Salario.
     *
     * @param array<int, string|int|float> $salariosDevengadosPeriodo
     * @return array{total_salarios_acumulados: string, aguinaldo_bruto: string, deducciones: string, aguinaldo_neto: string}
     */
    public function calcularAguinaldo(array $salariosDevengadosPeriodo): array
    {
        $acumulado = '0.00';
        foreach ($salariosDevengadosPeriodo as $salario) {
            $monto = $this->normalizeAmount((string) $salario);
            if (bccomp($monto, '0.00', self::SCALE_CURRENCY) < 0) {
                throw new BusinessException('Los salarios del período de aguinaldo no pueden ser negativos.');
            }
            $acumulado = bcadd($acumulado, $monto, self::SCALE_CURRENCY);
        }

        $aguinaldo = $this->bcRound(bcdiv($acumulado, '12', self::SCALE_INTERMEDIATE), self::SCALE_CURRENCY);

        return [
            'total_salarios_acumulados' => $acumulado,
            'aguinaldo_bruto' => $aguinaldo,
            'deducciones' => '0.00',
            'aguinaldo_neto' => $aguinaldo,
        ];
    }

    /**
     * Calcula días y monto de vacaciones acumuladas (Art. 153 Código de Trabajo CR: 1 día por mes).
     *
     * @return array{dias_acumulados: string, dias_disfrutados: string, dias_pendientes: string, valor_dia: string, monto_vacaciones: string}
     */
    public function calcularVacaciones(
        string $salarioMensual,
        int $mesesTrabajados,
        string $diasDisfrutados = '0'
    ): array {
        $salario = $this->normalizeAmount($salarioMensual);
        $disfrutados = $this->normalizeAmount($diasDisfrutados);
        /** @var numeric-string $mesesStr */
        $mesesStr = (string) max(0, $mesesTrabajados);

        $diasAcumulados = $this->normalizeAmount($mesesStr);
        $diasPendientes = bcsub($diasAcumulados, $disfrutados, self::SCALE_CURRENCY);
        if (bccomp($diasPendientes, '0.00', self::SCALE_CURRENCY) < 0) {
            $diasPendientes = '0.00';
        }

        $valorDia = bcdiv($salario, '30', self::SCALE_INTERMEDIATE);
        $monto = $this->bcRound(bcmul($valorDia, $diasPendientes, self::SCALE_INTERMEDIATE), self::SCALE_CURRENCY);

        return [
            'dias_acumulados' => $diasAcumulados,
            'dias_disfrutados' => $disfrutados,
            'dias_pendientes' => $diasPendientes,
            'valor_dia' => $this->bcRound($valorDia, self::SCALE_CURRENCY),
            'monto_vacaciones' => $monto,
        ];
    }

    /**
     * Calcula Preaviso (Art. 28 CT) y Auxilio de Cesantía (Art. 29 CT — tope legal 8 años) en `bcmath`.
     *
     * @return array{dias_preaviso: int, monto_preaviso: string, dias_cesantia: string, monto_cesantia: string, total_liquidacion: string}
     */
    public function calcularLiquidacion(
        string $salarioPromedioMensual,
        int $mesesAntiguedad,
        CarbonInterface|string $fecha,
        bool $conResponsabilidadPatronal = true,
        bool $preavisoTrabajado = true
    ): array {
        $salario = $this->normalizeAmount($salarioPromedioMensual);
        $valorDia = bcdiv($salario, '30', self::SCALE_INTERMEDIATE);

        // Preaviso (Art. 28 CT)
        $diasPreaviso = 0;
        if ($conResponsabilidadPatronal && ! $preavisoTrabajado) {
            if ($mesesAntiguedad >= 12) {
                $diasPreaviso = 30;
            } elseif ($mesesAntiguedad >= 6) {
                $diasPreaviso = 15;
            } elseif ($mesesAntiguedad >= 3) {
                $diasPreaviso = 7;
            }
        }
        /** @var numeric-string $diasPreavisoStr */
        $diasPreavisoStr = (string) $diasPreaviso;
        $montoPreaviso = $this->bcRound(bcmul($valorDia, $diasPreavisoStr, self::SCALE_INTERMEDIATE), self::SCALE_CURRENCY);

        // Cesantía (Art. 29 CT — tabla en parametros_planilla, máximo 8 años)
        $diasCesantia = '0.00';
        if ($conResponsabilidadPatronal && $mesesAntiguedad >= 3) {
            if ($mesesAntiguedad < 6) {
                $diasCesantia = '7.00';
            } elseif ($mesesAntiguedad < 12) {
                $diasCesantia = '14.00';
            } else {
                $aniosCompletos = min(8, intdiv($mesesAntiguedad, 12));
                $tramos = ParametroPlanilla::obtenerVigentesPorTipo(ParametroPlanilla::TIPO_CESANTIA_TRAMO, $fecha);

                $diasPorAnio = '19.50';
                foreach ($tramos as $tramo) {
                    $desde = (float) ($tramo->monto_desde ?? 0);
                    $hasta = $tramo->monto_hasta !== null ? (float) $tramo->monto_hasta : null;
                    if ($mesesAntiguedad >= $desde && ($hasta === null || $mesesAntiguedad <= $hasta)) {
                        $diasPorAnio = $this->normalizeAmount((string) ($tramo->monto_fijo ?? '19.50'));
                        break;
                    }
                }

                /** @var numeric-string $aniosStr */
                $aniosStr = (string) $aniosCompletos;
                $diasCesantia = $this->bcRound(bcmul($diasPorAnio, $aniosStr, self::SCALE_INTERMEDIATE), self::SCALE_CURRENCY);
            }
        }

        $montoCesantia = $this->bcRound(bcmul($valorDia, $diasCesantia, self::SCALE_INTERMEDIATE), self::SCALE_CURRENCY);
        $total = bcadd($montoPreaviso, $montoCesantia, self::SCALE_CURRENCY);

        return [
            'dias_preaviso' => $diasPreaviso,
            'monto_preaviso' => $montoPreaviso,
            'dias_cesantia' => $diasCesantia,
            'monto_cesantia' => $montoCesantia,
            'total_liquidacion' => $total,
        ];
    }

    /**
     * Redondeo half-up exacto en `bcmath`.
     *
     * @param numeric-string $value
     * @return numeric-string
     */
    public function bcRound(string $value, int $precision = 2): string
    {
        $isNegative = str_starts_with($value, '-');
        $absValue = $isNegative ? substr($value, 1) : $value;
        /** @var numeric-string $absNumeric */
        $absNumeric = $absValue;

        $halfStep = bcdiv('5', bcpow('10', (string) ($precision + 1), 0), $precision + 1);
        $rounded = bcadd($absNumeric, $halfStep, $precision);

        if ($isNegative && bccomp($rounded, '0', $precision) > 0) {
            return bcsub('0', $rounded, $precision);
        }

        return $rounded;
    }

    /**
     * Normaliza un valor numérico a `numeric-string` con escala fija.
     *
     * @return numeric-string
     */
    public function normalizeAmount(string|int|float $value, int $scale = self::SCALE_CURRENCY): string
    {
        $clean = trim((string) $value);
        if ($clean === '' || ! is_numeric($clean)) {
            $clean = '0';
        }

        return bcadd($clean, '0', $scale);
    }
}
