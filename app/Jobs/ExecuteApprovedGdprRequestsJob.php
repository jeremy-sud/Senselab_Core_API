<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Models\Empresa;
use App\Models\GdprDeletionRequest;
use App\Models\Usuario;
use App\Support\Compliance\StatutoryRetentionRegistry;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Spatie\Multitenancy\Jobs\NotTenantAware;

/**
 * Job programado (FASE 54 — DOM-16 / SEC-18) que ejecuta solicitudes GDPR aprobadas vencidas,
 * separando estrictamente:
 * 1. Borrado / anonimización CSPRNG inmediata de PII no estatutaria (perfil de usuario, sesiones, tokens, notificaciones).
 * 2. Preservación intacta de comprobantes fiscales, ventas, contabilidad y auditoría bajo
 *    Legal Hold CNPT Costa Rica (5–10 años), dejando constancia formal GDPR Art. 17(3)(b).
 */
class ExecuteApprovedGdprRequestsJob implements ShouldQueue, NotTenantAware
{
    use Queueable;

    public int $tries = 3;

    public int $maxExceptions = 2;

    public int $timeout = 300;

    /** @var array<int, int> */
    public array $backoff = [60, 180, 600];

    public function __construct(?string $queue = 'maintenance')
    {
        if ($queue !== null && $queue !== '') {
            $this->onQueue($queue);
        }
    }

    public function handle(): void
    {
        GdprDeletionRequest::withoutGlobalScopes()
            ->dueToday()
            ->orderBy('id')
            ->chunkById(50, function ($requests): void {
                foreach ($requests as $request) {
                    $this->processRequest($request);
                }
            });
    }

    public function processRequest(GdprDeletionRequest $request): void
    {
        $empresaId = $request->empresa_id !== null ? (int) $request->empresa_id : null;
        $empresa = $empresaId !== null ? Empresa::withoutGlobalScopes()->find($empresaId) : null;

        if ($empresa !== null) {
            $empresa->makeCurrent();
        }

        try {
            $request->markAsProcessing();

            $erasedSummary = [];
            $userId = $request->user_id !== null ? (int) $request->user_id : null;

            DB::transaction(function () use ($userId, $empresaId, &$erasedSummary): void {
                if ($userId === null) {
                    return;
                }

                // 1. Revocar tokens Sanctum activos
                if (Schema::hasTable('personal_access_tokens')) {
                    $tokensDeleted = DB::table('personal_access_tokens')
                        ->where('tokenable_type', Usuario::class)
                        ->where('tokenable_id', $userId)
                        ->delete();
                    $erasedSummary['sanctum_tokens_revoked'] = $tokensDeleted;
                }

                // 2. Eliminar sesiones no estatutarias del usuario
                if (Schema::hasTable('sesiones_usuarios')) {
                    $sessionsQuery = DB::table('sesiones_usuarios')->where('usuario_id', $userId);
                    if ($empresaId !== null && Schema::hasColumn('sesiones_usuarios', 'empresa_id')) {
                        $sessionsQuery->where('empresa_id', $empresaId);
                    }
                    $erasedSummary['sessions_deleted'] = $sessionsQuery->delete();
                }

                // 3. Eliminar notificaciones no estatutarias del usuario
                if (Schema::hasTable('notificaciones')) {
                    $notifQuery = DB::table('notificaciones')->where('usuario_id', $userId);
                    if ($empresaId !== null && Schema::hasColumn('notificaciones', 'empresa_id')) {
                        $notifQuery->where('empresa_id', $empresaId);
                    }
                    $erasedSummary['notifications_deleted'] = $notifQuery->delete();
                }

                // 4. Anonimizar PII no estatutaria del registro de Usuario con seudónimo CSPRNG
                $usuario = Usuario::withoutGlobalScopes()->find($userId);
                if ($usuario !== null) {
                    $pseudonym = bin2hex(random_bytes(8));
                    $updates = [
                        'nombre' => 'Usuario Anonimizado',
                        'apellidos' => 'GDPR-' . strtoupper(substr($pseudonym, 0, 8)),
                        'email' => "anon_{$pseudonym}@redacted.local",
                        'telefono' => null,
                        'direccion' => null,
                        'activo' => false,
                        'eliminado' => true,
                    ];

                    if (Schema::hasColumn('usuarios', 'mfa_secret')) {
                        $updates['mfa_secret'] = null;
                    }
                    if (Schema::hasColumn('usuarios', 'mfa_recovery_codes')) {
                        $updates['mfa_recovery_codes'] = null;
                    }
                    if (Schema::hasColumn('usuarios', 'mfa_enabled')) {
                        $updates['mfa_enabled'] = false;
                    }

                    $usuario->forceFill($updates)->save();
                    $erasedSummary['user_anonymized'] = true;
                }
            });

            // 5. Verificar si la solicitud abarca categorías estatutarias ('all', 'invoices', etc.)
            $scope = is_array($request->scope) ? $request->scope : [];
            $includesStatutoryScope = in_array((string) $request->request_type, ['all', 'data', 'account'], true)
                || in_array('invoices', $scope, true)
                || in_array('all_personal_data', $scope, true)
                || in_array('accounting', $scope, true);

            $legalHoldNotice = $includesStatutoryScope
                ? StatutoryRetentionRegistry::buildLegalHoldNotice()
                : null;

            $existingSummary = is_array($request->data_summary) ? $request->data_summary : [];
            $existingSummary['non_statutory_erasure'] = $erasedSummary;
            if ($legalHoldNotice !== null) {
                $existingSummary['legal_hold'] = $legalHoldNotice;
            }

            $request->update([
                'data_summary' => $existingSummary,
            ]);

            if ($legalHoldNotice !== null) {
                $request->logAction(
                    'statutory_legal_hold_applied',
                    'GDPR Art. 17(3)(b): Datos fiscales, contables y de auditoría preservados bajo retención legal obligatoria CNPT Costa Rica (mínimo 5 años / 1,826 días).'
                );
            }

            $request->markAsCompleted();

            Log::info('ExecuteApprovedGdprRequestsJob: Solicitud GDPR completada con respeto a Legal Hold CNPT', [
                'gdpr_request_id' => $request->gdpr_request_id,
                'empresa_id' => $empresaId,
                'legal_hold_applied' => $legalHoldNotice !== null,
            ]);
        } catch (\Throwable $e) {
            $request->recordFailedAttempt($e->getMessage());

            Log::error('ExecuteApprovedGdprRequestsJob: Error ejecutando solicitud GDPR', [
                'gdpr_request_id' => $request->gdpr_request_id,
                'empresa_id' => $empresaId,
                'error' => $e->getMessage(),
            ]);
        } finally {
            Empresa::forgetCurrent();
        }
    }
}
