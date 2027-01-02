<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\Empresa;
use App\Models\Notificacion;
use App\Models\Usuario;
use App\Services\AI\AnomalyDetectionService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Comando CLI `ai:detect-anomalies` (FASE 71.3 — Detección Nocturna de Anomalías).
 *
 * Ejecuta el análisis estadístico de anomalías financieras (ventas, descuentos,
 * caja chica, horarios inusuales y patrones sospechosos) para cada empresa activa
 * con consentimiento IA y despacha alertas `Notificacion` a sus administradores.
 */
class DetectNightlyAnomaliesCommand extends Command
{
    /**
     * @var string
     */
    protected $signature = 'ai:detect-anomalies
        {--empresa= : Ejecutar únicamente para una empresa_id específica}
        {--days=7 : Ventana de días a analizar (por defecto 7)}';

    /**
     * @var string
     */
    protected $description = 'Ejecuta la detección nocturna de anomalías financieras y alerta a los administradores de cada tenant';

    public function handle(AnomalyDetectionService $anomalyService): int
    {
        $empresaOpt = $this->option('empresa');
        $empresaFilter = is_numeric($empresaOpt) ? (int) $empresaOpt : null;
        $days = max(1, min(90, (int) $this->option('days')));

        $query = Empresa::withoutGlobalScopes()
            ->where('activo', true)
            ->where('ai_data_processing_consent', true);

        if ($empresaFilter !== null) {
            $query->whereKey($empresaFilter);
        }

        $empresas = $query->get(['id', 'nombre']);
        $totalAnomalies = 0;
        $alertsSent = 0;

        foreach ($empresas as $empresa) {
            try {
                $analysis = $anomalyService->setEmpresa((int) $empresa->id)->runFullAnalysis($days);
                $anomalyService->resetEmpresa();

                $count = (int) ($analysis['resumen']['total_anomalias'] ?? 0);
                $critical = (int) ($analysis['resumen']['criticas'] ?? 0);
                $totalAnomalies += $count;

                if ($count > 0) {
                    $alertsSent += $this->notifyTenantAdmins((int) $empresa->id, $count, $critical, $days, $analysis['resumen'] ?? []);
                }
            } catch (Throwable $e) {
                $anomalyService->resetEmpresa();
                Log::error('Error ejecutando ai:detect-anomalies para empresa', [
                    'empresa_id' => $empresa->id,
                    'error' => $e->getMessage(),
                ]);
            }
        }

        $this->info(sprintf(
            'Detección nocturna completada: %d empresa(s) analizadas, %d anomalía(s) detectadas, %d alerta(s) generadas.',
            $empresas->count(),
            $totalAnomalies,
            $alertsSent
        ));

        return self::SUCCESS;
    }

    /**
     * @param  array<string, mixed>  $resumen
     */
    private function notifyTenantAdmins(int $empresaId, int $total, int $critical, int $days, array $resumen): int
    {
        $admins = Usuario::withoutGlobalScopes()
            ->where('empresa_id', $empresaId)
            ->where('activo', true)
            ->where('eliminado', false)
            ->where(static function ($q): void {
                $q->whereHas('roles', static function ($rq): void {
                    $rq->whereIn('nombre', ['Super Administrador', 'Administrador', 'Admin', 'super_admin', 'admin']);
                })->orWhereHas('roles.permisos', static function ($pq): void {
                    $pq->whereIn('slug', ['ver-ia', 'ver-auditoria', 'ver-audit-logs']);
                });
            })
            ->get(['id']);

        $sent = 0;
        $priority = $critical > 0 ? Notificacion::PRIORIDAD_URGENTE : Notificacion::PRIORIDAD_ALTA;
        $titulo = $critical > 0
            ? "Alerta Crítica IA: {$critical} anomalía(s) críticas detectadas ({$total} totales)"
            : "Auditoría Nocturna IA: {$total} anomalía(s) financieras detectadas";

        $mensaje = sprintf(
            'El análisis nocturno de los últimos %d día(s) detectó %d anomalía(s) (%d críticas). Revise el panel de auditoría IA.',
            $days,
            $total,
            $critical
        );

        foreach ($admins as $admin) {
            $notificacion = new Notificacion();
            $notificacion->fill([
                'usuario_id' => (int) $admin->id,
                'tipo' => $critical > 0 ? Notificacion::TIPO_ERROR : Notificacion::TIPO_WARNING,
                'titulo' => $titulo,
                'mensaje' => $mensaje,
                'datos' => [
                    'source' => 'ai_nightly_anomalies',
                    'days' => $days,
                    'total_anomalias' => $total,
                    'criticas' => $critical,
                    'por_categoria' => $resumen['por_categoria'] ?? [],
                ],
                'leida' => false,
                'url' => '/ai/anomalies',
                'prioridad' => $priority,
            ]);
            $notificacion->setAttribute('empresa_id', $empresaId);
            $notificacion->save();
            $sent++;
        }

        return $sent;
    }
}
