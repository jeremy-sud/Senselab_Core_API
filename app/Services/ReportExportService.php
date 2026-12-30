<?php

declare(strict_types=1);

namespace App\Services;

use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Csv;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Servicio de exportación de reportes financieros (PDF/Excel/CSV).
 *
 * Endurecido en FASE 51 (PERF-10):
 * - Nombres únicos aislados por tenant + UUID (`exports/empresa_{id}/reporte_{tipo}_{ts}_{uuid}.{ext}`).
 * - Escritura en disco compartido configurable (`config('filesystems.exports_disk', 'private')`),
 *   100% compatible con discos locales privados y S3/MinIO mediante buffers en memoria.
 */
class ReportExportService
{
    public function resolveDisk(): string
    {
        return (string) config('filesystems.exports_disk', 'private');
    }

    public function fullPath(string $relativePath): string
    {
        return Storage::disk($this->resolveDisk())->path($relativePath);
    }

    /**
     * Construye una descarga streamed compatible tanto con disco `private` local como con `s3`/MinIO (FASE 66.2).
     */
    public function downloadResponse(string $relativePath): StreamedResponse
    {
        $disk = Storage::disk($this->resolveDisk());
        $filename = basename($relativePath);

        return $disk->download($relativePath, $filename);
    }

    /**
     * Neutraliza fórmulas peligrosas (CSV Injection / DDE) en celdas de exportación.
     */
    public function sanitizeSpreadsheetCell(string $value): string
    {
        if ($value === '') {
            return '';
        }

        return in_array($value[0], ['=', '+', '-', '@', "\t", "\r"], true)
            ? "'" . $value
            : $value;
    }

    /**
     * Exporta datos de reporte a PDF.
     *
     * @param array<string, mixed> $data
     */
    public function exportarPdf(array $data, string $tipoReporte, ?int $empresaId = null): string
    {
        $viewName = "reports.{$tipoReporte}";
        $relativePath = $this->generateFilename($tipoReporte, 'pdf', $empresaId);

        $pdf = Pdf::loadView($viewName, ['data' => $data, 'tipo' => $tipoReporte]);
        Storage::disk($this->resolveDisk())->put($relativePath, $pdf->output());

        return $relativePath;
    }

    /**
     * Exporta datos de reporte a Excel.
     *
     * @param array<string, mixed> $data
     */
    public function exportarExcel(array $data, string $tipoReporte, ?int $empresaId = null): string
    {
        $relativePath = $this->generateFilename($tipoReporte, 'xlsx', $empresaId);
        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle(str_replace('_', ' ', ucfirst($tipoReporte)));

        $row = 1;
        $row = $this->writeHeader($sheet, $data, $row);
        $this->writeData($sheet, $data, $row);

        $writer = new Xlsx($spreadsheet);
        $this->writeSpreadsheetToDisk($writer, $relativePath);

        return $relativePath;
    }

    /**
     * Exporta datos de reporte a CSV.
     *
     * @param array<string, mixed> $data
     */
    public function exportarCsv(array $data, string $tipoReporte, ?int $empresaId = null): string
    {
        $relativePath = $this->generateFilename($tipoReporte, 'csv', $empresaId);
        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();

        $row = 1;
        $row = $this->writeHeader($sheet, $data, $row);
        $this->writeData($sheet, $data, $row);

        $writer = new Csv($spreadsheet);
        $writer->setDelimiter(',');
        $writer->setEnclosure('"');
        $this->writeSpreadsheetToDisk($writer, $relativePath);

        return $relativePath;
    }

    /**
     * Exporta en el formato solicitado.
     *
     * @param array<string, mixed> $data
     */
    public function exportar(array $data, string $tipoReporte, string $formato, ?int $empresaId = null): string
    {
        return match ($formato) {
            'pdf' => $this->exportarPdf($data, $tipoReporte, $empresaId),
            'excel' => $this->exportarExcel($data, $tipoReporte, $empresaId),
            'csv' => $this->exportarCsv($data, $tipoReporte, $empresaId),
            default => throw new \InvalidArgumentException("Formato no soportado: {$formato}"),
        };
    }

    private function writeSpreadsheetToDisk(Xlsx|Csv $writer, string $relativePath): void
    {
        $tmpFile = tempnam(sys_get_temp_dir(), 'senselab_export_');
        if ($tmpFile === false) {
            throw new \RuntimeException('No se pudo crear archivo temporal para exportación.');
        }

        try {
            $writer->save($tmpFile);
            $contents = file_get_contents($tmpFile);
            if ($contents === false) {
                throw new \RuntimeException('No se pudo leer archivo temporal de exportación.');
            }

            Storage::disk($this->resolveDisk())->put($relativePath, $contents);
        } finally {
            @unlink($tmpFile);
        }
    }

