<?php

declare(strict_types=1);

namespace App\Observers;

use App\Models\AuditLog;
use App\Models\DataRetentionPolicy;
use App\Support\Compliance\StatutoryRetentionRegistry;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Observer AuditObserver - Rastreo Automático de Auditoría (FASE 54 — SEC-07 / DT-11).
 *
 * - Usa `auth('sanctum')->user()` con fallback a `Auth::user()` y `$user->nombre` real.
 * - Propaga `empresa_id` del modelo/usuario para aislamiento multi-tenant en `audit_logs`.
 * - Usa `Str::uuid()` / `trace_id` W3C (elimina `md5(time())`).
 * - Amplía `$sensitiveFields` (incluye secretos bancarios, MFA, Hacienda, tokens, cédulas).
 * - Cachea `DataRetentionPolicy` por tabla y respeta piso legal CNPT (1,826 días).
 */
class AuditObserver
{
    /** @var array<int, string> */
    protected array $sensitiveFields = [
        'password',
        'password_hash',
        'password_encrypted',
        'secret',
        'mfa_secret',
        'mfa_recovery_codes',
        'token',
        'access_token',
        'refresh_token',
        'api_key',
        'credit_card',
        'ssn',
        'phone',
        'telefono',
        'email',
        'correo',
        'passport',
        'license',
        'cvv',
        'pin',
        'iban',
        'numero_cuenta',
        'cedula',
        'numero_identificacion',
        'num_identificacion_dgt',
        'private_key',
        'certificado',
    ];

    /** @var array<int, string> */
    protected array $ignoredModels = [
        'PassportTokens',
        'OAuthClients',
        'ActivityLog',
        'AuditLog',
        'GdprDeletionRequest',
    ];

    public function created(Model $model): void
    {
        if ($this->shouldIgnore($model)) {
            return;
        }

        $this->createAuditLog($model, 'created', null, $model->getAttributes());
    }

    public function updated(Model $model): void
    {
        if ($this->shouldIgnore($model)) {
            return;
        }

        $oldValues = $model->getOriginal();
        $newValues = $model->getAttributes();

        $changed = [];
        foreach ($newValues as $key => $value) {
            if ($value !== ($oldValues[$key] ?? null)) {
                $changed[$key] = true;
            }
        }

        if ($changed === []) {
            return;
        }

        $this->createAuditLog($model, 'updated', $oldValues, $newValues);
    }

    public function deleting(Model $model): void
    {
        if ($this->shouldIgnore($model)) {
            return;
        }

        if (!method_exists($model, 'trashed')) {
            return;
        }

        $this->createAuditLog($model, 'deleted', $model->getAttributes(), null);
    }

    public function restored(Model $model): void
    {
        if ($this->shouldIgnore($model)) {
            return;
        }

        $this->createAuditLog($model, 'restored', null, $model->getAttributes());
    }

    public function forceDeleting(Model $model): void
    {
        if ($this->shouldIgnore($model)) {
            return;
        }

        $this->createAuditLog($model, 'forceDeleted', $model->getAttributes(), null);
    }

