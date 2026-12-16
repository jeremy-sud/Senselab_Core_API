<?php

declare(strict_types=1);

namespace App\Models;

use App\Exceptions\BusinessException;
use App\Support\Compliance\StatutoryRetentionRegistry;
use App\Traits\BelongsToTenant;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

/**
 * Modelo DataRetentionPolicy - Políticas de Retención de Datos (FASE 54 — DOM-16 / SEC-18).
 *
 * - Aislado por tenant mediante BelongsToTenant (`empresa_id` excluido de `$fillable`).
 * - Protegido por StatutoryRetentionRegistry (Legal Hold CNPT Costa Rica 5–10 años; prohíbe `hard_delete` fiscal).
 * - Lista blanca estática de tablas, columnas y operadores SQL (cierra SQLi).
 * - Anonimización por fila con entropía CSPRNG (`bin2hex(random_bytes(8))`) y archivado cifrado real.
 *
 * @package App\Models
 */
class DataRetentionPolicy extends Model
{
    /** @use HasFactory<\Database\Factories\DataRetentionPolicyFactory> */
    use HasFactory;
    use BelongsToTenant;

    protected $table = 'data_retention_policies';

    /**
     * Operadores SQL estrictamente permitidos para condiciones de retención.
     *
     * @var list<string>
     */
    public const array ALLOWED_OPERATORS = [
        '=',
        '!=',
        '<',
        '>',
        '<=',
        '>=',
        '<>',
        'like',
        'not like',
        'is null',
        'is not null',
    ];

    protected $fillable = [
        'name',
        'description',
        'table_name',
        'columns',
        'conditions',
        'retention_days',
        'retention_period',
        'action_on_expiry',
        'archive_location',
        'anonymize_columns',
        'anonymize_strategy',
        'enabled',
        'auto_execute',
        'cron_expression',
        'last_execution_at',
        'rows_affected',
        'last_error',
        'metadata',
        'created_by',
    ];

    protected $casts = [
        'columns' => 'array',
        'conditions' => 'array',
        'anonymize_columns' => 'array',
        'metadata' => 'array',
        'enabled' => 'boolean',
        'auto_execute' => 'boolean',
        'last_execution_at' => 'datetime',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
    ];

    protected static function booted(): void
    {
        static::saving(static function (self $policy): void {
            $policy->validatePolicyRules();
        });
    }

    // ════════════════════════════════════════════════════════════════
    // RELACIONES
    // ════════════════════════════════════════════════════════════════

    /**
     * @return \Illuminate\Database\Eloquent\Relations\BelongsTo<\App\Models\Empresa, $this>
     */
    public function empresa(): BelongsTo
    {
        return $this->belongsTo(Empresa::class, 'empresa_id');
    }

    /**
     * @return \Illuminate\Database\Eloquent\Relations\BelongsTo<\App\Models\Usuario, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'created_by');
    }

    // ════════════════════════════════════════════════════════════════
    // SCOPES
    // ════════════════════════════════════════════════════════════════

    /**
     * @param \Illuminate\Database\Eloquent\Builder<static> $query
     * @return \Illuminate\Database\Eloquent\Builder<static>
     */
    public function scopeActive(Builder $query): Builder
    {
        return $query->where('enabled', true);
    }

    /**
     * @param \Illuminate\Database\Eloquent\Builder<static> $query
     * @return \Illuminate\Database\Eloquent\Builder<static>
     */
    public function scopeAutoExecute(Builder $query): Builder
    {
        return $query->where('auto_execute', true)
            ->where('enabled', true);
    }

    /**
     * @param \Illuminate\Database\Eloquent\Builder<static> $query
     * @return \Illuminate\Database\Eloquent\Builder<static>
     */
    public function scopeForTable(Builder $query, string $table): Builder
    {
        return $query->where('table_name', $table);
    }

    /**
     * @param \Illuminate\Database\Eloquent\Builder<static> $query
     * @return \Illuminate\Database\Eloquent\Builder<static>
     */
    public function scopeNeverExecuted(Builder $query): Builder
    {
        return $query->whereNull('last_execution_at');
    }

    /**
     * @param \Illuminate\Database\Eloquent\Builder<static> $query
     * @return \Illuminate\Database\Eloquent\Builder<static>
     */
    public function scopeWithErrors(Builder $query): Builder
    {
        return $query->whereNotNull('last_error');
    }

    // ════════════════════════════════════════════════════════════════
    // VALIDACIÓN DE SEGURIDAD Y LEGAL HOLD CNPT
    // ════════════════════════════════════════════════════════════════

