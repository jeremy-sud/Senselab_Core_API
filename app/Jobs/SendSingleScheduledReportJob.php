<?php

declare(strict_types=1);

namespace App\Jobs;

use App\DTOs\API\ReportFilterDTO;
use App\Mail\ReporteProgramadoMail;
use App\Models\Empresa;
use App\Models\ReporteProgramado;
use App\Services\ReportExportService;
use App\Services\ReportingService;
use Carbon\Carbon;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Spatie\Multitenancy\Jobs\NotTenantAware;

/**
 * Job dedicado para generar y enviar un único reporte programado (FASE 51 — fan-out).
 *
 * Aísla fallos por reporte/tenant, vincula explícitamente el tenant en try/finally
 * y almacena exportaciones temporales con aislamiento por empresa_id + UUID.
 */
class SendSingleScheduledReportJob implements ShouldQueue, NotTenantAware
{
    use Queueable;

    public int $tries = 3;

    public int $maxExceptions = 2;

    public int $timeout = 300;

    /** @var array<int, int> */
    public array $backoff = [60, 120, 300];

    public function __construct(
        public readonly int $reporteId,
        public readonly int $empresaId,
    ) {
        $this->onQueue('reports');
    }

    public function handle(ReportingService $reportingService, ReportExportService $exportService): void
    {
        $empresa = Empresa::find($this->empresaId);
        if (! $empresa) {
            Log::warning('SendSingleScheduledReportJob: Empresa no encontrada', [
                'reporte_id' => $this->reporteId,
                'empresa_id' => $this->empresaId,
            ]);

            return;
        }

        $empresa->makeCurrent();
        $relativePath = null;
        $diskName = $exportService->resolveDisk();

        try {
            /** @var ReporteProgramado|null $reporte */
            $reporte = ReporteProgramado::withoutGlobalScopes()
                ->where('id', $this->reporteId)
                ->where('empresa_id', $this->empresaId)
                ->where('activo', true)
                ->where('eliminado', false)
                ->first();

            if (! $reporte) {
                Log::info('SendSingleScheduledReportJob: Reporte inactivo o eliminado', [
                    'reporte_id' => $this->reporteId,
                    'empresa_id' => $this->empresaId,
                ]);

                return;
            }

            /** @var array<string, mixed> $filtrosConfig */
            $filtrosConfig = $reporte->filtros ?? [];

            $filtro = new ReportFilterDTO(
                empresaId: $this->empresaId,
                tipoReporte: (string) $reporte->tipo_reporte,
                fechaInicio: (string) ($filtrosConfig['fecha_inicio'] ?? now()->startOfMonth()->toDateString()),
                fechaFin: (string) ($filtrosConfig['fecha_fin'] ?? now()->toDateString()),
                sucursalId: isset($filtrosConfig['sucursal_id']) ? (int) $filtrosConfig['sucursal_id'] : null,
                moneda: (string) ($filtrosConfig['moneda'] ?? 'CRC'),
                formato: (string) $reporte->formato,
            );

            $data = $reportingService->generar($filtro);
            $relativePath = $exportService->exportar($data, $filtro->tipoReporte, $filtro->formato, $this->empresaId);
            $filePath = $exportService->fullPath($relativePath);
            $downloadName = basename($relativePath);

            /** @var array<int, string> $destinatarios */
            $destinatarios = is_array($reporte->destinatarios) ? $reporte->destinatarios : [];

            foreach ($destinatarios as $email) {
                if (! is_string($email) || trim($email) === '') {
                    continue;
                }

                Mail::to($email)->send(new ReporteProgramadoMail(
                    nombreReporte: (string) $reporte->nombre,
                    tipoReporte: (string) $reporte->tipo_reporte,
                    filePath: $filePath,
                    fileName: $downloadName,
                ));
            }

            $reporte->update([
                'ultima_ejecucion' => now(),
                'proxima_ejecucion' => $this->calcularProximaEjecucion($reporte),
            ]);

            Log::info('SendSingleScheduledReportJob: Reporte enviado exitosamente', [
                'reporte_id' => $reporte->id,
                'empresa_id' => $this->empresaId,
                'destinatarios' => count($destinatarios),
            ]);
        } finally {
            if ($relativePath !== null) {
                Storage::disk($diskName)->delete($relativePath);
            }

            Empresa::forgetCurrent();
        }
    }

    private function calcularProximaEjecucion(ReporteProgramado $reporte): Carbon
    {
        $hora = $reporte->hora_envio ?? '07:00';

        return match ($reporte->frecuencia) {
            'diario' => now()->addDay()->setTimeFromTimeString($hora),
            'semanal' => now()->addWeek()->setTimeFromTimeString($hora),
            'mensual' => now()->addMonth()->setTimeFromTimeString($hora),
            default => now()->addDay()->setTimeFromTimeString($hora),
        };
    }

    public function failed(\Throwable $exception): void
    {
        Log::error('SendSingleScheduledReportJob: Job falló permanentemente', [
            'reporte_id' => $this->reporteId,
            'empresa_id' => $this->empresaId,
            'error' => $exception->getMessage(),
        ]);
    }
}
