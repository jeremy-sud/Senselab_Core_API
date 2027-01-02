<?php

declare(strict_types=1);

namespace App\Services\Compliance;

use App\Models\AuditLog;
use App\Support\Database\SchemaColumnCache;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Servicio de Cadena Criptográfica Tamper-Evident para `audit_logs` (FASE 70.2 — CNPT Costa Rica).
 *
 * Encadena secuencialmente cada entrada de auditoría por inquilino (`empresa_id`) mediante
 * `tenant_seq`, `previous_hash` y `entry_hash = HMAC-SHA256(canonical_payload, derived_key)`
 * permitiendo detectar determinísticamente alteraciones, borrados o reordenamientos.
 */
class AuditHashChainService
{
    public const GENESIS_HASH = '0000000000000000000000000000000000000000000000000000000000000000';

    public const ALGORITHM = 'hmac-sha256';

    /**
     * Sella un AuditLog antes de persistirlo asignando `tenant_seq`, `previous_hash` y `entry_hash`.
     */
    public function sealBeforeCreate(AuditLog $auditLog): void
    {
        if (
            ! SchemaColumnCache::hasColumn('audit_logs', 'entry_hash')
            || ! SchemaColumnCache::hasColumn('audit_logs', 'tenant_seq')
        ) {
            return;
        }

        // Normalizar created_at a precisión de segundos en UTC para paridad exacta SQLite / MySQL / PG
        $createdAt = $auditLog->getAttribute('created_at');
        $normalizedCreatedAt = $createdAt !== null
            ? Carbon::parse($createdAt)->utc()->startOfSecond()
            : Carbon::now()->utc()->startOfSecond();
        $auditLog->setAttribute('created_at', $normalizedCreatedAt);

        $empresaId = $this->normalizeNullableInt($auditLog->getAttribute('empresa_id'));

        $query = DB::table('audit_logs')
            ->whereNotNull('tenant_seq')
            ->whereNotNull('entry_hash');

        if ($empresaId === null) {
            $query->whereNull('empresa_id');
        } else {
            $query->where('empresa_id', $empresaId);
        }

        /** @var object{tenant_seq: int|string, entry_hash: string}|null $last */
        $last = $query->orderByDesc('tenant_seq')
            ->orderByDesc('id')
            ->lockForUpdate()
            ->first(['tenant_seq', 'entry_hash']);

        $nextSeq = $last !== null ? ((int) $last->tenant_seq) + 1 : 1;
        $previousHash = $last !== null ? (string) $last->entry_hash : self::GENESIS_HASH;

        $auditLog->setAttribute('tenant_seq', $nextSeq);
        $auditLog->setAttribute('previous_hash', $previousHash);
        $auditLog->setAttribute('hash_algorithm', self::ALGORITHM);
        $auditLog->setAttribute('entry_hash', $this->computeEntryHash([
            'empresa_id' => $empresaId,
            'tenant_seq' => $nextSeq,
            'previous_hash' => $previousHash,
            'action' => (string) ($auditLog->getAttribute('action') ?? ''),
            'auditable_type' => (string) ($auditLog->getAttribute('auditable_type') ?? ''),
            'auditable_id' => (string) ($auditLog->getAttribute('auditable_id') ?? ''),
            'user_id' => $this->normalizeNullableInt($auditLog->getAttribute('user_id')),
            'user_email' => $this->normalizeNullableString($auditLog->getAttribute('user_email')),
            'old_values' => $auditLog->getAttribute('old_values'),
            'new_values' => $auditLog->getAttribute('new_values'),
            'ip_address' => $this->normalizeNullableString($auditLog->getAttribute('ip_address')),
            'change_reason' => $this->normalizeNullableString($auditLog->getAttribute('change_reason')),
            'created_at' => $normalizedCreatedAt->format('Y-m-d\TH:i:s\Z'),
        ]));
    }

