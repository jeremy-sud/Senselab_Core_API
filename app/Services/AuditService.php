<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\AuditLog;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;

/**
 * Servicio de Auditoría Completa
 *
 * Proporciona métodos estáticos para grabar eventos de auditoría.
 * Integración automática con modelos Eloquent mediante listeners.
 *
 * @package App\Services
 */
class AuditService
{
    /**
     * Registrar un evento de auditoría
     *
     * @param string $event Tipo de evento (created, updated, deleted, etc.)
     * @param Model $model Modelo afectado
     * @param array<string, mixed>|null $oldValues Valores anteriores (para updated/deleted)
     * @param array<string, mixed>|null $newValues Valores nuevos (para created/updated)
     * @return \App\Models\AuditLog
     */
    public static function record(
        string $event,
        Model $model,
        ?array $oldValues = null,
        ?array $newValues = null
    ): AuditLog {
        if (! config('audit.enabled')) {
            return new AuditLog();
        }

        // Verificar si este modelo debe auditarse
        if (! static::shouldAudit($model::class, $event)) {
            return new AuditLog();
        }

        $user = Auth::user();
        $request = request();

        // Calcular campos que cambiaron
        $changedFields = [];
        if ($oldValues && $newValues) {
            $changedFields = array_keys(array_filter(
                $newValues,
                fn ($value, $key) => ($oldValues[$key] ?? null) !== $value,
                ARRAY_FILTER_USE_BOTH
            ));
        }

        // Enmascarar valores sensibles
        if (config('audit.changes.mask_sensitive_values')) {
            $oldValues = static::maskSensitiveValues($oldValues);
            $newValues = static::maskSensitiveValues($newValues);
        }

        // Limitar tamaño de campos
        $maxSize = config('audit.changes.max_field_size', 500);
        if ($oldValues) {
            $oldValues = static::truncateValues($oldValues, $maxSize);
        }
        if ($newValues) {
            $newValues = static::truncateValues($newValues, $maxSize);
        }

        $userNombre = $user ? trim(($user->nombre ?? $user->name ?? '') . ' ' . ($user->apellidos ?? '')) : null;

        $isCritical = static::isCriticalEvent($event, $model);

        $empresaId = $model->getAttribute('empresa_id') ?? $user?->empresa_id;

        // Crear log de auditoría usando el esquema real de audit_logs
        $audit = new AuditLog();
        $audit->fill([
            'action' => $event,
            'auditable_type' => $model::class,
            'auditable_id' => $model->getKey(),
            'user_id' => $user?->id,
            'user_email' => $user?->email,
            'user_name' => $userNombre !== '' ? $userNombre : null,
            'old_values' => $oldValues,
            'new_values' => $newValues,
            'ip_address' => $request->ip(),
            'user_agent' => $request->userAgent(),
            'request_method' => $request->method(),
            'request_path' => $request->path(),
            'involves_sensitive_data' => $isCritical,
            'change_reason' => static::generateDescription($event, $model, $changedFields),
            'metadata' => [
                'changed_fields' => $changedFields,
                'route_action' => $request->route()?->getActionName(),
                'empresa_id' => $empresaId,
            ],
        ]);
        if ($empresaId !== null && \App\Support\Database\SchemaColumnCache::hasColumn('audit_logs', 'empresa_id')) {
            $audit->setAttribute('empresa_id', (int) $empresaId);
        }
        $audit->save();

        // Loguear evento crítico
        if ($isCritical) {
            static::logCriticalEvent($audit, $changedFields);
        }

        return $audit;
    }