    /**
     * Valida lista blanca de tabla, piso CNPT (1,826 días / no hard_delete),
     * identificadores de columna y operadores permitidos (cierra SQLi).
     *
     * @throws BusinessException
     */
    public function validatePolicyRules(): void
    {
        StatutoryRetentionRegistry::assertPolicyAllowed(
            (string) $this->table_name,
            (int) $this->retention_days,
            (string) $this->action_on_expiry
        );

        if (is_array($this->conditions)) {
            foreach ($this->conditions as $condition) {
                if (!is_array($condition)) {
                    throw BusinessException::withCode('Condición de retención mal formada.', 'INVALID_RETENTION_CONDITION', 422);
                }

                $field = is_string($condition['field'] ?? null) ? trim($condition['field']) : '';
                if (!$this->isSafeIdentifier($field)) {
                    throw BusinessException::withCode(
                        "Nombre de columna inválido en condición de retención: '{$field}'.",
                        'INVALID_RETENTION_COLUMN',
                        422
                    );
                }

                $operator = strtolower(trim((string) ($condition['operator'] ?? '=')));
                if (!in_array($operator, self::ALLOWED_OPERATORS, true)) {
                    throw BusinessException::withCode(
                        "Operador SQL no permitido en política de retención: '{$operator}'.",
                        'INVALID_RETENTION_OPERATOR',
                        422
                    );
                }
            }
        }

        if (is_array($this->anonymize_columns)) {
            foreach ($this->anonymize_columns as $column) {
                if (!is_string($column) || !$this->isSafeIdentifier($column)) {
                    throw BusinessException::withCode(
                        'Columna de anonimización inválida en política de retención.',
                        'INVALID_ANONYMIZE_COLUMN',
                        422
                    );
                }
            }
        }
    }

    // ════════════════════════════════════════════════════════════════
    // MÉTODOS DE NEGOCIO
    // ════════════════════════════════════════════════════════════════

    public function getAffectedRecordsCount(): int
    {
        try {
            return $this->buildScopedQuery()->count();
        } catch (\Throwable) {
            return 0;
        }
    }

    /**
     * Ejecutar política de retención respetando estrictamente Legal Hold CNPT y lista blanca SQL.
     *
     * @return array<string, mixed>
     */
    public function execute(): array
    {
        if (!$this->enabled) {
            return ['success' => false, 'message' => 'Política deshabilitada'];
        }

        // Defensa en profundidad: revalidar CNPT + whitelist antes de ejecutar cualquier DML
        $this->validatePolicyRules();

        try {
            $affectedCount = $this->getAffectedRecordsCount();

            if ($affectedCount === 0) {
                $this->recordSuccessfulExecution(0);

                return ['success' => true, 'affected' => 0, 'message' => 'Sin registros que procesar'];
            }

            switch ($this->action_on_expiry) {
                case 'hard_delete':
                    $result = $this->executeHardDelete();
                    break;
                case 'soft_delete':
                    $result = $this->executeSoftDelete();
                    break;
                case 'archive':
                    $result = $this->executeArchive();
                    break;
                case 'anonymize':
                    $result = $this->executeAnonymize();
                    break;
                default:
                    $result = ['success' => false, 'error' => 'Acción desconocida'];
                    break;
            }

            if (!empty($result['success'])) {
                $this->recordSuccessfulExecution((int) ($result['affected'] ?? $affectedCount));
            } else {
                $this->recordFailedExecution((string) ($result['error'] ?? 'Error desconocido'));
            }

            return $result;
        } catch (BusinessException $e) {
            $this->recordFailedExecution($e->getMessage());
            throw $e;
        } catch (\Throwable $e) {
            $this->recordFailedExecution($e->getMessage());

            return ['success' => false, 'error' => $e->getMessage()];
        }
    }

    /**
     * @return array<string, mixed>
     */
    protected function executeHardDelete(): array
    {
        // Doble barrera CNPT: jamás ejecutar hard_delete sobre tablas fiscales/auditoría
        StatutoryRetentionRegistry::assertPolicyAllowed(
            (string) $this->table_name,
            (int) $this->retention_days,
            'hard_delete'
        );

        $deleted = 0;
        $hasId = Schema::hasColumn($this->table_name, 'id');

        if ($hasId) {
            do {
                $ids = $this->buildScopedQuery()
                    ->orderBy('id')
                    ->limit(1000)
                    ->pluck('id')
                    ->all();

                if ($ids === []) {
                    break;
                }

                $deleted += DB::table($this->table_name)->whereIn('id', $ids)->delete();
            } while (count($ids) === 1000);
        } else {
            $deleted = $this->buildScopedQuery()->delete();
        }

        return [
            'success' => true,
            'action' => 'hard_delete',
            'affected' => $deleted,
            'message' => "Eliminados {$deleted} registros de {$this->table_name}",
        ];
    }