    private function generateFilename(string $tipo, string $extension, ?int $empresaId = null): string
    {
        $tenantId = $this->resolveTenantId($empresaId);
        $safeTipo = preg_replace('/[^a-zA-Z0-9_-]/', '_', $tipo) ?: 'reporte';
        $timestamp = now()->format('Y-m-d_His');
        $uuid = Str::uuid()->toString();

        return "exports/empresa_{$tenantId}/reporte_{$safeTipo}_{$timestamp}_{$uuid}.{$extension}";
    }

    private function resolveTenantId(?int $empresaId): int
    {
        if ($empresaId !== null && $empresaId > 0) {
            return $empresaId;
        }

        $user = auth('sanctum')->user() ?? auth()->user();
        if ($user instanceof \App\Models\Usuario) {
            $userEmpresaId = $user->getAttribute('empresa_id');
            if (is_numeric($userEmpresaId) && (int) $userEmpresaId > 0) {
                return (int) $userEmpresaId;
            }
        }

        $containerKey = (string) config('multitenancy.current_tenant_container_key', 'currentTenant');
        if (app()->bound($containerKey)) {
            $tenant = app($containerKey);
            if ($tenant instanceof \Illuminate\Database\Eloquent\Model && is_numeric($tenant->getKey())) {
                return (int) $tenant->getKey();
            }
        }

        return 0;
    }

    /**
     * @param \PhpOffice\PhpSpreadsheet\Worksheet\Worksheet $sheet
     * @param array<string, mixed> $data
     */
    private function writeHeader($sheet, array $data, int $row): int
    {
        $tipo = $data['tipo_reporte'] ?? 'Reporte';
        $sheet->setCellValue("A{$row}", 'Reporte: ' . str_replace('_', ' ', ucfirst($tipo)));
        $row++;

        if (isset($data['periodo'])) {
            /** @var array{inicio: string, fin: string} $periodo */
            $periodo = $data['periodo'];
            $sheet->setCellValue("A{$row}", 'Período: ' . $periodo['inicio'] . ' al ' . $periodo['fin']);
            $row++;
        }

        if (isset($data['fecha_corte'])) {
            $sheet->setCellValue("A{$row}", 'Fecha de corte: ' . $data['fecha_corte']);
            $row++;
        }

        if (isset($data['moneda'])) {
            $sheet->setCellValue("A{$row}", 'Moneda: ' . $data['moneda']);
            $row++;
        }

        $row++; // blank line
        return $row;
    }

    /**
     * @param \PhpOffice\PhpSpreadsheet\Worksheet\Worksheet $sheet
     * @param array<string, mixed> $data
     */
    private function writeData($sheet, array $data, int $row): void
    {
        // Write sections dynamically
        $sections = ['ingresos', 'costos_venta', 'gastos_operativos', 'activos', 'pasivos', 'capital', 'actividades_operativas'];

        foreach ($sections as $section) {
            if (!isset($data[$section])) {
                continue;
            }

            $sheet->setCellValue("A{$row}", strtoupper(str_replace('_', ' ', $section)));
            $row++;

            $sectionData = $data[$section];

            if (is_array($sectionData) && !empty($sectionData)) {
                // Check if it's a list of accounts or key-value pairs
                $first = reset($sectionData);
                if (is_array($first) && isset($first['codigo'])) {
                    // Account list
                    $sheet->setCellValue("A{$row}", 'Código');
                    $sheet->setCellValue("B{$row}", 'Cuenta');
                    $sheet->setCellValue("C{$row}", 'Monto');
                    $row++;
                    foreach ($sectionData as $item) {
                        /** @var array{codigo: string, nombre: string, monto?: string, saldo?: string} $item */
                        $sheet->setCellValue("A{$row}", $this->sanitizeSpreadsheetCell((string) $item['codigo']));
                        $sheet->setCellValue("B{$row}", $this->sanitizeSpreadsheetCell((string) $item['nombre']));
                        $sheet->setCellValue("C{$row}", $item['monto'] ?? $item['saldo'] ?? '0.00');
                        $row++;
                    }
                } else {
                    // Key-value pairs
                    foreach ($sectionData as $key => $value) {
                        $sheet->setCellValue("A{$row}", $this->sanitizeSpreadsheetCell(str_replace('_', ' ', ucfirst((string) $key))));
                        $sheet->setCellValue("B{$row}", (string) $value);
                        $row++;
                    }
                }
            }

            $row++; // blank line between sections
        }

        // Write totals
        if (isset($data['totales'])) {
            $sheet->setCellValue("A{$row}", 'TOTALES');
            $row++;
            /** @var array<string, string> $totales */
            $totales = $data['totales'];
            foreach ($totales as $key => $value) {
                $sheet->setCellValue("A{$row}", str_replace('_', ' ', ucfirst($key)));
                $sheet->setCellValue("B{$row}", $value);
                $row++;
            }
        }
    }
}