    /**
     * @param array<string, mixed>|null $oldValues
     * @param array<string, mixed>|null $newValues
     */
    protected function createAuditLog(
        Model $model,
        string $action,
        ?array $oldValues,
        ?array $newValues
    ): void {
        try {
            $user = auth('sanctum')->user() ?? Auth::user();
            $request = request();

            $sensitiveFields = $this->detectSensitiveFields($oldValues, $newValues);
            $maskedOld = $this->maskSensitiveValues($oldValues, $sensitiveFields);
            $maskedNew = $this->maskSensitiveValues($newValues, $sensitiveFields);

            $retentionDays = $this->getRetentionDays($model);
            $retentionExpiresAt = $retentionDays > 0
                ? now()->addDays($retentionDays)
                : null;

            $empresaId = $this->resolveEmpresaId($model, $user);
            $userName = 'System';
            if ($user !== null) {
                $nombre = $user->getAttribute('nombre');
                $apellidos = $user->getAttribute('apellidos');
                $fullName = trim((string) $nombre . ' ' . (string) $apellidos);
                $userName = $fullName !== ''
                    ? $fullName
                    : (string) ($user->getAttribute('email') ?? 'Usuario #' . $user->getAuthIdentifier());
            }

            $traceId = (string) (
                $request->attributes->get('trace_id')
                ?? $request->header('X-Trace-Id')
                ?? $request->header('X-Request-ID')
                ?? Str::uuid()
            );

            $auditLog = new AuditLog();
            $auditLog->fill([
                'user_id' => $user?->getAuthIdentifier(),
                'user_email' => $user !== null ? (string) ($user->getAttribute('email') ?? 'system@senselab-core.local') : 'system@senselab-core.local',
                'user_name' => $userName,
                'auditable_type' => $model::class,
                'auditable_id' => $model->getKey(),
                'action' => $action,
                'old_values' => $maskedOld,
                'new_values' => $maskedNew,
                'ip_address' => $request->ip(),
                'user_agent' => $request->userAgent(),
                'request_method' => $request->method(),
                'request_path' => $request->route()?->uri() ?? $request->path(),
                'involves_sensitive_data' => $sensitiveFields !== [],
                'sensitive_fields_mask' => $sensitiveFields !== [] ? $sensitiveFields : null,
                'retention_expires_at' => $retentionExpiresAt,
                'change_reason' => $request->header('X-Change-Reason'),
                'metadata' => [
                    'model_table' => $model->getTable(),
                    'request_id' => $traceId,
                    'empresa_id' => $empresaId,
                ],
            ]);

            if ($empresaId !== null && Schema::hasColumn('audit_logs', 'empresa_id')) {
                $auditLog->setAttribute('empresa_id', $empresaId);
            }

            $auditLog->save();
        } catch (\Throwable $e) {
            Log::error('Error creando AuditLog: ' . $e->getMessage(), [
                'model' => $model::class,
                'action' => $action,
            ]);
        }
    }

    protected function resolveEmpresaId(Model $model, ?\Illuminate\Contracts\Auth\Authenticatable $user): ?int
    {
        $modelEmpresa = $model->getAttribute('empresa_id');
        if (is_numeric($modelEmpresa) && (int) $modelEmpresa > 0) {
            return (int) $modelEmpresa;
        }

        if ($model instanceof \App\Models\Empresa && is_numeric($model->getKey())) {
            return (int) $model->getKey();
        }

        if ($user instanceof Model) {
            $userEmpresa = $user->getAttribute('empresa_id');
            if (is_numeric($userEmpresa) && (int) $userEmpresa > 0) {
                return (int) $userEmpresa;
            }
        }

        return null;
    }

    /**
     * @param array<string, mixed>|null $oldValues
     * @param array<string, mixed>|null $newValues
     * @return array<int, string>
     */
    protected function detectSensitiveFields(?array $oldValues, ?array $newValues): array
    {
        $sensitive = [];

        $allValues = array_merge($oldValues ?? [], $newValues ?? []);
        foreach (array_keys($allValues) as $field) {
            if ($this->isSensitiveField((string) $field)) {
                $sensitive[] = (string) $field;
            }
        }

        return array_values(array_unique($sensitive));
    }

    protected function isSensitiveField(string $field): bool
    {
        $field = strtolower($field);

        foreach ($this->sensitiveFields as $pattern) {
            if (str_contains($field, strtolower($pattern))) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param array<string, mixed>|null $values
     * @param array<int, string> $sensitiveFields
     * @return array<string, mixed>|null
     */
    protected function maskSensitiveValues(?array $values, array $sensitiveFields): ?array
    {
        if (!$values) {
            return null;
        }

        foreach ($sensitiveFields as $field) {
            if (array_key_exists($field, $values)) {
                $values[$field] = '***MASKED***';
            }
        }

        return $values;
    }

    /**
     * Obtiene días de retención cacheados por tabla respetando el piso CNPT (1,826 días).
     */
    protected function getRetentionDays(Model $model): int
    {
        $table = $model->getTable();
        $minStatutory = StatutoryRetentionRegistry::minRetentionDays($table);
        $defaultDays = max(365, $minStatutory);

        $cachedDays = (int) Cache::remember(
            "audit:retention_days:{$table}",
            300,
            static function () use ($table, $defaultDays): int {
                $policy = DataRetentionPolicy::withoutGlobalScopes()
                    ->where('table_name', $table)
                    ->where('enabled', true)
                    ->orderByDesc('retention_days')
                    ->first(['retention_days']);

                return $policy !== null ? (int) $policy->retention_days : $defaultDays;
            }
        );

        return max($cachedDays, $minStatutory);
    }

    protected function shouldIgnore(Model $model): bool
    {
        $modelClass = class_basename($model);

        foreach ($this->ignoredModels as $ignored) {
            if (Str::contains($modelClass, $ignored)) {
                return true;
            }
        }

        return false;
    }
}
