<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\Security\DataReencryptionService;
use Illuminate\Console\Command;
use Throwable;

/**
 * Comando CLI `security:reencrypt-data` (FASE 70.1 — Crypto-Agility Operativa).
 *
 * Re-cifra de forma transaccional e idempotente todos los campos cifrados en reposo
 * desde `APP_PREVIOUS_KEYS` (o el cipher AES-256 alterno) hacia la clave y algoritmo
 * activos, con soporte para `--dry-run`, `--verify` y `--force`.
 */
class ReencryptDataCommand extends Command
{
    /**
     * @var string
     */
    protected $signature = 'security:reencrypt-data
        {--model=* : Modelos específicos a re-cifrar (webhook, cuenta_bancaria, fe_certificado_digital, fe_oauth_token, configuracion_api, usuario)}
        {--cipher= : Algoritmo AES-256 destino (AES-256-CBC o AES-256-GCM; por defecto APP_CIPHER)}
        {--chunk=200 : Tamaño del lote transaccional por consulta}
        {--dry-run : Simular re-cifrado sin modificar la base de datos}
        {--verify : Releer y verificar que cada registro descifre únicamente con la APP_KEY primaria}
        {--force : Re-cifrar incluso registros ya cifrados con la clave y algoritmo activos}';

    /**
     * @var string
     */
    protected $description = 'Re-cifra registros sensibles desde APP_PREVIOUS_KEYS / AES-256 alterno hacia la clave y cipher activos (FASE 70.1)';

    public function handle(DataReencryptionService $service): int
    {
        /** @var array<int, mixed> $rawModels */
        $rawModels = (array) $this->option('model');
        /** @var list<string> $models */
        $models = array_values(array_map(static fn (mixed $item): string => (string) $item, $rawModels));

        $cipherOption = $this->option('cipher');
        $cipher = is_string($cipherOption) && trim($cipherOption) !== '' ? trim($cipherOption) : null;

        $chunkSize = max(1, (int) $this->option('chunk'));
        $dryRun = (bool) $this->option('dry-run');
        $verify = (bool) $this->option('verify');
        $force = (bool) $this->option('force');

        try {
            $result = $service->reencrypt(
                models: $models,
                cipher: $cipher,
                chunkSize: $chunkSize,
                dryRun: $dryRun,
                verify: $verify,
                force: $force,
            );
        } catch (Throwable $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $modeLabel = $dryRun ? 'DRY-RUN (sin escritura)' : 'EJECUCIÓN REAL';
        $this->info(sprintf(
            'Re-cifrado Crypto-Agility [%s] · Cipher destino: %s · APP_PREVIOUS_KEYS activas: %d',
            $modeLabel,
            $result['cipher'],
            $result['previous_keys_count']
        ));

        $rows = [];
        foreach ($result['models'] as $key => $stats) {
            $rows[] = [
                $key,
                $stats['table'],
                $stats['rows_scanned'],
                $stats['fields_scanned'],
                $stats['reencrypted'],
                $stats['already_current'],
                $stats['verified'],
                $stats['failed'],
            ];
        }

        $this->table(
            ['Modelo', 'Tabla', 'Filas', 'Campos', $dryRun ? 'A Re-cifrar' : 'Re-cifrados', 'Vigentes', 'Verificados', 'Fallidos'],
            $rows
        );

        if ($result['errors'] !== []) {
            foreach ($result['errors'] as $error) {
                $this->error(' - ' . $error);
            }

            return self::FAILURE;
        }

        $this->info(sprintf(
            'Completado: %d re-cifrados, %d ya vigentes, %d verificados, 0 errores.',
            $result['totals']['reencrypted'],
            $result['totals']['already_current'],
            $result['totals']['verified']
        ));

        return self::SUCCESS;
    }
}
