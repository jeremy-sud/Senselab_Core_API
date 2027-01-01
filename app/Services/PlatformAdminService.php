<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\AuditLog;
use App\Models\Empresa;
use App\Models\Rol;
use App\Models\Subscription;
use App\Models\Usuario;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Servicio de consola global de plataforma para Super Administradores (Regla 2).
 *
 * Opera bajo prefijo `/api/v5/platform/*` (evitando bloqueos WAF en `/admin`) con
 * verificación estricta de rol `Super Administrador` y datos reales persistidos.
 */
class PlatformAdminService
{
    public function __construct(
        private readonly TenantSubscriptionService $subscriptionService
    ) {
    }

    /**
     * Lista todos los usuarios/inquilinos registrados en la plataforma.
     *
     * @return list<array<string, mixed>>
     *
     * @throws AuthorizationException
     */
    public function listUsers(Usuario $actor): array
    {
        $this->assertSuperAdmin($actor);

        $subscriptions = Subscription::withoutGlobalScopes()
            ->get()
            ->keyBy('empresa_id');

        return array_values(
            Usuario::withoutGlobalScopes()
                ->with(['empresa', 'cargo', 'roles'])
                ->where('eliminado', false)
                ->orderBy('id')
                ->get()
                ->map(function (Usuario $user) use ($subscriptions): array {
                    $empresaId = (int) $user->empresa_id;
                    $tenantId = $this->subscriptionService->buildTenantId($empresaId);
                    /** @var Subscription|null $subscription */
                    $subscription = $subscriptions->get($empresaId);

                    $isFounder = $user->roles->contains(
                        static fn (Rol $rol): bool => $rol->nombre === 'Super Administrador'
                    );

                    $plan = $subscription !== null
                        ? (string) $subscription->plan
                        : ($isFounder ? 'enterprise' : 'starter');

                    $empresa = $user->empresa;
                    $cargo = $user->cargo;
                    $empresaActiva = $empresa === null || (bool) $empresa->activo;
                    $isSuspended = ! (bool) $user->activo
                        || ! $empresaActiva
                        || ($subscription !== null && $subscription->status === 'suspended');

                    /** @var mixed $creadoEn */
                    $creadoEn = $user->getAttribute('creado_en');
                    $joinedDate = $creadoEn instanceof \Carbon\CarbonInterface ? $creadoEn->format('d M Y') : '';
                    $createdAtIso = $creadoEn instanceof \Carbon\CarbonInterface ? $creadoEn->toISOString() : null;

                    return [
                        'id' => $user->id,
                        'name' => trim($user->nombre . ' ' . ($user->apellidos ?? '')),
                        'email' => $user->email,
                        'tenant_id' => $tenantId,
                        'company_name' => $empresa !== null ? $empresa->nombre : 'Senselab',
                        'role' => $isFounder
                            ? ($cargo !== null ? $cargo->nombre : 'Super Administrador')
                            : ($cargo !== null ? $cargo->nombre : null),
                        'is_founder' => $isFounder,
                        'plan' => $plan,
                        'plan_status' => $isSuspended ? 'suspended' : 'active',
                        'joinedDate' => $joinedDate,
                        'created_at' => $createdAtIso,
                        'invoiceHistory' => [],
                    ];
                })
                ->all()
        );
    }

    /**
     * Lista los eventos globales más recientes de la bitácora de auditoría.
     *
     * @return list<array<string, mixed>>
     *
     * @throws AuthorizationException
     */
    public function listActivity(Usuario $actor, int $limit = 50): array
    {
        $this->assertSuperAdmin($actor);
        $safeLimit = max(1, min($limit, 100));

        return array_values(
            AuditLog::withoutGlobalScopes()
                ->orderByDesc('created_at')
                ->limit($safeLimit)
                ->get()
                ->map(static function (AuditLog $log): array {
                    $createdAt = $log->created_at;
                    $desc = is_string($log->change_reason) && trim($log->change_reason) !== ''
                        ? trim($log->change_reason)
                        : $log->getSummary();

                    return [
                        'id' => (string) $log->id,
                        'time' => $createdAt ? $createdAt->format('d/m H:i') : '',
                        'timestamp' => $createdAt?->toISOString(),
                        'type' => (string) $log->action,
                        'desc' => $desc,
                        'user_email' => $log->user_email,
                        'ip' => $log->ip_address,
                    ];
                })
                ->all()
        );
    }

