<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\Compliance\ColdArchiveService;
use Illuminate\Console\Command;

/**
 * Comando programable de Archivado Frío Cifrado S3 (FASE 64.2 — ADR-003).
 */
class ColdArchiveCommand extends Command
{
    protected $signature = 'compliance:cold-archive
        {--table=all : Tabla objetivo (audit_logs, auditoria_actividades, webhook_logs o all)}
        {--older-than-days= : Antigüedad mínima en días (piso CNPT 1,826 días obligatorio para --prune en tablas fiscales)}
        {--empresa= : Filtrar opcionalmente por empresa_id}
        {--disk= : Disco de almacenamiento destino (default: config cold_archive.disk)}
        {--prune : Eliminar registros tras verificar SHA-256 (bloqueado si viola CNPT 5 años)}
        {--dry-run : Simular conteos sin escribir ni modificar datos}
        {--stats : Mostrar diagnóstico de volúmenes frente al umbral ADR-003}';

    protected $description = 'Archiva en frío (NDJSON gzip + AES-256-CBC + SHA-256) audit_logs, auditoria_actividades y webhook_logs respetando CNPT.';

    public function __construct(
        private readonly ColdArchiveService $archiveService,
    ) {
        parent::__construct();
    }

    public function handle(): int
    {
        if ((bool) $this->option('stats')) {
            $volumes = $this->archiveService->assessVolumes();
            $this->table(
                ['Tabla', 'Filas', 'CNPT 5 años', 'Piso Purga (días)', 'Umbral Partición', 'Estrategia'],
                array_map(static fn (array $row): array => [
                    $row['table'],
                    $row['total_rows'],
                    $row['statutory_cnpt'] ? 'Sí' : 'No',
                    $row['min_prune_days'],
                    $row['exceeds_partition_threshold'] ? 'SUPERADO' : 'OK',
                    $row['recommended_strategy'],
                ], $volumes)
            );

            return self::SUCCESS;
        }

        $tableOption = strtolower(trim((string) $this->option('table')));
        $tables = $tableOption === 'all' ? ColdArchiveService::SUPPORTED_TABLES : [$tableOption];

        $rawDays = $this->option('older-than-days');
        $olderThanDays = is_numeric($rawDays) ? (int) $rawDays : null;

        $rawEmpresa = $this->option('empresa');
        $empresaId = is_numeric($rawEmpresa) ? (int) $rawEmpresa : null;

        $rawDisk = $this->option('disk');
        $disk = is_string($rawDisk) && trim($rawDisk) !== '' ? trim($rawDisk) : null;

        $prune = (bool) $this->option('prune');
        $dryRun = (bool) $this->option('dry-run');

        foreach ($tables as $table) {
            $result = $this->archiveService->archiveTable(
                $table,
                $olderThanDays,
                $prune,
                $dryRun,
                $empresaId,
                $disk
            );

            $this->info(sprintf(
                '[%s] archived=%d pruned=%d dry_run=%s manifest=%s',
                $result['table'],
                $result['records_archived'],
                $result['records_pruned'],
                $result['dry_run'] ? 'true' : 'false',
                $result['manifest_path'] ?? 'none'
            ));
        }

        return self::SUCCESS;
    }
}
