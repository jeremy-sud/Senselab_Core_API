<?php

declare(strict_types=1);

namespace App\Listeners\Octane;

use App\Models\Empresa;
use App\Services\AI\AnomalyDetectionService;
use App\Services\AI\ChatbotService;
use App\Services\AI\CreditScoringService;
use App\Services\EncryptionService;
use App\Services\Observability\OpenTelemetryTracerService;
use App\Services\SentryService;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Support\Facades\Context;
use Illuminate\Support\Facades\Log;
use Spatie\Multitenancy\Actions\ForgetCurrentTenantAction;

/**
 * Limpieza obligatoria de estado por solicitud/tarea para Laravel Octane + FrankenPHP (FASE 57 — PERF-01).
 *
 * Previene los vectores de fuga de estado cross-tenant en workers persistentes:
 * 1. Contexto Spatie Multitenancy (`currentTenant` + `Empresa::forgetCurrent()`).
 * 2. Contexto compartido de logs (`Log::flushSharedContext()` + `Context::flush()`).
 * 3. Scope global de Sentry (`SentryService::resetRequestScope()`).
 * 4. Instancias de servicios IA con estado mutable (`AnomalyDetectionService`, `ChatbotService`).
 */
class ResetSenselabRequestState
{
    public function handle(object $event): void
    {
        $containers = [];

        if (property_exists($event, 'sandbox') && $event->sandbox instanceof Application) {
            $containers[] = $event->sandbox;
        }

        if (property_exists($event, 'app') && $event->app instanceof Application) {
            $containers[] = $event->app;
        }

        $tenantKey = (string) config('multitenancy.current_tenant_container_key', 'currentTenant');

        // 1. Limpiar inquilino actual vía acción configurada de Spatie + modelo Empresa
        try {
            if (Empresa::checkCurrent()) {
                $forgetActionClass = config('multitenancy.actions.forget_current_tenant_action', ForgetCurrentTenantAction::class);
                if (is_string($forgetActionClass) && class_exists($forgetActionClass)) {
                    $action = app($forgetActionClass);
                    if (is_object($action) && method_exists($action, 'execute')) {
                        $action->execute(Empresa::current());
                    }
                }
            }
        } catch (\Throwable) {
            // Defensa en profundidad: continuar con limpieza directa del contenedor aunque el action falle
        }

        try {
            Empresa::forgetCurrent();
        } catch (\Throwable) {
            // Ignorar si no existe tenant activo
        }

        foreach ($containers as $container) {
            if ($container->bound($tenantKey)) {
                $container->forgetInstance($tenantKey);
                if ($container instanceof \ArrayAccess) {
                    unset($container[$tenantKey]);
                }
            }

            foreach ([AnomalyDetectionService::class, ChatbotService::class, CreditScoringService::class] as $statefulService) {
                if ($container->bound($statefulService)) {
                    $container->forgetInstance($statefulService);
                }
            }
        }

        // 2. Limpiar contexto compartido de logs, Context de Laravel 12 y caché de Encrypter
        Log::flushSharedContext();
        Context::flush();
        EncryptionService::resetEncrypter();

        // 3. Limpiar scope global de Sentry (user, contexts, tags, breadcrumbs)
        SentryService::resetRequestScope();

        // 4. Limpiar scopes/spans activos de OpenTelemetry (FASE 64.1 — FrankenPHP/Octane safe)
        if (app()->bound(OpenTelemetryTracerService::class)) {
            app(OpenTelemetryTracerService::class)->resetRequestScope();
        }
    }
}
