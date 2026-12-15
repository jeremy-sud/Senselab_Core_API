<?php

declare(strict_types=1);

namespace App\Services\Payroll;

use App\Exceptions\BusinessException;
use App\Models\NominaEmpleado;
use App\Models\PlanillaCcss;

/**
 * Exportador oficial de archivo plano compatible con SICERE (CCSS Costa Rica)
 * para reporte mensual de planillas (FASE 56 — DOM-12 / FASE 26.1).
 *
 * Estructura generada (delimitada por pipe `|`, UTF-8 sin BOM, CRLF):
 * - Línea H (Encabezado patronal): H|CEDULA_PATRONO|PERIODO_YYYYMM|TOTAL_TRABAJADORES|MASA_SALARIAL|CUOTA_OBRERA|CUOTA_PATRONAL|TOTAL_A_PAGAR
 * - Líneas D (Detalle trabajador): D|TIPO_DOC|NUM_DOC|NOMBRE_COMPLETO|DIAS_LABORADOS|SALARIO_REPORTADO|CUOTA_OBRERA|IMPUESTO_RENTA|SALARIO_NETO
 * - Línea T (Control/Totales):     T|REGISTROS_DETALLE|MASA_SALARIAL|CUOTA_OBRERA|CUOTA_PATRONAL|TOTAL_A_PAGAR
 */
class SicereExportService
{
    /**
     * Genera el contenido plano SICERE + metadatos verificables para una `PlanillaCcss`.
     *
     * @return array{
     *     filename: string,
     *     periodo: string,
     *     total_trabajadores: int,
     *     masa_salarial: string,
     *     total_cuota_obrera: string,
     *     total_cuota_patronal: string,
     *     total_a_pagar: string,
     *     sha256: string,
     *     content: string
     * }
     */
    public function generarArchivoPlano(PlanillaCcss $planilla): array
    {
        $planilla->loadMissing(['empresa', 'periodoNomina']);

        if ($planilla->periodo_nomina_id === null) {
            throw new BusinessException('La planilla CCSS no está vinculada a un período de nómina para exportar a SICERE.');
        }

        $nominas = NominaEmpleado::withoutGlobalScopes()
            ->with('empleado')
            ->where('empresa_id', (int) $planilla->empresa_id)
            ->where('periodo_nomina_id', (int) $planilla->periodo_nomina_id)
            ->where('eliminado', false)
            ->orderBy('id')
            ->get();

        $cedulaPatrono = preg_replace(
            '/\D+/',
            '',
            (string) ($planilla->empresa?->getAttribute('num_identificacion_dgt') ?? '0000000000')
        ) ?: '0000000000';

        $periodoCompacto = preg_replace('/\D+/', '', (string) $planilla->periodo) ?: now()->format('Ym');
        if (strlen($periodoCompacto) > 6) {
            $periodoCompacto = substr($periodoCompacto, 0, 6);
        }

        $masaSalarial = '0.00';
        $totalObrera = '0.00';
        $detailLines = [];

        foreach ($nominas as $nomina) {
            $empleado = $nomina->empleado;
            $tipoDoc = $this->mapTipoDocumentoSicere((string) ($empleado?->getAttribute('tipo_documento') ?? '01'));
            $numDoc = preg_replace('/[^0-9A-Za-z]/', '', (string) ($empleado?->getAttribute('numero_documento') ?? '')) ?: '000000000';
            $nombre = $this->sanitizeField((string) ($empleado?->getAttribute('nombre_completo') ?? 'EMPLEADO'));

            /** @var numeric-string $devengado */
            $devengado = bcadd((string) ($nomina->total_devengado ?? '0.00'), '0', 2);
            /** @var numeric-string $obrera */
            $obrera = bcadd((string) ($nomina->deducciones_ccss ?? '0.00'), '0', 2);
            /** @var numeric-string $renta */
            $renta = bcadd((string) ($nomina->deducciones_impuesto_renta ?? '0.00'), '0', 2);
            /** @var numeric-string $neto */
            $neto = bcadd((string) ($nomina->salario_neto ?? '0.00'), '0', 2);

            $masaSalarial = bcadd($masaSalarial, $devengado, 2);
            $totalObrera = bcadd($totalObrera, $obrera, 2);

            $diasLaborados = 30;
            $periodo = $planilla->periodoNomina;
            if ($periodo instanceof \App\Models\PeriodoNomina) {
                $duracion = $periodo->duracionDias();
                if (is_int($duracion) && $duracion > 0) {
                    $diasLaborados = min(30, $duracion);
                }
            }

            $detailLines[] = implode('|', [
                'D',
                $tipoDoc,
                $numDoc,
                $nombre,
                (string) $diasLaborados,
                $devengado,
                $obrera,
                $renta,
                $neto,
            ]);
        }

        if ($detailLines === []) {
            /** @var numeric-string $fallbackSalarios */
            $fallbackSalarios = bcadd((string) ($planilla->total_salarios ?? '0.00'), '0', 2);
            /** @var numeric-string $fallbackObrera */
            $fallbackObrera = bcadd((string) ($planilla->total_cuota_obrera ?? '0.00'), '0', 2);
            $masaSalarial = $fallbackSalarios;
            $totalObrera = $fallbackObrera;
        }

        /** @var numeric-string $totalPatronal */
        $totalPatronal = bcadd((string) ($planilla->total_cuota_patronal ?? '0.00'), '0', 2);
        $totalAPagar = bcadd($totalObrera, $totalPatronal, 2);
        $totalTrabajadores = $detailLines !== [] ? count($detailLines) : (int) ($planilla->total_empleados ?? 0);

        $headerLine = implode('|', [
            'H',
            $cedulaPatrono,
            $periodoCompacto,
            (string) $totalTrabajadores,
            $masaSalarial,
            $totalObrera,
            $totalPatronal,
            $totalAPagar,
        ]);

        $trailerLine = implode('|', [
            'T',
            (string) count($detailLines),
            $masaSalarial,
            $totalObrera,
            $totalPatronal,
            $totalAPagar,
        ]);

        $lines = array_merge([$headerLine], $detailLines, [$trailerLine]);
        $content = implode("\r\n", $lines) . "\r\n";

        return [
            'filename' => sprintf('SICERE_%s_%s.txt', $cedulaPatrono, $periodoCompacto),
            'periodo' => $periodoCompacto,
            'total_trabajadores' => $totalTrabajadores,
            'masa_salarial' => $masaSalarial,
            'total_cuota_obrera' => $totalObrera,
            'total_cuota_patronal' => $totalPatronal,
            'total_a_pagar' => $totalAPagar,
            'sha256' => hash('sha256', $content),
            'content' => $content,
        ];
    }

    private function mapTipoDocumentoSicere(string $tipo): string
    {
        $normalized = strtolower(trim($tipo));

        return match (true) {
            str_contains($normalized, 'dimex'), $normalized === '03' => '03',
            str_contains($normalized, 'pasaporte'), str_contains($normalized, 'extranj'), $normalized === '04' => '04',
            str_contains($normalized, 'jurid'), $normalized === '02' => '02',
            default => '01', // Cédula de identidad física CR
        };
    }

    private function sanitizeField(string $value): string
    {
        $clean = str_replace(['|', "\r", "\n"], [' ', ' ', ' '], trim($value));

        return mb_strtoupper($clean);
    }
}