    /**
     * @return array<string, mixed>
     */
    protected function executeSoftDelete(): array
    {
        $query = $this->buildScopedQuery();

        if (Schema::hasColumn($this->table_name, 'deleted_at')) {
            $affected = $query->whereNull('deleted_at')->update(['deleted_at' => Carbon::now()]);
        } elseif (Schema::hasColumn($this->table_name, 'eliminado')) {
            $updates = ['eliminado' => true];
            if (Schema::hasColumn($this->table_name, 'activo')) {
                $updates['activo'] = false;
            }
            $affected = $query->where('eliminado', false)->update($updates);
        } else {
            return ['success' => false, 'error' => "La tabla {$this->table_name} no soporta soft_delete"];
        }

        return [
            'success' => true,
            'action' => 'soft_delete',
            'affected' => $affected,
            'message' => "Soft-deleted {$affected} registros de {$this->table_name}",
        ];
    }

    /**
     * Archivado cifrado real en disco privado (Regla 4 — Zero Placeholders).
     *
     * @return array<string, mixed>
     */
    protected function executeArchive(): array
    {
        $query = $this->buildScopedQuery();
        if (Schema::hasColumn($this->table_name, 'is_archived')) {
            $query->where('is_archived', false);
        }

        $rows = $query->limit(5000)->get();
        if ($rows->isEmpty()) {
            return [
                'success' => true,
                'action' => 'archive',
                'affected' => 0,
                'message' => 'Sin registros pendientes de archivado',
            ];
        }

        $empresaSegment = $this->empresa_id !== null ? 'empresa_' . (int) $this->empresa_id : 'global';
        $safeSubdir = $this->sanitizeArchiveSubdir($this->archive_location);
        $timestamp = Carbon::now()->format('Ymd_His');
        $nonce = bin2hex(random_bytes(4));
        $relativePath = trim("archives/retention/{$safeSubdir}/{$empresaSegment}/{$this->table_name}_{$timestamp}_{$nonce}.json.enc", '/');

        $payload = json_encode([
            'policy_id' => $this->id,
            'policy_name' => $this->name,
            'empresa_id' => $this->empresa_id,
            'table_name' => $this->table_name,
            'archived_at' => Carbon::now()->toIso8601String(),
            'record_count' => $rows->count(),
            'records' => $rows->all(),
        ], JSON_THROW_ON_ERROR);

        $diskName = config('filesystems.disks.private') !== null ? 'private' : 'local';
        Storage::disk($diskName)->put($relativePath, Crypt::encryptString($payload));

        $ids = $rows->pluck('id')->filter()->all();
        if ($ids !== [] && Schema::hasColumn($this->table_name, 'is_archived')) {
            $archiveUpdate = ['is_archived' => true];
            if (Schema::hasColumn($this->table_name, 'archived_at')) {
                $archiveUpdate['archived_at'] = Carbon::now();
            }
            DB::table($this->table_name)->whereIn('id', $ids)->update($archiveUpdate);
        }

        return [
            'success' => true,
            'action' => 'archive',
            'affected' => $rows->count(),
            'archive_disk' => $diskName,
            'archive_path' => $relativePath,
            'message' => "Archivados y cifrados {$rows->count()} registros de {$this->table_name} en {$relativePath}",
        ];
    }

    /**
     * Anonimización CSPRNG por fila (sin MD5 determinístico ni DB::raw inseguro).
     *
     * @return array<string, mixed>
     */
    protected function executeAnonymize(): array
    {
        if (!is_array($this->anonymize_columns) || $this->anonymize_columns === []) {
            return ['success' => false, 'error' => 'Sin columnas de anonimización configuradas'];
        }

        $validColumns = [];
        foreach ($this->anonymize_columns as $column) {
            if (!is_string($column) || !$this->isSafeIdentifier($column) || !Schema::hasColumn($this->table_name, $column)) {
                throw BusinessException::withCode(
                    "Columna de anonimización no existe o no es válida en {$this->table_name}.",
                    'INVALID_ANONYMIZE_COLUMN',
                    422
                );
            }
            $validColumns[] = $column;
        }

        $affected = 0;

        $this->buildScopedQuery()
            ->select(['id'])
            ->orderBy('id')
            ->chunkById(200, function ($rows) use ($validColumns, &$affected): void {
                foreach ($rows as $row) {
                    $updates = [];
                    foreach ($validColumns as $column) {
                        $token = bin2hex(random_bytes(8));
                        $updates[$column] = str_contains(strtolower($column), 'email')
                            ? "anon_{$token}@redacted.local"
                            : "anon_{$token}";
                    }

                    $affected += DB::table($this->table_name)
                        ->where('id', $row->id)
                        ->update($updates);
                }
            });

        return [
            'success' => true,
            'action' => 'anonymize',
            'affected' => $affected,
            'message' => "Anonimizados {$affected} registros de {$this->table_name} con seudónimos CSPRNG",
        ];
    }

