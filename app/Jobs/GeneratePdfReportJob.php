<?php

declare(strict_types=1);

namespace App\Jobs;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Barryvdh\DomPDF\Facade\Pdf;
use App\Models\Venta;
use App\Models\Empresa;
use Spatie\Multitenancy\Jobs\NotTenantAware;

/**
 * Job para generar reportes PDF de forma asíncrona (FASE 51 — NotTenantAware + aislamiento UUID).
 */
class GeneratePdfReportJob implements ShouldQueue, NotTenantAware
{
    use Queueable;

    public int $tries = 3;
    public int $maxExceptions = 2;
    public int $timeout = 300; // 5 minutos
    /** @var array<int, int> */
    public array $backoff = [60, 120, 300]; // Retry delays

    /**
     * Create a new job instance.
     */
    /**
     * @param array<string, mixed> $filters
     */
    public function __construct(
        public string $reportType,
        public int $empresaId,
        public array $filters = [],
        public ?int $userId = null
    ) {
        $this->onQueue('reports');
    }

    /**
     * Execute the job.
     */
    public function handle(): void
    {
        $empresa = Empresa::findOrFail($this->empresaId);
        $empresa->makeCurrent();

        try {
            Log::info('GeneratePdfReportJob: Iniciando generación', [
                'report_type' => $this->reportType,
                'empresa_id' => $this->empresaId,
                'filters' => $this->filters,
                'user_id' => $this->userId,
            ]);

            $relativePath = $this->generateFilename();
            $diskName = (string) config('filesystems.exports_disk', 'private');

            // Generar PDF según tipo de reporte
            $pdf = match ($this->reportType) {
                'ventas' => $this->generateVentasReport($empresa),
                'inventario' => $this->generateInventarioReport($empresa),
                'cuentas_cobrar' => $this->generateCuentasCobrarReport($empresa),
                'nomina' => $this->generateNominaReport($empresa),
                default => throw new \InvalidArgumentException("Tipo de reporte no soportado: {$this->reportType}")
            };

            // Guardar PDF en disco compartido aislado por empresa + UUID
            Storage::disk($diskName)->put($relativePath, $pdf->output());

            Log::info('GeneratePdfReportJob: PDF generado exitosamente', [
                'path' => $relativePath,
                'disk' => $diskName,
                'size' => Storage::disk($diskName)->size($relativePath),
            ]);

            if ($this->userId) {
                $user = \App\Models\Usuario::withoutGlobalScopes()
                    ->where('empresa_id', $this->empresaId)
                    ->find($this->userId);
                if ($user && $user->email) {
                    $basename = basename($relativePath);
                    dispatch(new SendEmailJob(
                        to: $user->email,
                        subject: "Reporte de {$this->reportType} generado",
                        view: 'emails.reports.ready',
                        data: [
                            'user_name' => $user->nombre,
                            'report_type' => $this->reportType,
                            'filename' => $basename,
                            'download_url' => url("/api/reports/download/{$basename}")
                        ]
                    ));
                }
            }
        } catch (\Throwable $e) {
            Log::error('GeneratePdfReportJob: Error generando PDF', [
                'empresa_id' => $this->empresaId,
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);
            throw $e;
        } finally {
            Empresa::forgetCurrent();
        }
    }

    protected function generateFilename(): string
    {
        $timestamp = now()->format('Y-m-d_His');
        $uuid = Str::uuid()->toString();

        return "exports/empresa_{$this->empresaId}/reporte_{$this->reportType}_{$timestamp}_{$uuid}.pdf";
    }

    /**
     * @return \Barryvdh\DomPDF\PDF
     */
    protected function generateVentasReport(Empresa $empresa)
    {
        $ventas = Venta::where('empresa_id', $empresa->id)
            ->where('eliminado', false)
            ->whereBetween('fecha_venta', [
                $this->filters['fecha_inicio'] ?? now()->subMonth(),
                $this->filters['fecha_fin'] ?? now()
            ])
            ->with(['cliente', 'detalles.producto'])
            ->orderByDesc('fecha_venta')
            ->limit(5000)
            ->get();

        return Pdf::loadView('reports.ventas', [
            'empresa' => $empresa,
            'ventas' => $ventas,
            'filters' => $this->filters,
        ]);
    }

    /**
     * @return \Barryvdh\DomPDF\PDF
     */
    protected function generateInventarioReport(Empresa $empresa)
    {
        $productos = \App\Models\Producto::where('empresa_id', $empresa->id)
            ->when(isset($this->filters['categoria_id']), function ($query) {
                $query->where('categoria_id', $this->filters['categoria_id']);
            })
            ->with(['categoria', 'unidadMedida'])
            ->get();

        return Pdf::loadView('reports.inventario', [
            'empresa' => $empresa,
            'productos' => $productos,
            'filters' => $this->filters,
        ]);
    }

    /**
     * @return \Barryvdh\DomPDF\PDF
     */
    protected function generateCuentasCobrarReport(Empresa $empresa)
    {
        $cuentas = \App\Models\CuentaPorCobrar::where('empresa_id', $empresa->id)
            ->when(isset($this->filters['estado']), function ($query) {
                $query->where('estado', $this->filters['estado']);
            })
            ->with(['cliente', 'venta'])
            ->get();

        return Pdf::loadView('reports.cuentas_cobrar', [
            'empresa' => $empresa,
            'cuentas' => $cuentas,
            'filters' => $this->filters,
        ]);
    }

    /**
     * @return \Barryvdh\DomPDF\PDF
     */
    protected function generateNominaReport(Empresa $empresa)
    {
        $periodos = \App\Models\PeriodoNomina::where('empresa_id', $empresa->id)
            ->when(isset($this->filters['fecha_inicio']), function ($query) {
                $query->where('fecha_inicio', '>=', $this->filters['fecha_inicio']);
            })
            ->when(isset($this->filters['fecha_fin']), function ($query) {
                $query->where('fecha_fin', '<=', $this->filters['fecha_fin']);
            })
            ->with(['pagos.empleado'])
            ->get();

        return Pdf::loadView('reports.nomina', [
            'empresa' => $empresa,
            'periodos' => $periodos,
            'filters' => $this->filters,
        ]);
    }

    /**
     * Handle a job failure.
     */
    public function failed(\Throwable $exception): void
    {
        Log::error('GeneratePdfReportJob: Job failed permanently', [
            'report_type' => $this->reportType,
            'empresa_id' => $this->empresaId,
            'error' => $exception->getMessage(),
        ]);

        if ($this->userId) {
            $user = \App\Models\Usuario::withoutGlobalScopes()
                ->where('empresa_id', $this->empresaId)
                ->find($this->userId);
            if ($user && $user->email) {
                dispatch(new SendEmailJob(
                    to: $user->email,
                    subject: "Error generando reporte de {$this->reportType}",
                    view: 'emails.reports.failed',
                    data: [
                        'user_name' => $user->nombre,
                        'report_type' => $this->reportType,
                        'error_message' => 'Ocurrió un error al generar el reporte. Por favor, intente nuevamente más tarde.'
                    ]
                ));
            }
        }
    }
}