    /**
     * Verificar criptográficamente la cadena completa (o la de un inquilino específico).
     *
     * @return array{
     *     valid: bool,
     *     algorithm: string,
     *     total_checked: int,
     *     tenants_checked: int,
     *     violations_count: int,
     *     violations: list<array{
     *         audit_id: int,
     *         empresa_id: int|null,
     *         tenant_seq: int|null,
     *         type: string,
     *         message: string
     *     }>,
     *     tenants: array<int|string, array{checked: int, valid: bool, head_seq: int, head_hash: string|null, violations: int}>
     * }
     */
    public function verifyChain(?int $empresaId = null): array
    {
        $partitions = $this->resolvePartitions($empresaId);

        $totalChecked = 0;
        $violations = [];
        $tenantsSummary = [];

        foreach ($partitions as $partitionEmpresaId) {
            $label = $partitionEmpresaId === null ? 'global' : (string) $partitionEmpresaId;
            $expectedSeq = 1;
            $expectedPrevHash = self::GENESIS_HASH;
            $checked = 0;
            $headSeq = 0;
            $headHash = null;
            $tenantViolations = 0;

            $query = DB::table('audit_logs')->select([
                'id',
                'empresa_id',
                'tenant_seq',
                'previous_hash',
                'entry_hash',
                'action',
                'auditable_type',
                'auditable_id',
                'user_id',
                'user_email',
                'old_values',
                'new_values',
                'ip_address',
                'change_reason',
                'created_at',
            ]);

            if ($partitionEmpresaId === null) {
                $query->whereNull('empresa_id');
            } else {
                $query->where('empresa_id', $partitionEmpresaId);
            }

            $rows = $query
                ->orderByRaw('CASE WHEN tenant_seq IS NULL THEN 1 ELSE 0 END ASC')
                ->orderBy('tenant_seq')
                ->orderBy('id')
                ->cursor();

            foreach ($rows as $row) {
                $checked++;
                $totalChecked++;
                $auditId = (int) $row->id;
                $seq = $row->tenant_seq !== null ? (int) $row->tenant_seq : null;
                $prevHash = is_string($row->previous_hash) ? $row->previous_hash : null;
                $entryHash = is_string($row->entry_hash) ? $row->entry_hash : null;

                if ($seq === null || $entryHash === null || $prevHash === null) {
                    $tenantViolations++;
                    $violations[] = [
                        'audit_id' => $auditId,
                        'empresa_id' => $partitionEmpresaId,
                        'tenant_seq' => $seq,
                        'type' => 'UNSEALED_ENTRY',
                        'message' => "Registro audit_logs #{$auditId} no posee sello criptográfico completo (ejecute --backfill si es legado).",
                    ];
                    continue;
                }

                if ($seq !== $expectedSeq) {
                    $tenantViolations++;
                    $violations[] = [
                        'audit_id' => $auditId,
                        'empresa_id' => $partitionEmpresaId,
                        'tenant_seq' => $seq,
                        'type' => 'SEQUENCE_GAP',
                        'message' => "Brecha de secuencia en audit_logs #{$auditId}: esperado tenant_seq={$expectedSeq}, encontrado {$seq}.",
                    ];
                }

                if (! hash_equals($expectedPrevHash, $prevHash)) {
                    $tenantViolations++;
                    $violations[] = [
                        'audit_id' => $auditId,
                        'empresa_id' => $partitionEmpresaId,
                        'tenant_seq' => $seq,
                        'type' => 'BROKEN_LINK',
                        'message' => "Enlace roto en audit_logs #{$auditId} (tenant_seq={$seq}): previous_hash no coincide con la entrada anterior.",
                    ];
                }

                $computedHash = $this->computeEntryHash([
                    'empresa_id' => $partitionEmpresaId,
                    'tenant_seq' => $seq,
                    'previous_hash' => $prevHash,
                    'action' => (string) ($row->action ?? ''),
                    'auditable_type' => (string) ($row->auditable_type ?? ''),
                    'auditable_id' => (string) ($row->auditable_id ?? ''),
                    'user_id' => $this->normalizeNullableInt($row->user_id),
                    'user_email' => $this->normalizeNullableString($row->user_email),
                    'old_values' => $row->old_values,
                    'new_values' => $row->new_values,
                    'ip_address' => $this->normalizeNullableString($row->ip_address),
                    'change_reason' => $this->normalizeNullableString($row->change_reason),
                    'created_at' => $row->created_at !== null
                        ? Carbon::parse((string) $row->created_at)->utc()->format('Y-m-d\TH:i:s\Z')
                        : '',
                ]);

                if (! hash_equals($computedHash, $entryHash)) {
                    $tenantViolations++;
                    $violations[] = [
                        'audit_id' => $auditId,
                        'empresa_id' => $partitionEmpresaId,
                        'tenant_seq' => $seq,
                        'type' => 'HASH_MISMATCH',
                        'message' => "Manipulación detectada en audit_logs #{$auditId} (tenant_seq={$seq}): entry_hash no coincide con el contenido almacenado.",
                    ];
                }

                $expectedSeq = $seq + 1;
                $expectedPrevHash = $entryHash;
                $headSeq = $seq;
                $headHash = $entryHash;
            }

            $tenantsSummary[$label] = [
                'checked' => $checked,
                'valid' => $tenantViolations === 0,
                'head_seq' => $headSeq,
                'head_hash' => $headHash,
                'violations' => $tenantViolations,
            ];
        }

        return [
            'valid' => $violations === [],
            'algorithm' => self::ALGORITHM,
            'total_checked' => $totalChecked,
            'tenants_checked' => count($partitions),
            'violations_count' => count($violations),
            'violations' => $violations,
            'tenants' => $tenantsSummary,
        ];
    }