    /**
     * Construye la consulta validada (allowlist de tabla/columnas/operadores + tenant scope + corte de fecha).
     *
     * @throws BusinessException
     */
    protected function buildScopedQuery(): QueryBuilder
    {
        $table = strtolower(trim((string) $this->table_name));
        if (!StatutoryRetentionRegistry::isAllowedPolicyTable($table) || !Schema::hasTable($table)) {
            throw BusinessException::withCode(
                "Tabla '{$table}' no permitida o inexistente para política de retención.",
                'RETENTION_TABLE_NOT_ALLOWED',
                422
            );
        }

        $query = DB::table($table);

        // Aislamiento multi-inquilino obligatorio si la tabla posee empresa_id
        if ($this->empresa_id !== null && Schema::hasColumn($table, 'empresa_id')) {
            $query->where('empresa_id', (int) $this->empresa_id);
        }

        if (is_array($this->conditions)) {
            foreach ($this->conditions as $condition) {
                if (!is_array($condition)) {
                    throw BusinessException::withCode('Condición de retención inválida.', 'INVALID_RETENTION_CONDITION', 422);
                }

                $field = is_string($condition['field'] ?? null) ? trim($condition['field']) : '';
                if (!$this->isSafeIdentifier($field) || !Schema::hasColumn($table, $field)) {
                    throw BusinessException::withCode(
                        "Columna '{$field}' inválida o inexistente en tabla '{$table}'.",
                        'INVALID_RETENTION_COLUMN',
                        422
                    );
                }

                $operator = strtolower(trim((string) ($condition['operator'] ?? '=')));
                if (!in_array($operator, self::ALLOWED_OPERATORS, true)) {
                    throw BusinessException::withCode(
                        "Operador SQL no permitido: '{$operator}'.",
                        'INVALID_RETENTION_OPERATOR',
                        422
                    );
                }

                if ($operator === 'is null') {
                    $query->whereNull($field);
                } elseif ($operator === 'is not null') {
                    $query->whereNotNull($field);
                } else {
                    $query->where($field, $operator, $condition['value'] ?? null);
                }
            }
        }

        $dateColumn = $this->resolveDateColumn($table);
        if ($dateColumn !== null) {
            $retentionCutoff = Carbon::now()->subDays((int) $this->retention_days);
            $query->where($dateColumn, '<=', $retentionCutoff);
        }

        return $query;
    }

    private function resolveDateColumn(string $table): ?string
    {
        foreach (['created_at', 'creado_en', 'fecha_hora', 'fecha_emision'] as $candidate) {
            if (Schema::hasColumn($table, $candidate)) {
                return $candidate;
            }
        }

        return null;
    }

    private function isSafeIdentifier(string $identifier): bool
    {
        return $identifier !== '' && preg_match('/^[a-zA-Z_][a-zA-Z0-9_]*$/', $identifier) === 1;
    }

    private function sanitizeArchiveSubdir(?string $location): string
    {
        if (!is_string($location) || trim($location) === '') {
            return 'default';
        }

        $sanitized = preg_replace('/[^a-zA-Z0-9_-]/', '_', basename(trim($location)));

        return is_string($sanitized) && $sanitized !== '' ? $sanitized : 'default';
    }

    protected function recordSuccessfulExecution(int $affectedRows): void
    {
        $this->update([
            'last_execution_at' => Carbon::now(),
            'rows_affected' => $affectedRows,
            'last_error' => null,
        ]);

        Log::info("Política de retención '{$this->name}' ejecutada: {$affectedRows} registros procesados");
    }

    protected function recordFailedExecution(string $error): void
    {
        $this->update([
            'last_execution_at' => Carbon::now(),
            'last_error' => $error,
        ]);

        Log::error("Política de retención '{$this->name}' falló: {$error}");
    }

    /**
     * @return array<string, mixed>
     */
    public function getConfigurationJson(): array
    {
        return [
            'name' => $this->name,
            'table' => $this->table_name,
            'statutory_legal_hold' => StatutoryRetentionRegistry::isStatutoryTable((string) $this->table_name),
            'min_statutory_days' => StatutoryRetentionRegistry::minRetentionDays((string) $this->table_name),
            'retention' => [
                'days' => $this->retention_days,
                'period' => $this->retention_period,
            ],
            'action' => [
                'type' => $this->action_on_expiry,
                'archive_location' => $this->archive_location,
                'anonymize_columns' => $this->anonymize_columns,
            ],
            'execution' => [
                'auto' => $this->auto_execute,
                'cron' => $this->cron_expression,
                'last_run' => $this->last_execution_at?->toIso8601String(),
                'last_rows' => $this->rows_affected,
            ],
        ];
    }
}
