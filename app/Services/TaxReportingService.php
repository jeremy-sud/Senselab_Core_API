<?php

declare(strict_types=1);

namespace App\Services;

use App\Services\Tax\DeclaracionD104Calculator;
use App\Services\Tax\DeclaracionD151Exporter;
use App\Services\Tax\ResumenAnualTributarioAggregator;
use App\Services\Tax\TaxCurrencyConverter;

/**
 * Fachada de Reportes Fiscales DGT Costa Rica (FASE 49 / FASE 61.2).
 *
 * Delega D-104 (`DeclaracionD104Calculator`), D-151 + CSV (`DeclaracionD151Exporter`)
 * y tablero anual (`ResumenAnualTributarioAggregator`) preservando la API pública exacta.
 */
class TaxReportingService
{
    public const float D151_DEFAULT_THRESHOLD_CRC = 2500000.00;

    public const float D151_SERVICES_THRESHOLD_CRC = 50000.00;

    private readonly TaxCurrencyConverter $converter;

    private readonly DeclaracionD104Calculator $d104Calculator;

    private readonly DeclaracionD151Exporter $d151Exporter;

    private readonly ResumenAnualTributarioAggregator $resumenAnualAggregator;

    public function __construct(
        ?TaxCurrencyConverter $converter = null,
        ?DeclaracionD104Calculator $d104Calculator = null,
        ?DeclaracionD151Exporter $d151Exporter = null,
        ?ResumenAnualTributarioAggregator $resumenAnualAggregator = null,
    ) {
        $this->converter = $converter ?? new TaxCurrencyConverter();
        $this->d104Calculator = $d104Calculator ?? new DeclaracionD104Calculator($this->converter);
        $this->d151Exporter = $d151Exporter ?? new DeclaracionD151Exporter($this->converter);
        $this->resumenAnualAggregator = $resumenAnualAggregator ?? new ResumenAnualTributarioAggregator(
            $this->converter,
            $this->d151Exporter,
        );
    }

    /**
     * Genera la consolidación mensual D-104 (IVA Débito Fiscal vs IVA Crédito Fiscal).
     *
     * @return array<string, mixed>
     */
    public function generarD104(
        int $empresaId,
        int $anio,
        int $mes,
        bool $guardarBorrador = false,
        bool $incluirOrdenesCompra = false,
    ): array {
        return $this->d104Calculator->generarD104($empresaId, $anio, $mes, $guardarBorrador, $incluirOrdenesCompra);
    }

    /**
     * Genera la Declaración Anual D-151 (Resolución DGT-R-071-2019).
     *
     * @param list<array{codigo_operacion: string, tipo_identificacion: string, numero_identificacion: string, nombre: string, monto_neto: string|float|int, monto_impuesto?: string|float|int, monto_total?: string|float|int}> $operacionesEspecificas
     * @return array<string, mixed>
     */
    public function generarD151(
        int $empresaId,
        int $anio,
        float $umbralColones = self::D151_DEFAULT_THRESHOLD_CRC,
        array $operacionesEspecificas = [],
    ): array {
        return $this->d151Exporter->generarD151($empresaId, $anio, $umbralColones, $operacionesEspecificas);
    }

    /**
     * Convierte un reporte D-151 en CSV listo para exportación contable / DGT con
     * neutralización estricta contra inyección de fórmulas Excel/Calc.
     *
     * @param array<string, mixed> $reporteD151
     */
    public function exportarD151Csv(array $reporteD151): string
    {
        return $this->d151Exporter->exportarD151Csv($reporteD151);
    }

    /**
     * Genera el tablero tributario anual consolidado (12 meses D-104 + resumen D-151).
     *
     * @return array<string, mixed>
     */
    public function resumenAnualTributario(int $empresaId, int $anio): array
    {
        return $this->resumenAnualAggregator->resumenAnualTributario($empresaId, $anio);
    }

    /**
     * Neutraliza fórmulas peligrosas (CSV Injection / DDE) prefijando apóstrofe simple.
     */
    public function sanitizeCsvCell(string $value): string
    {
        return $this->converter->sanitizeCsvCell($value);
    }
}