    /**
     * Actualiza manualmente el plan y estado de un inquilino y retorna el listado refrescado.
     *
     * @return list<array<string, mixed>>
     *
     * @throws AuthorizationException
     * @throws ModelNotFoundException<Empresa>
     * @throws ValidationException
     */
    public function overrideTenantPlan(
        Usuario $actor,
        string $tenantIdentifier,
        string $plan,
        string $planStatus,
        ?string $ipAddress = null
    ): array {
        $this->assertSuperAdmin($actor);

        $empresa = $this->resolveTargetEmpresa($tenantIdentifier);
        if ($empresa === null) {
            throw (new ModelNotFoundException())->setModel(Empresa::class, [$tenantIdentifier]);
        }

        $hasSuperAdmin = Usuario::withoutGlobalScopes()
            ->where('empresa_id', $empresa->id)
            ->whereHas('roles', static function ($q): void {
                $q->where('nombre', 'Super Administrador')
                    ->where('roles.activo', true)
                    ->where('roles.eliminado', false);
            })
            ->exists();

        if ($hasSuperAdmin && $planStatus === 'suspended') {
            throw ValidationException::withMessages([
                'plan_status' => ['No se puede suspender el inquilino de un Super Administrador.'],
            ]);
        }

        $tenantId = $this->subscriptionService->buildTenantId((int) $empresa->id);
        [$maxUsers, $maxInvoices, $maxAi] = $this->resolvePlanLimits($plan);

        DB::transaction(function () use ($actor, $empresa, $tenantId, $plan, $planStatus, $maxUsers, $maxInvoices, $maxAi, $ipAddress): void {
            /** @var Subscription|null $subscription */
            $subscription = Subscription::withoutGlobalScopes()
                ->where('empresa_id', $empresa->id)
                ->first();

            $subAttributes = [
                'tenant_id' => $tenantId,
                'usuario_id' => $subscription !== null && $subscription->usuario_id !== null
                    ? $subscription->usuario_id
                    : $actor->id,
                'plan' => $plan,
                'status' => $planStatus === 'suspended' ? 'suspended' : 'active',
                'max_users' => $maxUsers,
                'max_invoices_month' => $maxInvoices,
                'max_ai_queries_month' => $maxAi,
                'current_period_end' => $subscription !== null && $subscription->current_period_end !== null
                    ? $subscription->current_period_end
                    : now()->addYear(),
            ];

            if ($subscription !== null) {
                $subscription->fill($subAttributes)->saveQuietly();
            } else {
                $newSubscription = new Subscription();
                $newSubscription->forceFill(array_merge($subAttributes, [
                    'empresa_id' => (int) $empresa->id,
                ]))->saveQuietly();
            }

            $empresa->forceFill([
                'activo' => $planStatus !== 'suspended',
            ])->save();

            $audit = new AuditLog();
            $audit->forceFill([
                'empresa_id' => (int) $empresa->id,
                'user_id' => $actor->id,
                'user_email' => $actor->email,
                'user_name' => trim($actor->nombre . ' ' . ($actor->apellidos ?? '')),
                'auditable_type' => Empresa::class,
                'auditable_id' => $empresa->id,
                'action' => 'manual_override',
                'new_values' => [
                    'plan' => $plan,
                    'plan_status' => $planStatus,
                    'tenant_id' => $tenantId,
                ],
                'ip_address' => $ipAddress,
                'request_method' => 'POST',
                'request_path' => "/api/v5/platform/users/{$tenantId}/override",
                'change_reason' => sprintf(
                    'Override manual por %s: %s actualizado a plan %s (%s).',
                    $actor->email,
                    $empresa->nombre,
                    strtoupper($plan),
                    strtoupper($planStatus)
                ),
                'created_at' => now(),
            ])->saveQuietly();
        });

        return $this->listUsers($actor);
    }

    /**
     * @throws AuthorizationException
     */
    private function assertSuperAdmin(Usuario $actor): void
    {
        if (! $actor->hasRole('Super Administrador')) {
            throw new AuthorizationException(
                'Se requiere rol Super Administrador para acceder a la consola de plataforma.'
            );
        }
    }

    private function resolveTargetEmpresa(string $tenantIdentifier): ?Empresa
    {
        $trimmed = trim($tenantIdentifier);
        if (preg_match('/^sl_tenant_0*(\d+)$/i', $trimmed, $matches) === 1) {
            return Empresa::withoutGlobalScopes()->find((int) $matches[1]);
        }

        if (ctype_digit($trimmed)) {
            $numericId = (int) $trimmed;
            $empresa = Empresa::withoutGlobalScopes()->find($numericId);
            if ($empresa !== null) {
                return $empresa;
            }

            /** @var Usuario|null $user */
            $user = Usuario::withoutGlobalScopes()->find($numericId);
            if ($user !== null) {
                return Empresa::withoutGlobalScopes()->find((int) $user->empresa_id);
            }
        }

        return null;
    }

    /**
     * @return array{0: int, 1: int, 2: int}
     */
    private function resolvePlanLimits(string $plan): array
    {
        $maxUsers = match ($plan) {
            'free', 'starter' => 1,
            'pro' => 3,
            'business', 'enterprise' => 999999,
            default => 1,
        };

        $maxInvoices = match ($plan) {
            'free' => 10,
            'starter' => 50,
            'pro' => 250,
            'business', 'enterprise' => 999999,
            default => 50,
        };

        $maxAi = match ($plan) {
            'free' => 5,
            'starter' => 10,
            'pro' => 100,
            'business', 'enterprise' => 999999,
            default => 10,
        };

        return [$maxUsers, $maxInvoices, $maxAi];
    }
}
