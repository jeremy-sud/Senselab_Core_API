<?php

declare(strict_types=1);

namespace App\Services\Compliance;

use App\Exceptions\BusinessException;
use App\Models\DataRetentionPolicy;
use App\Support\Compliance\StatutoryRetentionRegistry;
use Carbon\Carbon;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

/**
 * Motor de validación y ejecución de políticas de retención de datos (FASE 61.3 — TD-05).
 *
 * Extraído del modelo DataRetentionPolicy para separar persistencia Eloquent de ejecución DML,
 * preservando Legal Hold CNPT (5–10 años), lista blanca anti-SQLi, anonimización CSPRNG y archivado cifrado.
 */
class DataRetentionExecutionService
{
    /**
     * Valida lista blanca de tabla, piso CNPT (1,826 días / no hard_delete),
     * identificadores de columna y operadores permitidos (cierra SQLi).
     *
     * @throws BusinessException
     */
    public function validatePolicyRules(DataRetentionPolicy $policy): void
    {
        StatutoryRetentionRegistry::assertPolicyAllowed(
            (string) $policy->table_name,
            (int) $policy->retention_days,
            (string) $policy->action_on_expiry
        );

        if (is_array($policy->conditions)) {
            foreach ($policy->conditions as $condition) {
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
                if (!in_array($operator, DataRetentionPolicy::ALLOWED_OPERATORS, true)) {
                    throw BusinessException::withCode(
                        "Operador SQL no permitido en política de retención: '{$operator}'.",
                        'INVALID_RETENTION_OPERATOR',
                        422
                    );
                }
            }
        }

        if (is_array($policy->anonymize_columns)) {
            foreach ($policy->anonymize_columns as $column) {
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

    public function getAffectedRecordsCount(DataRetentionPolicy $policy): int
    {
        try {
            return $this->buildScopedQuery($policy)->count();
        } catch (\Throwable) {
            return 0;
        }
    }

    /**
     * Ejecutar política de retención respetando estrictamente Legal Hold CNPT y lista blanca SQL.
     *
     * @return array<string, mixed>
     */
    public function execute(DataRetentionPolicy $policy): array
    {
        if (!$policy->enabled) {
            return ['success' => false, 'message' => 'Política deshabilitada'];
        }

        $this->validatePolicyRules($policy);

        try {
            $affectedCount = $this->getAffectedRecordsCount($policy);

            if ($affectedCount === 0) {
                $this->recordSuccessfulExecution($policy, 0);

                return ['success' => true, 'affected' => 0, 'message' => 'Sin registros que procesar'];
            }

            switch ($policy->action_on_expiry) {
                case 'hard_delete':
                    $result = $this->executeHardDelete($policy);
                    break;
                case 'soft_delete':
                    $result = $this->executeSoftDelete($policy);
                    break;
                case 'archive':
                    $result = $this->executeArchive($policy);
                    break;
                case 'anonymize':
                    $result = $this->executeAnonymize($policy);
                    break;
                default:
                    $result = ['success' => false, 'error' => 'Acción desconocida'];
                    break;
            }

            if (!empty($result['success'])) {
                $this->recordSuccessfulExecution($policy, (int) ($result['affected'] ?? $affectedCount));
            } else {
                $this->recordFailedExecution($policy, (string) ($result['error'] ?? 'Error desconocido'));
            }

            return $result;
        } catch (BusinessException $e) {
            $this->recordFailedExecution($policy, $e->getMessage());
            throw $e;
        } catch (\Throwable $e) {
            $this->recordFailedExecution($policy, $e->getMessage());

            return ['success' => false, 'error' => $e->getMessage()];
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function executeHardDelete(DataRetentionPolicy $policy): array
    {
        StatutoryRetentionRegistry::assertPolicyAllowed(
            (string) $policy->table_name,
            (int) $policy->retention_days,
            'hard_delete'
        );

        $deleted = 0;
        $hasId = Schema::hasColumn($policy->table_name, 'id');

        if ($hasId) {
            do {
                $ids = $this->buildScopedQuery($policy)
                    ->orderBy('id')
                    ->limit(1000)
                    ->pluck('id')
                    ->all();

                if ($ids === []) {
                    break;
                }

                $deleted += DB::table($policy->table_name)->whereIn('id', $ids)->delete();
            } while (count($ids) === 1000);
        } else {
            $deleted = $this->buildScopedQuery($policy)->delete();
        }

        return [
            'success' => true,
            'action' => 'hard_delete',
            'affected' => $deleted,
            'message' => "Eliminados {$deleted} registros de {$policy->table_name}",
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function executeSoftDelete(DataRetentionPolicy $policy): array
    {
        $query = $this->buildScopedQuery($policy);

        if (Schema::hasColumn($policy->table_name, 'deleted_at')) {
            $affected = $query->whereNull('deleted_at')->update(['deleted_at' => Carbon::now()]);
        } elseif (Schema::hasColumn($policy->table_name, 'eliminado')) {
            $updates = ['eliminado' => true];
            if (Schema::hasColumn($policy->table_name, 'activo')) {
                $updates['activo'] = false;
            }
            $affected = $query->where('eliminado', false)->update($updates);
        } else {
            return ['success' => false, 'error' => "La tabla {$policy->table_name} no soporta soft_delete"];
        }

        return [
            'success' => true,
            'action' => 'soft_delete',
            'affected' => $affected,
            'message' => "Soft-deleted {$affected} registros de {$policy->table_name}",
        ];
    }

    /**
     * Archivado cifrado real en disco privado (Regla 4 — Zero Placeholders).
     *
     * @return array<string, mixed>
     */
    public function executeArchive(DataRetentionPolicy $policy): array
    {
        $query = $this->buildScopedQuery($policy);
        if (Schema::hasColumn($policy->table_name, 'is_archived')) {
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

        $empresaSegment = $policy->empresa_id !== null ? 'empresa_' . (int) $policy->empresa_id : 'global';
        $safeSubdir = $this->sanitizeArchiveSubdir($policy->archive_location);
        $timestamp = Carbon::now()->format('Ymd_His');
        $nonce = bin2hex(random_bytes(4));
        $relativePath = trim("archives/retention/{$safeSubdir}/{$empresaSegment}/{$policy->table_name}_{$timestamp}_{$nonce}.json.enc", '/');

        $payload = json_encode([
            'policy_id' => $policy->id,
            'policy_name' => $policy->name,
            'empresa_id' => $policy->empresa_id,
            'table_name' => $policy->table_name,
            'archived_at' => Carbon::now()->toIso8601String(),
            'record_count' => $rows->count(),
            'records' => $rows->all(),
        ], JSON_THROW_ON_ERROR);

        $diskName = config('filesystems.disks.private') !== null ? 'private' : 'local';
        Storage::disk($diskName)->put($relativePath, Crypt::encryptString($payload));

        $ids = $rows->pluck('id')->filter()->all();
        if ($ids !== [] && Schema::hasColumn($policy->table_name, 'is_archived')) {
            $archiveUpdate = ['is_archived' => true];
            if (Schema::hasColumn($policy->table_name, 'archived_at')) {
                $archiveUpdate['archived_at'] = Carbon::now();
            }
            DB::table($policy->table_name)->whereIn('id', $ids)->update($archiveUpdate);
        }

        return [
            'success' => true,
            'action' => 'archive',
            'affected' => $rows->count(),
            'archive_disk' => $diskName,
            'archive_path' => $relativePath,
            'message' => "Archivados y cifrados {$rows->count()} registros de {$policy->table_name} en {$relativePath}",
        ];
    }

    /**
     * Anonimización CSPRNG por fila (sin MD5 determinístico ni DB::raw inseguro).
     *
     * @return array<string, mixed>
     */
    public function executeAnonymize(DataRetentionPolicy $policy): array
    {
        if (!is_array($policy->anonymize_columns) || $policy->anonymize_columns === []) {
            return ['success' => false, 'error' => 'Sin columnas de anonimización configuradas'];
        }

        $validColumns = [];
        foreach ($policy->anonymize_columns as $column) {
            if (!is_string($column) || !$this->isSafeIdentifier($column) || !Schema::hasColumn($policy->table_name, $column)) {
                throw BusinessException::withCode(
                    "Columna de anonimización no existe o no es válida en {$policy->table_name}.",
                    'INVALID_ANONYMIZE_COLUMN',
                    422
                );
            }
            $validColumns[] = $column;
        }

        $affected = 0;

        $this->buildScopedQuery($policy)
            ->select(['id'])
            ->orderBy('id')
            ->chunkById(200, function ($rows) use ($policy, $validColumns, &$affected): void {
                foreach ($rows as $row) {
                    $updates = [];
                    foreach ($validColumns as $column) {
                        $token = bin2hex(random_bytes(8));
                        $updates[$column] = str_contains(strtolower($column), 'email')
                            ? "anon_{$token}@redacted.local"
                            : "anon_{$token}";
                    }

                    $affected += DB::table($policy->table_name)
                        ->where('id', $row->id)
                        ->update($updates);
                }
            });

        return [
            'success' => true,
            'action' => 'anonymize',
            'affected' => $affected,
            'message' => "Anonimizados {$affected} registros de {$policy->table_name} con seudónimos CSPRNG",
        ];
    }

    /**
     * Construye la consulta validada (allowlist de tabla/columnas/operadores + tenant scope + corte de fecha).
     *
     * @throws BusinessException
     */
    protected function buildScopedQuery(DataRetentionPolicy $policy): QueryBuilder
    {
        $table = strtolower(trim((string) $policy->table_name));
        if (!StatutoryRetentionRegistry::isAllowedPolicyTable($table) || !Schema::hasTable($table)) {
            throw BusinessException::withCode(
                "Tabla '{$table}' no permitida o inexistente para política de retención.",
                'RETENTION_TABLE_NOT_ALLOWED',
                422
            );
        }

        $query = DB::table($table);

        if ($policy->empresa_id !== null && Schema::hasColumn($table, 'empresa_id')) {
            $query->where('empresa_id', (int) $policy->empresa_id);
        }

        if (is_array($policy->conditions)) {
            foreach ($policy->conditions as $condition) {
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
                if (!in_array($operator, DataRetentionPolicy::ALLOWED_OPERATORS, true)) {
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
            $retentionCutoff = Carbon::now()->subDays((int) $policy->retention_days);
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

    protected function recordSuccessfulExecution(DataRetentionPolicy $policy, int $affectedRows): void
    {
        $policy->update([
            'last_execution_at' => Carbon::now(),
            'rows_affected' => $affectedRows,
            'last_error' => null,
        ]);

        Log::info("Política de retención '{$policy->name}' ejecutada: {$affectedRows} registros procesados");
    }

    protected function recordFailedExecution(DataRetentionPolicy $policy, string $error): void
    {
        $policy->update([
            'last_execution_at' => Carbon::now(),
            'last_error' => $error,
        ]);

        Log::error("Política de retención '{$policy->name}' falló: {$error}");
    }
}