    /**
     * Sella cronológicamente entradas legadas de `audit_logs` previas a FASE 70 sin `entry_hash`.
     *
     * @return array{sealed: int, tenants: int}
     */
    public function backfillUnsealed(?int $empresaId = null): array
    {
        $partitions = $this->resolvePartitions($empresaId);
        $sealed = 0;

        foreach ($partitions as $partitionEmpresaId) {
            DB::transaction(function () use ($partitionEmpresaId, &$sealed): void {
                $headQuery = DB::table('audit_logs')
                    ->whereNotNull('tenant_seq')
                    ->whereNotNull('entry_hash');

                if ($partitionEmpresaId === null) {
                    $headQuery->whereNull('empresa_id');
                } else {
                    $headQuery->where('empresa_id', $partitionEmpresaId);
                }

                /** @var object{tenant_seq: int|string, entry_hash: string}|null $head */
                $head = $headQuery->orderByDesc('tenant_seq')
                    ->orderByDesc('id')
                    ->lockForUpdate()
                    ->first(['tenant_seq', 'entry_hash']);

                $nextSeq = $head !== null ? ((int) $head->tenant_seq) + 1 : 1;
                $prevHash = $head !== null ? (string) $head->entry_hash : self::GENESIS_HASH;

                $unsealedQuery = DB::table('audit_logs')
                    ->where(static function ($q): void {
                        $q->whereNull('entry_hash')->orWhereNull('tenant_seq');
                    });

                if ($partitionEmpresaId === null) {
                    $unsealedQuery->whereNull('empresa_id');
                } else {
                    $unsealedQuery->where('empresa_id', $partitionEmpresaId);
                }

                $rows = $unsealedQuery->orderBy('id')->get([
                    'id',
                    'empresa_id',
                    'action',
                    'auditable_type',
                    'auditable_id',
                    'user_id',
                    'user_email',
                    'old_values',
                    'new_values',
                    'ip_address',
                    'change_reason',
                    'created_at',
                ]);

                foreach ($rows as $row) {
                    $entryHash = $this->computeEntryHash([
                        'empresa_id' => $partitionEmpresaId,
                        'tenant_seq' => $nextSeq,
                        'previous_hash' => $prevHash,
                        'action' => (string) ($row->action ?? ''),
                        'auditable_type' => (string) ($row->auditable_type ?? ''),
                        'auditable_id' => (string) ($row->auditable_id ?? ''),
                        'user_id' => $this->normalizeNullableInt($row->user_id),
                        'user_email' => $this->normalizeNullableString($row->user_email),
                        'old_values' => $row->old_values,
                        'new_values' => $row->new_values,
                        'ip_address' => $this->normalizeNullableString($row->ip_address),
                        'change_reason' => $this->normalizeNullableString($row->change_reason),
                        'created_at' => $row->created_at !== null
                            ? Carbon::parse((string) $row->created_at)->utc()->format('Y-m-d\TH:i:s\Z')
                            : '',
                    ]);

                    DB::table('audit_logs')
                        ->where('id', $row->id)
                        ->update([
                            'tenant_seq' => $nextSeq,
                            'previous_hash' => $prevHash,
                            'entry_hash' => $entryHash,
                            'hash_algorithm' => self::ALGORITHM,
                        ]);

                    $prevHash = $entryHash;
                    $nextSeq++;
                    $sealed++;
                }
            });
        }

        return [
            'sealed' => $sealed,
            'tenants' => count($partitions),
        ];
    }

