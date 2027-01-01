<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\AuditLog;
use App\Models\DataRetentionPolicy;
use App\Models\GdprDeletionRequest;
use App\Services\Compliance\DataRetentionExecutionService;
use Carbon\Carbon;
use Illuminate\Contracts\Pagination\CursorPaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;

/**
 * Servicio para el dashboard de Compliance/GDPR.
 *
 * Encapsula la lógica de agregación de métricas, reportes
 * y estadísticas de cumplimiento.
 */
class ComplianceDashboardService
{
    public function __construct(
        private readonly DataRetentionExecutionService $retentionExecutionService = new DataRetentionExecutionService(),
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    public function getDashboardSummary(): array
    {
        $auditSummary = $this->getAuditSummary();
        $gdprSummary = $this->getGdprSummary();
        $retentionSummary = $this->getRetentionSummary();

        return [
            'audit_logs' => $auditSummary,
            'gdpr_requests' => $gdprSummary,
            'retention_policies' => $retentionSummary,
            'data_protection' => $this->getDataProtectionStatus($auditSummary, $gdprSummary, $retentionSummary),
            'recent_sensitive_changes' => $this->getRecentSensitiveChanges(),
        ];
    }

    /**
     * @param array<string, mixed> $filtros
     * @return LengthAwarePaginator<int, AuditLog>
     */
    public function getAuditLogs(array $filtros = [], int $perPage = 20): LengthAwarePaginator
    {
        return $this->buildAuditLogsQuery($filtros)->paginate($perPage);
    }

    /**
     * Paginación por cursor sobre `audit_logs` (`?pagination=cursor` — FASE 69.3).
     *
     * @param array<string, mixed> $filtros
     * @return CursorPaginator<int, AuditLog>
     */
    public function getAuditLogsCursor(array $filtros = [], int $perPage = 20, ?string $cursor = null): CursorPaginator
    {
        return $this->buildAuditLogsQuery($filtros)
            ->cursorPaginate(max(1, min(100, $perPage)), ['*'], 'cursor', $cursor);
    }

    /**
     * @param array<string, mixed> $filtros
     * @return Builder<AuditLog>
     */
    private function buildAuditLogsQuery(array $filtros): Builder
    {
        $query = AuditLog::query();

        if (!empty($filtros['action'])) {
            $query->byAction($filtros['action']);
        }

        if (!empty($filtros['user_id'])) {
            $query->byUser($filtros['user_id']);
        }

        if (!empty($filtros['model_type'])) {
            $query->forModel($filtros['model_type']);
        }

        if (!empty($filtros['sensitive_only'])) {
            $query->sensitiveOnly();
        }

        if (!empty($filtros['date_from']) && !empty($filtros['date_to'])) {
            $from = Carbon::parse($filtros['date_from']);
            $to = Carbon::parse($filtros['date_to']);
            $query->dateRange($from, $to);
        }

        if (!empty($filtros['ip'])) {
            $query->byIp($filtros['ip']);
        }

        return $query->orderByDesc('created_at')->orderByDesc('id');
    }

    /**
     * @return array<string, mixed>
     */
    public function getAuditLogDetail(string $id): array
    {
        $log = AuditLog::findOrFail($id);

        return [
            'id' => $log->id,
            'summary' => $log->getSummary(),
            'changes' => $log->getReadableChanges(),
            'user' => [
                'id' => $log->user_id,
                'email' => $log->user_email,
                'name' => $log->user_name,
            ],
            'context' => [
                'ip' => $log->ip_address,
                'user_agent' => $log->user_agent,
                'method' => $log->request_method,
                'path' => $log->request_path,
            ],
            'sensitive_data' => $log->involves_sensitive_data,
            'sensitive_fields' => $log->sensitive_fields_mask,
            'retention_expires' => $log->retention_expires_at?->toIso8601String(),
            'metadata' => $log->metadata,
            'created_at' => $log->created_at?->toIso8601String(),
        ];
    }

    /**
     * @return LengthAwarePaginator<int, DataRetentionPolicy>
     */
    public function getRetentionPolicies(int $perPage = 10): LengthAwarePaginator
    {
        return DataRetentionPolicy::with('creator')->paginate($perPage);
    }

    /**
     * @return array<string, mixed>
     */
    public function getRetentionPolicyDetail(string $id): array
    {
        $policy = DataRetentionPolicy::findOrFail($id);

        return [
            'id' => $policy->id,
            'name' => $policy->name,
            'description' => $policy->description,
            'configuration' => $policy->getConfigurationJson(),
            'statistics' => [
                'last_execution' => $policy->last_execution_at?->toIso8601String(),
                'rows_affected_last_run' => $policy->rows_affected,
                'last_error' => $policy->last_error,
            ],
            'creator' => $policy->creator?->only(['id', 'email', 'name']),
            'created_at' => $policy->created_at?->toIso8601String(),
            'updated_at' => $policy->updated_at?->toIso8601String(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function executeRetentionPolicy(string $id): array
    {
        $policy = DataRetentionPolicy::findOrFail($id);

        if (!$policy->enabled) {
            throw new \App\Exceptions\BusinessException('Política deshabilitada');
        }

        return $this->retentionExecutionService->execute($policy);
    }

    /**
     * @return array<string, mixed>
     */
    public function getGdprComplianceReport(Carbon $from, Carbon $to): array
    {
        return [
            'period' => [
                'from' => $from->toDateString(),
                'to' => $to->toDateString(),
            ],
            'deletion_requests' => [
                'total' => GdprDeletionRequest::whereBetween('created_at', [$from, $to])->count(),
                'completed' => GdprDeletionRequest::where('status', 'completed')
                    ->whereBetween('completed_at', [$from, $to])
                    ->count(),
                'pending' => GdprDeletionRequest::where('status', 'pending')
                    ->whereBetween('created_at', [$from, $to])
                    ->count(),
                'average_processing_time_days' => $this->getAverageProcessingTime($from, $to),
            ],
            'sensitive_data_access' => [
                'total_accesses' => AuditLog::sensitiveOnly()
                    ->whereBetween('created_at', [$from, $to])
                    ->count(),
                'by_action' => AuditLog::sensitiveOnly()
                    ->whereBetween('created_at', [$from, $to])
                    ->select('action', DB::raw('count(*) as count'))
                    ->groupBy('action')
                    ->pluck('count', 'action'),
            ],
            'data_retention_compliance' => [
                'policies_count' => DataRetentionPolicy::active()->count(),
                'last_executions' => DataRetentionPolicy::whereNotNull('last_execution_at')
                    ->orderByDesc('last_execution_at')
                    ->limit(5)
                    ->get(['name', 'last_execution_at', 'rows_affected']),
            ],
            'user_activity' => [
                'active_users_with_sensitive_access' => AuditLog::sensitiveOnly()
                    ->whereBetween('created_at', [$from, $to])
                    ->select('user_id', 'user_email')
                    ->distinct()
                    ->count(),
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function getAuditSummary(): array
    {
        $thirtyDays = Carbon::now()->subDays(30)->toDateTimeString();

        /** @var object{total_logs: int|string|null, sensitive_changes: int|string|null, last_30_days: int|string|null}|null $stats */
        $stats = AuditLog::query()
            ->selectRaw(
                'COUNT(*) as total_logs, '
                . 'SUM(CASE WHEN involves_sensitive_data = 1 THEN 1 ELSE 0 END) as sensitive_changes, '
                . 'SUM(CASE WHEN created_at >= ? THEN 1 ELSE 0 END) as last_30_days',
                [$thirtyDays]
            )
            ->first();

        return [
            'total_logs' => (int) ($stats->total_logs ?? 0),
            'sensitive_changes' => (int) ($stats->sensitive_changes ?? 0),
            'last_30_days' => (int) ($stats->last_30_days ?? 0),
            'by_action' => AuditLog::select('action', DB::raw('count(*) as count'))
                ->groupBy('action')
                ->pluck('count', 'action'),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function getGdprSummary(): array
    {
        /** @var object{total_requests: int|string|null, pending: int|string|null, approved: int|string|null, completed: int|string|null, failed: int|string|null}|null $stats */
        $stats = GdprDeletionRequest::query()
            ->selectRaw(
                'COUNT(*) as total_requests, '
                . "SUM(CASE WHEN status = 'pending' THEN 1 ELSE 0 END) as pending, "
                . "SUM(CASE WHEN status = 'approved' THEN 1 ELSE 0 END) as approved, "
                . "SUM(CASE WHEN status = 'completed' THEN 1 ELSE 0 END) as completed, "
                . "SUM(CASE WHEN status = 'failed' THEN 1 ELSE 0 END) as failed"
            )
            ->first();

        return [
            'total_requests' => (int) ($stats->total_requests ?? 0),
            'pending' => (int) ($stats->pending ?? 0),
            'approved' => (int) ($stats->approved ?? 0),
            'completed' => (int) ($stats->completed ?? 0),
            'failed' => (int) ($stats->failed ?? 0),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function getRetentionSummary(): array
    {
        /** @var object{total_policies: int|string|null, active_policies: int|string|null, auto_execute_policies: int|string|null, policies_with_errors: int|string|null}|null $stats */
        $stats = DataRetentionPolicy::query()
            ->selectRaw(
                'COUNT(*) as total_policies, '
                . 'SUM(CASE WHEN enabled = 1 THEN 1 ELSE 0 END) as active_policies, '
                . 'SUM(CASE WHEN enabled = 1 AND auto_execute = 1 THEN 1 ELSE 0 END) as auto_execute_policies, '
                . 'SUM(CASE WHEN last_error IS NOT NULL THEN 1 ELSE 0 END) as policies_with_errors'
            )
            ->first();

        return [
            'total_policies' => (int) ($stats->total_policies ?? 0),
            'active_policies' => (int) ($stats->active_policies ?? 0),
            'auto_execute_policies' => (int) ($stats->auto_execute_policies ?? 0),
            'policies_with_errors' => (int) ($stats->policies_with_errors ?? 0),
        ];
    }

    /**
     * @param array<string, mixed> $auditSummary
     * @param array<string, mixed> $gdprSummary
     * @param array<string, mixed> $retentionSummary
     * @return array<string, mixed>
     */
    private function getDataProtectionStatus(
        array $auditSummary = [],
        array $gdprSummary = [],
        array $retentionSummary = []
    ): array {
        return [
            'timestamp' => Carbon::now()->toIso8601String(),
            'audit_logs_active' => ((int) ($auditSummary['total_logs'] ?? 0)) > 0,
            'gdpr_ready' => ((int) ($gdprSummary['total_requests'] ?? 0)) > 0,
            'retention_policies_active' => ((int) ($retentionSummary['active_policies'] ?? 0)) > 0,
            'encryption_status' => 'configured',
        ];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function getRecentSensitiveChanges(int $limit = 10): array
    {
        return AuditLog::sensitiveOnly()
            ->recent()
            ->limit($limit)
            ->get()
            ->map(fn ($log) => [
                'id' => $log->id,
                'summary' => $log->getSummary(),
                'user' => $log->user_email,
                'timestamp' => $log->created_at?->toIso8601String(),
            ])
            ->toArray();
    }

    private function getAverageProcessingTime(Carbon $from, Carbon $to): string
    {
        $totalDays = 0;
        $count = 0;

        GdprDeletionRequest::where('status', 'completed')
            ->whereBetween('completed_at', [$from, $to])
            ->select(['id', 'created_at', 'completed_at'])
            ->orderBy('id')
            ->chunkById(500, static function ($requests) use (&$totalDays, &$count): void {
                foreach ($requests as $request) {
                    $count++;
                    if ($request->created_at === null || $request->completed_at === null) {
                        continue;
                    }
                    $totalDays += abs($request->created_at->diffInDays($request->completed_at));
                }
            });

        if ($count === 0) {
            return 'N/A';
        }

        $average = intval($totalDays / $count);

        return "{$average} días";
    }

    /**
     * Registra en auditoría la ejecución manual de una política de retención.
     */
    public function logManualRetentionExecution(
        string $policyId,
        ?\App\Models\Usuario $user,
        ?string $ipAddress
    ): void {
        $audit = new AuditLog();
        $audit->fill([
            'user_id' => $user !== null ? $user->id : null,
            'user_email' => $user !== null ? $user->email : null,
            'user_name' => $user !== null ? ($user->nombre ?? $user->email) : null,
            'auditable_type' => DataRetentionPolicy::class,
            'auditable_id' => $policyId,
            'action' => 'updated',
            'new_values' => ['last_execution_at' => Carbon::now()],
            'ip_address' => $ipAddress,
            'request_method' => 'POST',
            'request_path' => "api/compliance/retention-policies/{$policyId}/execute",
            'change_reason' => 'Política de retención ejecutada manualmente por ' . ($user !== null ? $user->email : 'sistema'),
        ]);
        if ($user !== null && \App\Support\Database\SchemaColumnCache::hasColumn('audit_logs', 'empresa_id')) {
            $audit->setAttribute('empresa_id', $user->empresa_id);
        }
        $audit->save();
    }
}
