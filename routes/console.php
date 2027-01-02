<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;
use App\Jobs\CleanCacheJob;
use App\Jobs\DispatchScheduledReportsJob;
use App\Jobs\ExecuteApprovedGdprRequestsJob;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// ============================================================================
// Sprint 8.4 - Scheduled Queue Jobs
// ============================================================================

// Limpiar cache expirado cada hora
Schedule::job(new CleanCacheJob('expired'))
    ->hourly()
    ->name('cache:clean-expired')
    ->withoutOverlapping()
    ->onOneServer();

// Limpiar sesiones antiguas diariamente a las 3 AM
Schedule::job(new CleanCacheJob('sessions'))
    ->dailyAt('03:00')
    ->name('cache:clean-sessions')
    ->withoutOverlapping()
    ->onOneServer();

// Limpiar logs antiguos semanalmente (domingos 2 AM)
Schedule::job(new CleanCacheJob('logs'))
    ->weekly()
    ->sundays()
    ->at('02:00')
    ->name('cache:clean-logs')
    ->withoutOverlapping()
    ->onOneServer();

// Limpieza completa de cache mensual (primer día del mes, 4 AM)
Schedule::job(new CleanCacheJob('all'))
    ->monthlyOn(1, '04:00')
    ->name('cache:clean-all')
    ->withoutOverlapping()
    ->onOneServer();

// ============================================================================
// Sprint 9 - Cache Warming
// ============================================================================

// Precargar catálogos diariamente a las 5 AM (después de limpieza)
Schedule::command('cache:warmup')
    ->dailyAt('05:00')
    ->name('cache:warmup-daily')
    ->withoutOverlapping()
    ->onOneServer()
    ->runInBackground();

// Precargar permisos cada 6 horas
Schedule::command('permission:cache warmup')
    ->everySixHours()
    ->name('permission:warmup')
    ->withoutOverlapping()
    ->onOneServer();

// ============================================================================
// FASE 21 - Reportes Programados
// ============================================================================

// Despachar reportes programados cada hora
Schedule::job(new DispatchScheduledReportsJob())
    ->hourly()
    ->name('reports:dispatch-scheduled')
    ->withoutOverlapping()
    ->onOneServer();

// ============================================================================
// FASE 28 - Limpieza automática de bloqueos temporales de asientos vencidos
// ============================================================================
Schedule::command('transport:release-expired-holds')
    ->everyFiveMinutes()
    ->name('transport:release-expired-holds')
    ->withoutOverlapping()
    ->onOneServer();

// ============================================================================
// FASE 39 - Sincronización diaria de tipo de cambio oficial CR (Hacienda/BCCR)
// ============================================================================
Schedule::command('cr:sync-exchange-rate')
    ->dailyAt('06:15')
    ->timezone('America/Costa_Rica')
    ->name('cr:sync-exchange-rate')
    ->withoutOverlapping()
    ->onOneServer();

// ============================================================================
// FASE 54 - Ejecución diaria de solicitudes GDPR aprobadas con Legal Hold CNPT
// ============================================================================
Schedule::job(new ExecuteApprovedGdprRequestsJob())
    ->dailyAt('03:30')
    ->timezone('America/Costa_Rica')
    ->name('compliance:execute-gdpr-requests')
    ->withoutOverlapping()
    ->onOneServer();

// ============================================================================
// FASE 64.2 - Archivado frío cifrado mensual (sin purgar tablas estatutarias CNPT)
// ============================================================================
Schedule::command('compliance:cold-archive --table=all')
    ->monthlyOn(1, '04:30')
    ->timezone('America/Costa_Rica')
    ->name('compliance:cold-archive-monthly')
    ->withoutOverlapping()
    ->onOneServer();

// ============================================================================
// FASE 67.2 - Replay de comprobantes FE en contingencia y sync semanal CAByS
// ============================================================================
Schedule::command('hacienda:replay-contingency --limit=50')
    ->everyFifteenMinutes()
    ->name('hacienda:replay-contingency')
    ->withoutOverlapping()
    ->onOneServer();

Schedule::command('cr:sync-cabys --limit=100')
    ->weeklyOn(0, '04:00')
    ->timezone('America/Costa_Rica')
    ->name('cr:sync-cabys-weekly')
    ->withoutOverlapping()
    ->onOneServer();

// ============================================================================
// FASE 68 - Purga de llaves Idempotency-Key expiradas y relay de Outbox Transaccional
// ============================================================================
Schedule::command('idempotency:prune')
    ->dailyAt('02:30')
    ->timezone('America/Costa_Rica')
    ->name('idempotency:prune-daily')
    ->withoutOverlapping()
    ->onOneServer();

Schedule::command('outbox:relay --limit=100')
    ->everyMinute()
    ->name('outbox:relay-every-minute')
    ->withoutOverlapping()
    ->onOneServer();

// ============================================================================
// FASE 70.2 - Verificación diaria de cadena criptográfica CNPT en audit_logs
// ============================================================================
Schedule::command('audit:verify-integrity')
    ->dailyAt('02:45')
    ->timezone('America/Costa_Rica')
    ->name('audit:verify-integrity-daily')
    ->withoutOverlapping()
    ->onOneServer();

// ============================================================================
// FASE 71.3 - Detección nocturna de anomalías financieras IA con alertas
// ============================================================================
Schedule::command('ai:detect-anomalies --days=7')
    ->dailyAt('02:00')
    ->timezone('America/Costa_Rica')
    ->name('ai:detect-anomalies-nightly')
    ->withoutOverlapping()
    ->onOneServer();
