<?php

declare(strict_types=1);

namespace App\Services\Compliance;

use App\Exceptions\BusinessException;
use App\Support\Compliance\StatutoryRetentionRegistry;
use Carbon\Carbon;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Servicio de Archivado Frío Cifrado (S3/Private) y Restauración Verificada (FASE 64.2 — ADR-003).
 *
 * Diseñado para tablas de auditoría y bitácoras de alto crecimiento (`audit_logs`,
 * `auditoria_actividades`, `webhook_logs`) manteniendo:
 * - Compatibilidad total con FKs `ON DELETE RESTRICT` en MySQL 8.0 / PostgreSQL 16 / SQLite.
 * - Cumplimiento estricto del piso estatutario CNPT Costa Rica (5 años = 1,826 días).
 * - Exportación por chunks en NDJSON comprimido (gzip) + cifrado AES-256-CBC (`Crypt`)
 *   con verificación SHA-256 de integridad y restauración idempotente (`insertOrIgnore`).
 */
class ColdArchiveService
{
    /**
     * @var list<string>
     */
    public const array SUPPORTED_TABLES = [
        'audit_logs',
        'auditoria_actividades',
        'webhook_logs',
    ];

    /**
     * Archiva registros antiguos de una tabla autorizada en formato NDJSON gzip cifrado + manifiesto SHA-256.
     *
     * @return array{
     *     table: string,
     *     disk: string,
     *     cutoff_date: string,
     *     older_than_days: int,
     *     dry_run: bool,
     *     prune_requested: bool,
     *     records_archived: int,
     *     records_pruned: int,
     *     artifact_path: string|null,
     *     manifest_path: string|null,
     *     ndjson_sha256: string|null,
     *     encrypted_sha256: string|null
     * }
     *
     * @throws BusinessException
     */
    public function archiveTable(
        string $table,
        ?int $olderThanDays = null,
        bool $prune = false,
        bool $dryRun = false,
        ?int $empresaId = null,
        ?string $disk = null,
    ): array {
        $normalizedTable = $this->assertSupportedTable($table);
        $tableConfig = $this->getTableConfig($normalizedTable);
        $dateColumn = $tableConfig['date_column'];
        $isStatutory = StatutoryRetentionRegistry::isStatutoryTable($normalizedTable);

        $effectiveDays = $olderThanDays ?? $this->resolveDefaultDays($normalizedTable, $tableConfig);
        if ($effectiveDays < 1) {
            throw BusinessException::withCode(
                'El parámetro older_than_days debe ser un entero positivo.',
                'INVALID_ARCHIVE_RETENTION_DAYS',
                422
            );
        }

        if ($prune && $isStatutory) {
            $minStatutoryDays = StatutoryRetentionRegistry::minRetentionDays($normalizedTable);
            if ($effectiveDays < $minStatutoryDays) {
                throw BusinessException::withCode(
                    "Prohibido purgar registros de '{$normalizedTable}' con antigüedad menor a {$minStatutoryDays} días (piso legal CNPT Costa Rica 5 años). Recibido: {$effectiveDays} días.",
                    'CNPT_MIN_RETENTION_VIOLATION',
                    422
                );
            }
        }

        $cutoff = Carbon::now('UTC')->subDays($effectiveDays);
        $targetDisk = $disk ?? (string) config('cold_archive.disk', 'private');
        $chunkSize = max(50, (int) config('cold_archive.chunk_size', 500));

        $baseQuery = DB::table($normalizedTable)
            ->where($dateColumn, '<=', $cutoff);

        if ($empresaId !== null && Schema::hasColumn($normalizedTable, 'empresa_id')) {
            $baseQuery->where('empresa_id', $empresaId);
        }

        // En audit_logs, al archivar sin purgar omitir registros ya marcados como archivados
        $markArchivedCol = $tableConfig['mark_archived_column'];
        if (! $prune && $markArchivedCol !== null && Schema::hasColumn($normalizedTable, $markArchivedCol)) {
            $baseQuery->where(static function ($q) use ($markArchivedCol): void {
                $q->where($markArchivedCol, false)->orWhereNull($markArchivedCol);
            });
        }

        if ($dryRun) {
            $count = (int) (clone $baseQuery)->count();

            return [
                'table' => $normalizedTable,
                'disk' => $targetDisk,
                'cutoff_date' => $cutoff->toIso8601String(),
                'older_than_days' => $effectiveDays,
                'dry_run' => true,
                'prune_requested' => $prune,
                'records_archived' => $count,
                'records_pruned' => $prune ? $count : 0,
                'artifact_path' => null,
                'manifest_path' => null,
                'ndjson_sha256' => null,
                'encrypted_sha256' => null,
            ];
        }

        $lines = [];
        /** @var list<int> $archivedIds */
        $archivedIds = [];
        $minId = null;
        $maxId = null;

        (clone $baseQuery)
            ->orderBy('id')
            ->chunkById($chunkSize, static function ($rows) use (&$lines, &$archivedIds, &$minId, &$maxId): void {
                foreach ($rows as $row) {
                    $rowArray = (array) $row;
                    $id = isset($rowArray['id']) && is_numeric($rowArray['id']) ? (int) $rowArray['id'] : null;
                    if ($id !== null) {
                        $archivedIds[] = $id;
                        $minId = $minId === null ? $id : min($minId, $id);
                        $maxId = $maxId === null ? $id : max($maxId, $id);
                    }
                    $lines[] = json_encode($rowArray, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
                }
            }, 'id');

        if ($lines === []) {
            return [
                'table' => $normalizedTable,
                'disk' => $targetDisk,
                'cutoff_date' => $cutoff->toIso8601String(),
                'older_than_days' => $effectiveDays,
                'dry_run' => false,
                'prune_requested' => $prune,
                'records_archived' => 0,
                'records_pruned' => 0,
                'artifact_path' => null,
                'manifest_path' => null,
                'ndjson_sha256' => null,
                'encrypted_sha256' => null,
            ];
        }

        $ndjson = implode("\n", $lines) . "\n";
        $ndjsonSha256 = hash('sha256', $ndjson);
        $compressed = gzencode($ndjson, 9);
        if ($compressed === false) {
            throw BusinessException::withCode('No se pudo comprimir el lote de archivo frío.', 'COLD_ARCHIVE_COMPRESSION_FAILED', 500);
        }

        $encryptedPayload = Crypt::encryptString(base64_encode($compressed));
        $encryptedSha256 = hash('sha256', $encryptedPayload);

        $prefix = trim((string) config('cold_archive.prefix', 'cold-archives'), '/');
        $year = $cutoff->format('Y');
        $stamp = Carbon::now('UTC')->format('Ymd_His');
        $batchId = (string) Str::uuid();
        $basePath = "{$prefix}/{$normalizedTable}/{$year}/{$stamp}_{$batchId}";
        $artifactPath = "{$basePath}.ndjson.gz.enc";
        $manifestPath = "{$basePath}.manifest.json";

        $storage = Storage::disk($targetDisk);
        $stored = $storage->put($artifactPath, $encryptedPayload);
        if (! $stored) {
            throw BusinessException::withCode(
                "No se pudo escribir el artefacto cifrado '{$artifactPath}' en el disco '{$targetDisk}'.",
                'COLD_ARCHIVE_WRITE_FAILED',
                500
            );
        }

        // Verificación de lectura obligatoria (read-after-write checksum) antes de marcar o purgar
        $readBack = $storage->get($artifactPath);
        if (! is_string($readBack) || ! hash_equals($encryptedSha256, hash('sha256', $readBack))) {
            $storage->delete($artifactPath);
            throw BusinessException::withCode(
                'Falló la verificación de integridad SHA-256 tras escribir el archivo frío; operación abortada sin borrar datos.',
                'COLD_ARCHIVE_INTEGRITY_FAILED',
                500
            );
        }

        $manifest = [
            'schema_version' => '1.0',
            'table' => $normalizedTable,
            'disk' => $targetDisk,
            'artifact_path' => $artifactPath,
            'compression' => 'gzip',
            'encryption' => (string) config('app.cipher', 'AES-256-CBC'),
            'record_count' => count($lines),
            'min_id' => $minId,
            'max_id' => $maxId,
            'empresa_id' => $empresaId,
            'cutoff_date' => $cutoff->toIso8601String(),
            'older_than_days' => $effectiveDays,
            'statutory_cnpt' => $isStatutory,
            'ndjson_sha256' => $ndjsonSha256,
            'encrypted_sha256' => $encryptedSha256,
            'archived_at' => Carbon::now('UTC')->toIso8601String(),
        ];

        $storage->put(
            $manifestPath,
            json_encode($manifest, JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)
        );

        $recordsPruned = 0;

        if ($prune && $archivedIds !== []) {
            foreach (array_chunk($archivedIds, $chunkSize) as $idChunk) {
                $recordsPruned += DB::table($normalizedTable)
                    ->whereIn('id', $idChunk)
                    ->delete();
            }
        } elseif ($markArchivedCol !== null && $archivedIds !== [] && Schema::hasColumn($normalizedTable, $markArchivedCol)) {
            $archivedAtCol = $tableConfig['archived_at_column'];
            $updateData = [$markArchivedCol => true];
            if ($archivedAtCol !== null && Schema::hasColumn($normalizedTable, $archivedAtCol)) {
                $updateData[$archivedAtCol] = Carbon::now('UTC');
            }

            foreach (array_chunk($archivedIds, $chunkSize) as $idChunk) {
                DB::table($normalizedTable)
                    ->whereIn('id', $idChunk)
                    ->update($updateData);
            }
        }

        Log::info('ColdArchiveService: lote archivado y verificado', [
            'table' => $normalizedTable,
            'records_archived' => count($lines),
            'records_pruned' => $recordsPruned,
            'manifest_path' => $manifestPath,
        ]);

        return [
            'table' => $normalizedTable,
            'disk' => $targetDisk,
            'cutoff_date' => $cutoff->toIso8601String(),
            'older_than_days' => $effectiveDays,
            'dry_run' => false,
            'prune_requested' => $prune,
            'records_archived' => count($lines),
            'records_pruned' => $recordsPruned,
            'artifact_path' => $artifactPath,
            'manifest_path' => $manifestPath,
            'ndjson_sha256' => $ndjsonSha256,
            'encrypted_sha256' => $encryptedSha256,
        ];
    }

    /**
     * Verifica la integridad SHA-256 de un archivo frío cifrado y lo restaura de forma idempotente.
     *
     * @return array{
     *     table: string,
     *     manifest_path: string,
     *     dry_run: bool,
     *     verified: bool,
     *     total_in_archive: int,
     *     restored_count: int,
     *     skipped_existing_count: int
     * }
     *
     * @throws BusinessException
     */
    public function restoreArchive(string $manifestPath, bool $dryRun = false, ?string $disk = null): array
    {
        $targetDisk = $disk ?? (string) config('cold_archive.disk', 'private');
        $storage = Storage::disk($targetDisk);

        if (! $storage->exists($manifestPath)) {
            throw BusinessException::withCode(
                "No existe el manifiesto de archivo frío '{$manifestPath}' en el disco '{$targetDisk}'.",
                'COLD_ARCHIVE_MANIFEST_NOT_FOUND',
                404
            );
        }

        $manifestRaw = $storage->get($manifestPath);
        $manifest = is_string($manifestRaw) ? json_decode($manifestRaw, true) : null;
        if (! is_array($manifest)) {
            throw BusinessException::withCode('El manifiesto de archivo frío contiene JSON inválido.', 'COLD_ARCHIVE_INVALID_MANIFEST', 422);
        }

        $table = $this->assertSupportedTable((string) ($manifest['table'] ?? ''));
        $artifactPath = (string) ($manifest['artifact_path'] ?? '');
        $expectedEncryptedSha = (string) ($manifest['encrypted_sha256'] ?? '');
        $expectedNdjsonSha = (string) ($manifest['ndjson_sha256'] ?? '');

        if ($artifactPath === '' || ! $storage->exists($artifactPath)) {
            throw BusinessException::withCode(
                "No existe el artefacto cifrado '{$artifactPath}' referenciado por el manifiesto.",
                'COLD_ARCHIVE_ARTIFACT_NOT_FOUND',
                404
            );
        }

        $encryptedPayload = $storage->get($artifactPath);
        if (! is_string($encryptedPayload) || $expectedEncryptedSha === '' || ! hash_equals($expectedEncryptedSha, hash('sha256', $encryptedPayload))) {
            throw BusinessException::withCode(
                'Checksum SHA-256 inválido en el artefacto cifrado (posible corrupción o manipulación).',
                'COLD_ARCHIVE_TAMPER_DETECTED',
                422
            );
        }

        try {
            $decodedBase64 = base64_decode(Crypt::decryptString($encryptedPayload), true);
        } catch (\Throwable $e) {
            throw BusinessException::withCode(
                'No fue posible descifrar el artefacto frío: ' . $e->getMessage(),
                'COLD_ARCHIVE_DECRYPT_FAILED',
                422
            );
        }

        if ($decodedBase64 === false) {
            throw BusinessException::withCode('Payload Base64 corrupto en artefacto frío.', 'COLD_ARCHIVE_DECODE_FAILED', 422);
        }

        $ndjson = @gzdecode($decodedBase64);
        if (! is_string($ndjson) || $expectedNdjsonSha === '' || ! hash_equals($expectedNdjsonSha, hash('sha256', $ndjson))) {
            throw BusinessException::withCode(
                'Checksum SHA-256 inválido tras descomprimir el NDJSON.',
                'COLD_ARCHIVE_NDJSON_CHECKSUM_MISMATCH',
                422
            );
        }

        $rawLines = array_values(array_filter(explode("\n", trim($ndjson)), static fn (string $line): bool => $line !== ''));
        $total = count($rawLines);

        if ($dryRun) {
            return [
                'table' => $table,
                'manifest_path' => $manifestPath,
                'dry_run' => true,
                'verified' => true,
                'total_in_archive' => $total,
                'restored_count' => 0,
                'skipped_existing_count' => 0,
            ];
        }

        $allowedColumns = array_flip(Schema::getColumnListing($table));
        $chunkSize = max(50, (int) config('cold_archive.chunk_size', 500));
        $restoredCount = 0;

        DB::transaction(static function () use ($rawLines, $allowedColumns, $table, $chunkSize, &$restoredCount): void {
            foreach (array_chunk($rawLines, $chunkSize) as $chunk) {
                $batch = [];
                foreach ($chunk as $line) {
                    $decoded = json_decode($line, true, 512, JSON_THROW_ON_ERROR);
                    if (! is_array($decoded)) {
                        continue;
                    }
                    $filtered = array_intersect_key($decoded, $allowedColumns);
                    if ($filtered !== []) {
                        $batch[] = $filtered;
                    }
                }

                if ($batch !== []) {
                    $restoredCount += DB::table($table)->insertOrIgnore($batch);
                }
            }
        });

        return [
            'table' => $table,
            'manifest_path' => $manifestPath,
            'dry_run' => false,
            'verified' => true,
            'total_in_archive' => $total,
            'restored_count' => $restoredCount,
            'skipped_existing_count' => max(0, $total - $restoredCount),
        ];
    }

    /**
     * Evalúa el volumen actual de las tablas de alto crecimiento frente al umbral ADR-003 (10M filas).
     *
     * @return list<array{
     *     table: string,
     *     total_rows: int,
     *     oldest_record: string|null,
     *     newest_record: string|null,
     *     statutory_cnpt: bool,
     *     min_prune_days: int,
     *     partition_threshold_rows: int,
     *     exceeds_partition_threshold: bool,
     *     recommended_strategy: string
     * }>
     */
    public function assessVolumes(): array
    {
        $threshold = max(100000, (int) config('cold_archive.partition_threshold_rows', 10000000));
        $report = [];

        foreach (self::SUPPORTED_TABLES as $table) {
            if (! Schema::hasTable($table)) {
                continue;
            }

            $cfg = $this->getTableConfig($table);
            $dateCol = $cfg['date_column'];
            $isStatutory = StatutoryRetentionRegistry::isStatutoryTable($table);
            $totalRows = (int) DB::table($table)->count();
            $oldest = DB::table($table)->min($dateCol);
            $newest = DB::table($table)->max($dateCol);
            $exceeds = $totalRows >= $threshold;

            $report[] = [
                'table' => $table,
                'total_rows' => $totalRows,
                'oldest_record' => is_scalar($oldest) ? (string) $oldest : null,
                'newest_record' => is_scalar($newest) ? (string) $newest : null,
                'statutory_cnpt' => $isStatutory,
                'min_prune_days' => $isStatutory
                    ? StatutoryRetentionRegistry::minRetentionDays($table)
                    : (int) config('cold_archive.webhook_retention_days', 90),
                'partition_threshold_rows' => $threshold,
                'exceeds_partition_threshold' => $exceeds,
                'recommended_strategy' => $exceeds
                    ? 'cold_archive_s3_and_evaluate_shadow_partitioned_table'
                    : 'cold_archive_s3_encrypted_preserving_restrict_fks',
            ];
        }

        return $report;
    }

    /**
     * @throws BusinessException
     */
    private function assertSupportedTable(string $table): string
    {
        $normalized = strtolower(trim($table));
        if (! in_array($normalized, self::SUPPORTED_TABLES, true) || ! Schema::hasTable($normalized)) {
            throw BusinessException::withCode(
                "La tabla '{$normalized}' no está habilitada para archivo frío cifrado.",
                'COLD_ARCHIVE_TABLE_NOT_SUPPORTED',
                422
            );
        }

        return $normalized;
    }

    /**
     * @return array{date_column: string, mark_archived_column: string|null, archived_at_column: string|null, default_archive_days: int|null}
     */
    private function getTableConfig(string $table): array
    {
        /** @var array<string, mixed> $tables */
        $tables = (array) config('cold_archive.tables', []);
        $cfg = is_array($tables[$table] ?? null) ? $tables[$table] : [];

        return [
            'date_column' => is_string($cfg['date_column'] ?? null) ? $cfg['date_column'] : 'created_at',
            'mark_archived_column' => is_string($cfg['mark_archived_column'] ?? null) ? $cfg['mark_archived_column'] : null,
            'archived_at_column' => is_string($cfg['archived_at_column'] ?? null) ? $cfg['archived_at_column'] : null,
            'default_archive_days' => is_int($cfg['default_archive_days'] ?? null) ? $cfg['default_archive_days'] : null,
        ];
    }

    /**
     * @param array{date_column: string, mark_archived_column: string|null, archived_at_column: string|null, default_archive_days: int|null} $cfg
     */
    private function resolveDefaultDays(string $table, array $cfg): int
    {
        if ($cfg['default_archive_days'] !== null) {
            return $cfg['default_archive_days'];
        }

        return (int) config('cold_archive.webhook_retention_days', 90);
    }
}