    /**
     * Verificar si un modelo debe auditarse
     *
     * @param string $modelClass Clase del modelo
     * @param string $event Tipo de evento
     * @return bool
     */
    public static function shouldAudit(string $modelClass, string $event): bool
    {
        $auditedModels = config('audit.models', []);

        // Si no hay configuración específica del modelo
        if (! isset($auditedModels[$modelClass])) {
            // Auditar todos los modelos por defecto
            return true;
        }

        $config = $auditedModels[$modelClass];

        // Modelo deshabilitado
        if (! ($config['enabled'] ?? true)) {
            return false;
        }

        // Evento no auditado para este modelo (soporta listas ['created', ...] o mapas ['created' => true])
        $events = $config['events'] ?? config('audit.events', []);
        if (is_array($events)) {
            if (array_is_list($events)) {
                return in_array($event, $events, true);
            }

            if (! ($events[$event] ?? true)) {
                return false;
            }
        }

        return true;
    }

    /**
     * Enmascarar valores sensibles
     *
     * @param array<string, mixed>|null $values
     * @return array<string, mixed>|null
     */
    protected static function maskSensitiveValues(?array $values): ?array
    {
        if (! $values) {
            return null;
        }

        $sensitivePatterns = config('audit.changes.sensitive_patterns', []);
        $maskValue = config('audit.changes.masked_value', '***MASKED***');
        $masked = $values;

        foreach ($values as $key => $value) {
            foreach ($sensitivePatterns as $pattern) {
                if (str_contains(strtolower($key), strtolower($pattern))) {
                    $masked[$key] = $maskValue;
                    break;
                }
            }
        }

        return $masked;
    }

    /**
     * Truncar valores muy grandes
     *
     * @param array<string, mixed>|null $values
     * @param int $maxSize
     * @return array<string, mixed>|null
     */
    protected static function truncateValues(?array $values, int $maxSize): ?array
    {
        if (! $values) {
            return null;
        }

        $truncated = $values;

        foreach ($truncated as $key => $value) {
            if (is_string($value) && strlen($value) > $maxSize) {
                $truncated[$key] = substr($value, 0, $maxSize) . '...';
            }
        }

        return $truncated;
    }

    /**
     * Generar descripción legible del cambio
     *
     * @param string $event
     * @param Model $model
     * @param array<int, string> $changedFields
     * @return string
     */
    protected static function generateDescription(string $event, Model $model, array $changedFields): string
    {
        $user = Auth::user();
        $userName = $user ? trim(($user->nombre ?? $user->name ?? '') . ' ' . ($user->apellidos ?? '')) : '';
        if ($userName === '') {
            $userName = 'Sistema';
        }
        $modelName = class_basename($model::class);
        $modelKey = $model->getKey();

        return match($event) {
            'created' => "{$userName} created {$modelName} #{$modelKey}",
            'updated' => "{$userName} updated {$modelName} #{$modelKey}" .
                        (! empty($changedFields) ? ': ' . implode(', ', $changedFields) : ''),
            'deleted' => "{$userName} deleted {$modelName} #{$modelKey}",
            'restored' => "{$userName} restored {$modelName} #{$modelKey}",
            default => "{$userName} {$event} {$modelName} #{$modelKey}",
        };
    }

    /**
     * Verificar si es un evento crítico
     *
     * @param string $event
     * @param Model $model
     * @return bool
     */
    protected static function isCriticalEvent(string $event, Model $model): bool
    {
        $globalEvents = config('audit.events', []);
        $eventEnabled = is_array($globalEvents) && array_is_list($globalEvents)
            ? in_array($event, $globalEvents, true)
            : (bool) ($globalEvents[$event] ?? false);

        if (! $eventEnabled) {
            return false;
        }

        $criticalModels = config('audit.logging.critical_models', []);

        return in_array($model::class, $criticalModels, true);
    }

    /**
     * Loguear evento crítico
     *
     * @param AuditLog $audit
     * @param array<int, string> $changedFields
     * @return void
     */
    protected static function logCriticalEvent(AuditLog $audit, array $changedFields): void
    {
        $channel = config('audit.logging.channel', 'audit');

        Log::channel($channel)->warning("Critical audit event: {$audit->action}", [
            'audit_id' => $audit->id,
            'model' => $audit->auditable_type,
            'model_id' => $audit->auditable_id,
            'user_id' => $audit->user_id,
            'changed_fields' => $changedFields,
            'timestamp' => $audit->created_at,
        ]);

        // Notificar si está habilitado
        if (config('audit.logging.notify_critical_changes')) {
            static::notifyCriticalChange($audit);
        }
    }