    /**
     * Calcular el HMAC-SHA256 determinista de un registro de auditoría.
     *
     * @param  array<string, mixed>  $fields
     */
    public function computeEntryHash(array $fields): string
    {
        $canonicalPayload = [
            'action' => (string) ($fields['action'] ?? ''),
            'auditable_id' => (string) ($fields['auditable_id'] ?? ''),
            'auditable_type' => (string) ($fields['auditable_type'] ?? ''),
            'change_reason' => $fields['change_reason'] ?? null,
            'created_at' => (string) ($fields['created_at'] ?? ''),
            'empresa_id' => $fields['empresa_id'] ?? null,
            'ip_address' => $fields['ip_address'] ?? null,
            'new_values' => $this->normalizeJsonPayload($fields['new_values'] ?? null),
            'old_values' => $this->normalizeJsonPayload($fields['old_values'] ?? null),
            'previous_hash' => (string) ($fields['previous_hash'] ?? self::GENESIS_HASH),
            'tenant_seq' => (int) ($fields['tenant_seq'] ?? 0),
            'user_email' => $fields['user_email'] ?? null,
            'user_id' => $fields['user_id'] ?? null,
        ];

        $encoded = json_encode($canonicalPayload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if (! is_string($encoded)) {
            throw new RuntimeException('No se pudo serializar el payload canónico de audit_logs.');
        }

        return hash_hmac('sha256', $encoded, $this->resolveSigningKey());
    }

    /**
     * Derivar la clave criptográfica HMAC con separación de dominio.
     */
    private function resolveSigningKey(): string
    {
        $configured = config('audit.integrity.hmac_key');
        $baseSecret = is_string($configured) && trim($configured) !== ''
            ? trim($configured)
            : (string) config('app.key', '');

        if ($baseSecret === '') {
            throw new RuntimeException('No hay clave disponible (AUDIT_CHAIN_HMAC_KEY o APP_KEY) para sellar audit_logs.');
        }

        return hash_hmac('sha256', 'senselab-audit-chain-v1', $baseSecret, true);
    }

    /**
     * @return list<int|null>
     */
    private function resolvePartitions(?int $empresaId): array
    {
        if ($empresaId !== null) {
            return [$empresaId];
        }

        $distinct = DB::table('audit_logs')
            ->select('empresa_id')
            ->distinct()
            ->orderBy('empresa_id')
            ->pluck('empresa_id')
            ->all();

        $partitions = [];
        foreach ($distinct as $value) {
            $partitions[] = $value === null ? null : (int) $value;
        }

        return $partitions;
    }

    private function normalizeJsonPayload(mixed $value): mixed
    {
        if ($value === null || $value === '') {
            return null;
        }

        if (is_string($value)) {
            $decoded = json_decode($value, true);
            if (json_last_error() === JSON_ERROR_NONE) {
                $value = $decoded;
            }
        }

        if (is_array($value)) {
            return $this->sortRecursive($value);
        }

        return $value;
    }

    /**
     * @param  array<int|string, mixed>  $data
     * @return array<int|string, mixed>
     */
    private function sortRecursive(array $data): array
    {
        if (! array_is_list($data)) {
            ksort($data);
        }

        foreach ($data as $key => $item) {
            if (is_array($item)) {
                $data[$key] = $this->sortRecursive($item);
            }
        }

        return $data;
    }

    private function normalizeNullableInt(mixed $value): ?int
    {
        if ($value === null || $value === '') {
            return null;
        }

        return is_numeric($value) ? (int) $value : null;
    }

    private function normalizeNullableString(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $str = (string) $value;

        return $str === '' ? null : $str;
    }
}
