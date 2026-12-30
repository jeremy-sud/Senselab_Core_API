<?php

declare(strict_types=1);

namespace App\Services;

use App\Exceptions\BusinessException;
use App\Models\AuditLog;
use App\Models\GdprDeletionRequest;
use App\Models\Usuario;
use Carbon\Carbon;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

/**
 * Servicio de gestión de solicitudes GDPR (Derecho al Olvido) — Regla 2 + FASE 54 hardening.
 */
class GdprComplianceService
{
    private const MAX_OTP_ATTEMPTS = 5;

    /**
     * Crea una solicitud de eliminación GDPR, registra AuditLog y envía código OTP por email.
     *
     * @param array<string, mixed> $validated
     */
    public function createRequest(Usuario $user, array $validated, ?string $ipAddress): GdprDeletionRequest
    {
        $gdprRequest = new GdprDeletionRequest();
        $gdprRequest->fill([
            'user_id' => $user->id,
            'email' => $user->email,
            'request_type' => $validated['request_type'],
            'status' => 'pending',
            'reason' => $validated['reason'] ?? null,
            'scope' => $validated['scope'] ?? ['all_personal_data'],
            'ip_address' => $ipAddress,
        ]);
        if (\App\Support\Database\SchemaColumnCache::hasColumn('gdpr_deletion_requests', 'empresa_id')) {
            $gdprRequest->setAttribute('empresa_id', $user->empresa_id);
        }
        $gdprRequest->save();

        $this->logAudit($user, $gdprRequest, 'created', null, $gdprRequest->toArray(), $ipAddress, 'POST', 'api/gdpr/requests', 'Nueva solicitud de derecho al olvido GDPR');

        $verificationCode = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        Cache::put('gdpr_verification_' . $gdprRequest->id, $verificationCode, now()->addMinutes(15));
        Cache::forget('gdpr_verification_attempts_' . $gdprRequest->id);

        try {
            Mail::raw(
                "Su código de verificación GDPR es: {$verificationCode}\n\nEste código expira en 15 minutos.",
                static function ($message) use ($user): void {
                    $message->to($user->email)
                        ->subject('Código de verificación GDPR - Senselab Core');
                }
            );
        } catch (\Throwable $mailException) {
            Log::warning('No se pudo enviar email de verificación GDPR', [
                'user_id' => $user->id,
                'error' => $mailException->getMessage(),
            ]);
        }

        return $gdprRequest;
    }

    /**
     * Busca una solicitud GDPR por gdpr_request_id o id, restringida al tenant si aplica.
     */
    public function findRequest(string $id, ?Usuario $actor = null): GdprDeletionRequest
    {
        $query = GdprDeletionRequest::query()->where(function ($q) use ($id): void {
            $q->where('gdpr_request_id', $id);
            if (ctype_digit($id)) {
                $q->orWhere('id', (int) $id);
            }
        });

        if (
            $actor !== null
            && !$actor->hasRole('Super Administrador')
            && \App\Support\Database\SchemaColumnCache::hasColumn('gdpr_deletion_requests', 'empresa_id')
        ) {
            $query->where('empresa_id', $actor->empresa_id);
        }

        return $query->firstOrFail();
    }

    /**
     * Verifica la identidad del solicitante usando comparación en tiempo constante y máximo 5 intentos OTP.
     *
     * @return array{status: int, payload: array<string, mixed>}
     */
    public function verifyIdentity(string $id, Usuario $user, string $verificationCode, string $method): array
    {
        $gdprRequest = $this->findRequest($id, $user);

        if ((int) $gdprRequest->user_id !== (int) $user->id) {
            return ['status' => 403, 'payload' => ['error' => 'No autorizado']];
        }

        if ($gdprRequest->verified_identity) {
            return [
                'status' => 400,
                'payload' => ['success' => false, 'message' => 'Identidad ya fue verificada'],
            ];
        }

        $codeKey = 'gdpr_verification_' . $gdprRequest->id;
        $attemptsKey = 'gdpr_verification_attempts_' . $gdprRequest->id;

        $cachedCode = Cache::get($codeKey);
        if (!is_string($cachedCode) || $cachedCode === '') {
            return [
                'status' => 400,
                'payload' => ['success' => false, 'message' => 'El código de verificación ha expirado o no existe. Solicite uno nuevo.'],
            ];
        }

        $attempts = (int) Cache::get($attemptsKey, 0);
        if ($attempts >= self::MAX_OTP_ATTEMPTS) {
            Cache::forget($codeKey);
            return [
                'status' => 429,
                'payload' => ['success' => false, 'message' => 'Se excedió el número máximo de intentos de verificación OTP. Solicite un nuevo código.'],
            ];
        }

        if (!hash_equals($cachedCode, $verificationCode)) {
            $newAttempts = $attempts + 1;
            Cache::put($attemptsKey, $newAttempts, now()->addMinutes(15));
            if ($newAttempts >= self::MAX_OTP_ATTEMPTS) {
                Cache::forget($codeKey);
            }

            return [
                'status' => 400,
                'payload' => ['success' => false, 'message' => 'Código de verificación incorrecto.'],
            ];
        }

        Cache::forget($codeKey);
        Cache::forget($attemptsKey);

        $gdprRequest->verifyIdentity($method);

        return [
            'status' => 200,
            'payload' => [
                'success' => true,
                'message' => 'Identidad verificada exitosamente',
                'status' => 'verified',
                'next_step' => 'wait_approval',
            ],
        ];
    }