    /**
     * Notificar cambio crítico a administradores activos del inquilino (FASE 70.2).
     *
     * Persiste alertas reales en `notificaciones` además de emitir registro estructurado
     * en el canal `audit`. Opera en modo fail-open para nunca bloquear la auditoría.
     *
     * @param AuditLog $audit
     * @return void
     */
    protected static function notifyCriticalChange($audit): void
    {
        $channel = (string) config('audit.logging.channel', 'audit');
        $empresaId = is_numeric($audit->getAttribute('empresa_id'))
            ? (int) $audit->getAttribute('empresa_id')
            : null;
        $notifiedUserIds = [];

        if ($empresaId !== null && $empresaId > 0) {
            try {
                $admins = \App\Models\Usuario::withoutGlobalScopes()
                    ->where('empresa_id', $empresaId)
                    ->where('activo', true)
                    ->where('eliminado', false)
                    ->where(static function ($query): void {
                        $query->whereHas('roles', static function ($roleQuery): void {
                            $roleQuery->whereIn('nombre', ['Super Administrador', 'Administrador', 'Admin', 'super_admin', 'admin']);
                        })->orWhereHas('roles.permisos', static function ($permQuery): void {
                            $permQuery->whereIn('slug', ['ver-audit-logs', 'ver-compliance']);
                        });
                    })
                    ->get(['id']);

                $modelName = class_basename((string) $audit->auditable_type);
                $titulo = "Cambio crítico auditado: {$modelName} ({$audit->action})";
                $mensaje = sprintf(
                    '%s · ID #%s · Secuencia #%s',
                    $audit->getSummary(),
                    (string) $audit->auditable_id,
                    (string) ($audit->tenant_seq ?? 'N/A')
                );

                foreach ($admins as $admin) {
                    $notificacion = new \App\Models\Notificacion();
                    $notificacion->fill([
                        'usuario_id' => (int) $admin->id,
                        'tipo' => \App\Models\Notificacion::TIPO_WARNING,
                        'titulo' => $titulo,
                        'mensaje' => $mensaje,
                        'datos' => [
                            'audit_id' => $audit->id,
                            'action' => $audit->action,
                            'auditable_type' => $audit->auditable_type,
                            'auditable_id' => $audit->auditable_id,
                            'tenant_seq' => $audit->tenant_seq,
                            'entry_hash' => $audit->entry_hash,
                        ],
                        'leida' => false,
                        'url' => '/compliance/audit-logs/' . $audit->id,
                        'prioridad' => \App\Models\Notificacion::PRIORIDAD_ALTA,
                    ]);
                    $notificacion->setAttribute('empresa_id', $empresaId);
                    $notificacion->save();
                    $notifiedUserIds[] = (int) $admin->id;
                }
            } catch (\Throwable $e) {
                Log::channel($channel)->error('Error despachando notificación de cambio crítico: ' . $e->getMessage(), [
                    'audit_id' => $audit->id,
                    'empresa_id' => $empresaId,
                ]);
            }
        }

        Log::channel($channel)->notice("Critical change notification triggered for audit #{$audit->id}", [
            'audit_id' => $audit->id,
            'empresa_id' => $empresaId,
            'action' => $audit->action,
            'auditable_type' => $audit->auditable_type,
            'auditable_id' => $audit->auditable_id,
            'notified_admin_ids' => $notifiedUserIds,
        ]);
    }

    /**
     * Obtener auditoría de un modelo
     *
     * @param string $modelClass
     * @param int $modelId
     * @param string|null $event
     * @return \Illuminate\Database\Eloquent\Collection<int, AuditLog>
     */
    public static function getModelAudit(string $modelClass, int $modelId, ?string $event = null)
    {
        $query = AuditLog::forModel($modelClass, $modelId);

        if ($event) {
            $query = $query->byAction($event);
        }

        return $query->orderByDesc('created_at')->get();
    }

