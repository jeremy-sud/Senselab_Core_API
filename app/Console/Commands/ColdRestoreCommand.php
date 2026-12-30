<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\Compliance\ColdArchiveService;
use Illuminate\Console\Command;

/**
 * Comando de verificación SHA-256 y restauración idempotente de archivos fríos cifrados (FASE 64.2).
 */
class ColdRestoreCommand extends Command
{
    protected $signature = 'compliance:cold-restore
        {manifest : Ruta relativa al manifiesto .manifest.json en el disco de archivo frío}
        {--disk= : Disco donde reside el archivo frío (default: config cold_archive.disk)}
        {--dry-run : Verificar checksum SHA-256 y descifrado sin insertar registros en BD}';

    protected $description = 'Verifica integridad SHA-256, descifra y restaura idempotentemente un lote de archivo frío S3/local.';

    public function __construct(
        private readonly ColdArchiveService $archiveService,
    ) {
        parent::__construct();
    }

    public function handle(): int
    {
        $manifest = trim((string) $this->argument('manifest'));
        $rawDisk = $this->option('disk');
        $disk = is_string($rawDisk) && trim($rawDisk) !== '' ? trim($rawDisk) : null;
        $dryRun = (bool) $this->option('dry-run');

        $result = $this->archiveService->restoreArchive($manifest, $dryRun, $disk);

        $this->info(sprintf(
            '[%s] verified=%s total=%d restored=%d skipped_existing=%d dry_run=%s',
            $result['table'],
            $result['verified'] ? 'true' : 'false',
            $result['total_in_archive'],
            $result['restored_count'],
            $result['skipped_existing_count'],
            $result['dry_run'] ? 'true' : 'false'
        ));

        return self::SUCCESS;
    }
}