    /**
     * Verifica si el actor puede administrar solicitudes GDPR de su tenant.
     */
    public function canManageTenantGdpr(?Usuario $user): bool
    {
        if ($user === null) {
            return false;
        }

        return $user->hasRole('Super Administrador')
            || $user->hasRole('Administrador')
            || $user->hasPermission('aprobar-gdpr')
            || $user->hasPermission('rechazar-gdpr')
            || $user->hasPermission('ver-gdpr-estadisticas');
    }

    /**
     * Aprueba una solicitud GDPR dentro del tenant del administrador.
     *
     * @return array{status: int, payload: array<string, mixed>}
     */
    public function approveRequest(string $id, Usuario $admin, ?string $ipAddress): array
    {
        if (!$this->canManageTenantGdpr($admin)) {
            return ['status' => 403, 'payload' => ['error' => 'No autorizado']];
        }

        $gdprRequest = $this->findRequest($id, $admin);

        if (!$gdprRequest->verified_identity) {
            return [
                'status' => 400,
                'payload' => ['success' => false, 'message' => 'Usuario aún no ha verificado identidad'],
            ];
        }

        $gdprRequest->approve((int) $admin->id);

        $this->logAudit(
            $admin,
            $gdprRequest,
            'updated',
            ['status' => 'pending'],
            ['status' => 'approved'],
            $ipAddress,
            'POST',
            "api/gdpr/requests/{$id}/approve",
            'Admin aprobó solicitud GDPR'
        );

        return [
            'status' => 200,
            'payload' => [
                'success' => true,
                'message' => 'Solicitud aprobada',
                'status' => 'approved',
                'deadline' => $gdprRequest->delete_after?->toIso8601String(),
            ],
        ];
    }

    /**
     * Rechaza una solicitud GDPR dentro del tenant del administrador.
     *
     * @return array{status: int, payload: array<string, mixed>}
     */
    public function rejectRequest(string $id, Usuario $admin, string $reason, ?string $ipAddress): array
    {
        if (!$this->canManageTenantGdpr($admin)) {
            return ['status' => 403, 'payload' => ['error' => 'No autorizado']];
        }

        $gdprRequest = $this->findRequest($id, $admin);
        $gdprRequest->reject((int) $admin->id, $reason);

        $this->logAudit(
            $admin,
            $gdprRequest,
            'updated',
            ['status' => 'pending'],
            ['status' => 'rejected'],
            $ipAddress,
            'POST',
            "api/gdpr/requests/{$id}/reject",
            'Admin rechazó solicitud GDPR'
        );

        return [
            'status' => 200,
            'payload' => [
                'success' => true,
                'message' => 'Solicitud rechazada',
                'status' => 'rejected',
            ],
        ];
    }

    /**
     * @return LengthAwarePaginator<int, GdprDeletionRequest>
     */
    public function listUserRequests(Usuario $user, int $perPage = 10): LengthAwarePaginator
    {
        return GdprDeletionRequest::where('user_id', $user->id)
            ->latest()
            ->paginate($perPage);
    }

    /**
     * @return array<string, int>
     */
    public function getStats(Usuario $admin): array
    {
        if (!$this->canManageTenantGdpr($admin)) {
            throw BusinessException::withCode('No autorizado para consultar estadísticas GDPR.', 'GDPR_FORBIDDEN', 403);
        }

        $now = Carbon::now();
        $thirtyDaysAgo = $now->copy()->subDays(30);

        $baseQuery = GdprDeletionRequest::query();
        if (
            !$admin->hasRole('Super Administrador')
            && \App\Support\Database\SchemaColumnCache::hasColumn('gdpr_deletion_requests', 'empresa_id')
        ) {
            $baseQuery->where('empresa_id', $admin->empresa_id);
        }

        return [
            'total_requests' => (clone $baseQuery)->count(),
            'pending_requests' => (clone $baseQuery)->where('status', 'pending')->count(),
            'approved_requests' => (clone $baseQuery)->where('status', 'approved')->count(),
            'completed_requests' => (clone $baseQuery)->where('status', 'completed')->count(),
            'failed_requests' => (clone $baseQuery)->where('status', 'failed')->count(),
            'rejected_requests' => (clone $baseQuery)->where('status', 'rejected')->count(),
            'requests_last_30_days' => (clone $baseQuery)->whereBetween('created_at', [$thirtyDaysAgo, $now])->count(),
            'due_today' => (clone $baseQuery)->dueToday()->count(),
            'no_identity_verified' => (clone $baseQuery)->where('verified_identity', false)->count(),
        ];
    }

    /**
     * @param array<string, mixed>|null $oldValues
     * @param array<string, mixed>|null $newValues
     */
    private function logAudit(
        Usuario $actor,
        GdprDeletionRequest $gdprRequest,
        string $action,
        ?array $oldValues,
        ?array $newValues,
        ?string $ipAddress,
        string $method,
        string $path,
        string $reason
    ): void {
        $audit = new AuditLog();
        $audit->fill([
            'user_id' => $actor->id,
            'user_email' => $actor->email,
            'user_name' => $actor->nombre ?? $actor->email,
            'auditable_type' => GdprDeletionRequest::class,
            'auditable_id' => (string) $gdprRequest->id,
            'action' => $action,
            'old_values' => $oldValues,
            'new_values' => $newValues,
            'ip_address' => $ipAddress,
            'request_method' => $method,
            'request_path' => $path,
            'involves_sensitive_data' => true,
            'change_reason' => $reason,
        ]);
        if (\App\Support\Database\SchemaColumnCache::hasColumn('audit_logs', 'empresa_id')) {
            $audit->setAttribute('empresa_id', $actor->empresa_id);
        }
        $audit->save();
    }
}