    /**
     * Obtener auditoría por usuario
     *
     * @param int $userId
     * @param string|null $startDate
     * @param string|null $endDate
     * @return \Illuminate\Database\Eloquent\Collection<int, AuditLog>
     */
    public static function getUserAudit(int $userId, ?string $startDate = null, ?string $endDate = null)
    {
        $query = AuditLog::byUser($userId);

        if ($startDate && $endDate) {
            $query = $query->dateRange(\Carbon\Carbon::parse($startDate), \Carbon\Carbon::parse($endDate));
        }

        return $query->orderByDesc('created_at')->get();
    }

    /**
     * Obtener auditoría por empresa
     *
     * @param int $empresaId
     * @param string|null $event
     * @return \Illuminate\Database\Eloquent\Collection<int, AuditLog>
     */
    public static function getEmpresaAudit(int $empresaId, ?string $event = null)
    {
        $query = AuditLog::byEmpresa($empresaId);

        if ($event) {
            $query = $query->byAction($event);
        }

        return $query->orderByDesc('created_at')->get();
    }

    /**
     * Obtener cambios de un campo específico
     *
     * @param string $field
     * @param int|null $empresaId
     * @return \Illuminate\Database\Eloquent\Collection<int, AuditLog>
     */
    public static function getFieldChanges(string $field, ?int $empresaId = null)
    {
        $query = AuditLog::changedField($field);

        if ($empresaId) {
            $query = $query->byEmpresa($empresaId);
        }

        return $query->orderByDesc('created_at')->get();
    }

    /**
     * Buscar en auditoría
     *
     * @param string $term
     * @param int|null $empresaId
     * @return \Illuminate\Database\Eloquent\Collection<int, AuditLog>
     */
    public static function search(string $term, ?int $empresaId = null)
    {
        $query = AuditLog::search($term);

        if ($empresaId) {
            $query = $query->byEmpresa($empresaId);
        }

        return $query->limit(config('audit.search.max_results', 1000))->get();
    }

    /**
     * Obtener estadísticas de auditoría
     *
     * @param int|null $empresaId
     * @return array<string, mixed>
     */
    public static function getStatistics(?int $empresaId = null): array
    {
        $query = AuditLog::query();

        if ($empresaId) {
            $query = $query->byEmpresa($empresaId);
        }

        return [
            'total_events' => (clone $query)->count(),
            'events_by_type' => (clone $query)->groupBy('action')->selectRaw('action, count(*) as count')->pluck('count', 'action'),
            'events_by_model' => (clone $query)->groupBy('auditable_type')->selectRaw('auditable_type, count(*) as count')->pluck('count', 'auditable_type'),
            'recent_events' => (clone $query)->latest('created_at')->limit(10)->get()->map(static fn (AuditLog $log): string => $log->getSummary()),
            'critical_events' => (clone $query)->sensitiveOnly()->count(),
        ];
    }

    /**
     * Purgar auditoría antigua
     *
     * @return int Número de registros purgados
     */
    public static function purgeOldLogs(): int
    {
        $days = config('audit.retention.purge_after_days');

        if (! $days) {
            return 0;
        }

        // Legal Hold CNPT Costa Rica: nunca purgar audit_logs antes de 1,826 días (5 años)
        $safeDays = max((int) $days, \App\Support\Compliance\StatutoryRetentionRegistry::MIN_STATUTORY_RETENTION_DAYS);
        $date = now()->subDays($safeDays);

        return AuditLog::where('created_at', '<', $date)->delete();
    }

    /**
     * Obtener config de auditoría completa
     *
     * @return array<string, mixed>
     */
    public static function getAuditConfig(): array
    {
        return config('audit', []);
    }

    /**
     * Verificar si auditoría está habilitada
     *
     * @return bool
     */
    public static function isEnabled(): bool
    {
        return config('audit.enabled', true);
    }
}
