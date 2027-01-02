<?php

declare(strict_types=1);

namespace App\Services\Security;

use App\Models\ConfiguracionApi;
use App\Models\CuentaBancaria;
use App\Models\FeCertificadoDigital;
use App\Models\FeOAuthToken;
use App\Models\Usuario;
use App\Models\Webhook;
use App\Services\EncryptionService;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Encryption\Encrypter;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use InvalidArgumentException;
use RuntimeException;

/**
 * Servicio de Re-Cifrado Zero-Downtime (FASE 70.1 — Crypto-Agility Operativa).
 *
 * Permite rotar registros cifrados desde `APP_PREVIOUS_KEYS` o el modo AES-256
 * alterno (`AES-256-CBC` ↔ `AES-256-GCM`) hacia la clave primaria `APP_KEY` y el
 * algoritmo destino en lotes transaccionales idempotentes, con soporte para
 * `--dry-run`, `--force` y verificación criptográfica de lectura (`--verify`).
 */
class DataReencryptionService
{
    /**
     * Registro canónico de modelos y columnas cifradas en reposo en Senselab Core API.
     *
     * @var array<string, array{
     *     model: class-string<\Illuminate\Database\Eloquent\Model>,
     *     table: string,
     *     primary_key: string,
     *     columns: list<string>,
     *     where?: array<string, mixed>
     * }>
     */
    public const TARGETS = [
        'webhook' => [
            'model' => Webhook::class,
            'table' => 'webhooks',
            'primary_key' => 'id',
            'columns' => ['secret'],
        ],
        'cuenta_bancaria' => [
            'model' => CuentaBancaria::class,
            'table' => 'cuentas_bancarias',
            'primary_key' => 'id',
            'columns' => ['numero_cuenta', 'iban'],
        ],
        'fe_certificado_digital' => [
            'model' => FeCertificadoDigital::class,
            'table' => 'fe_certificados_digitales',
            'primary_key' => 'id',
            'columns' => ['password_encrypted'],
        ],
        'fe_oauth_token' => [
            'model' => FeOAuthToken::class,
            'table' => 'fe_oauth_tokens',
            'primary_key' => 'id',
            'columns' => ['access_token', 'refresh_token'],
        ],
        'configuracion_api' => [
            'model' => ConfiguracionApi::class,
            'table' => 'configuraciones_api',
            'primary_key' => 'id',
            'columns' => ['valor'],
            'where' => ['encriptado' => true],
        ],
        'usuario' => [
            'model' => Usuario::class,
            'table' => 'usuarios',
            'primary_key' => 'id',
            'columns' => ['mfa_secret', 'mfa_recovery_codes'],
        ],
    ];

    /**
     * Listar los nombres cortos de modelos soportados.
     *
     * @return list<string>
     */
    public function availableTargets(): array
    {
        return array_keys(self::TARGETS);
    }

    /**
     * Ejecutar el re-cifrado transaccional por lotes.
     *
     * @param  list<string>  $models  Lista de nombres cortos o FQCN; vacío = todos los modelos
     * @param  string|null  $cipher  Cipher destino AES-256 (`AES-256-CBC` o `AES-256-GCM`)
     * @return array{
     *     cipher: string,
     *     dry_run: bool,
     *     verify: bool,
     *     force: bool,
     *     chunk_size: int,
     *     previous_keys_count: int,
     *     totals: array{rows_scanned: int, fields_scanned: int, reencrypted: int, already_current: int, skipped_empty: int, verified: int, failed: int},
     *     models: array<string, array{table: string, rows_scanned: int, fields_scanned: int, reencrypted: int, already_current: int, skipped_empty: int, verified: int, failed: int}>,
     *     errors: list<string>
     * }
     */
    public function reencrypt(
        array $models = [],
        ?string $cipher = null,
        int $chunkSize = 200,
        bool $dryRun = false,
        bool $verify = false,
        bool $force = false,
    ): array {
        $targetCipher = $cipher !== null && trim($cipher) !== ''
            ? strtoupper(trim($cipher))
            : strtoupper(trim((string) config('app.cipher', 'AES-256-CBC')));

        EncryptionService::assertSecureCipher($targetCipher);

        $chunkSize = max(1, min(2000, $chunkSize));
        $selectedTargets = $this->resolveTargets($models);

        $primaryKey = $this->parseKey((string) config('app.key', ''));
        if ($primaryKey === null || ! Encrypter::supported($primaryKey, $targetCipher)) {
            throw new RuntimeException(
                sprintf('APP_KEY no es válida o no es compatible con %s (se requieren exactamente 32 bytes).', $targetCipher)
            );
        }

        $previousKeys = $this->resolvePreviousKeys($targetCipher, $primaryKey);
        $strictPrimary = new Encrypter($primaryKey, $targetCipher);
        $fallbackEncrypters = $this->buildFallbackEncrypters($primaryKey, $previousKeys, $targetCipher);

        $totals = [
            'rows_scanned' => 0,
            'fields_scanned' => 0,
            'reencrypted' => 0,
            'already_current' => 0,
            'skipped_empty' => 0,
            'verified' => 0,
            'failed' => 0,
        ];
        $perModel = [];
        $errors = [];

        foreach ($selectedTargets as $targetKey => $spec) {
            $stats = [
                'table' => $spec['table'],
                'rows_scanned' => 0,
                'fields_scanned' => 0,
                'reencrypted' => 0,
                'already_current' => 0,
                'skipped_empty' => 0,
                'verified' => 0,
                'failed' => 0,
            ];

            if (! Schema::hasTable($spec['table'])) {
                $perModel[$targetKey] = $stats;
                continue;
            }

            $existingColumns = array_values(array_filter(
                $spec['columns'],
                static fn (string $column): bool => Schema::hasColumn($spec['table'], $column)
            ));

            if ($existingColumns === []) {
                $perModel[$targetKey] = $stats;
                continue;
            }

            $pk = $spec['primary_key'];
            $query = DB::table($spec['table'])->select(array_merge([$pk], $existingColumns));
            foreach ($spec['where'] ?? [] as $whereCol => $whereVal) {
                $query->where($whereCol, $whereVal);
            }

            $query->chunkById($chunkSize, function ($rows) use (
                $targetKey,
                $spec,
                $pk,
                $existingColumns,
                $strictPrimary,
                $fallbackEncrypters,
                $dryRun,
                $verify,
                $force,
                &$stats,
                &$errors,
            ): void {
                /** @var array<int|string, array<string, string>> $pendingUpdates */
                $pendingUpdates = [];
                /** @var array<int|string, array<string, string>> $expectedPlaintexts */
                $expectedPlaintexts = [];

                foreach ($rows as $row) {
                    $stats['rows_scanned']++;
                    $rowArray = (array) $row;
                    $rowId = $rowArray[$pk] ?? null;
                    if ($rowId === null) {
                        continue;
                    }

                    foreach ($existingColumns as $column) {
                        $raw = $rowArray[$column] ?? null;
                        if (! is_string($raw) || $raw === '') {
                            $stats['skipped_empty']++;
                            continue;
                        }

                        $stats['fields_scanned']++;

                        $primaryDecrypted = $this->tryDecryptValue($strictPrimary, $raw);
                        if ($primaryDecrypted !== null && $primaryDecrypted['serialized'] === false) {
                            if (! $force) {
                                $stats['already_current']++;
                                if ($verify) {
                                    $stats['verified']++;
                                }
                                continue;
                            }

                            $plain = $primaryDecrypted['value'];
                            $newCiphertext = $strictPrimary->encryptString($plain);
                            $stats['reencrypted']++;
                            if (! $dryRun) {
                                $pendingUpdates[$rowId][$column] = $newCiphertext;
                                $expectedPlaintexts[$rowId][$column] = $plain;
                            }
                            continue;
                        }

                        $decrypted = $primaryDecrypted ?? $this->decryptWithFallbacks($fallbackEncrypters, $raw);
                        if ($decrypted === null) {
                            $stats['failed']++;
                            $errors[] = sprintf(
                                '%s#%s.%s: no se pudo descifrar con APP_KEY ni APP_PREVIOUS_KEYS.',
                                $targetKey,
                                (string) $rowId,
                                $column
                            );
                            continue;
                        }

                        $plain = $decrypted['value'];
                        $newCiphertext = $strictPrimary->encryptString($plain);
                        $stats['reencrypted']++;

                        if (! $dryRun) {
                            $pendingUpdates[$rowId][$column] = $newCiphertext;
                            $expectedPlaintexts[$rowId][$column] = $plain;
                        }
                    }
                }

                if ($dryRun || $pendingUpdates === []) {
                    return;
                }

                DB::transaction(static function () use ($spec, $pk, $pendingUpdates): void {
                    foreach ($pendingUpdates as $rowId => $updates) {
                        DB::table($spec['table'])->where($pk, $rowId)->update($updates);
                    }
                });

                if ($verify) {
                    $ids = array_keys($expectedPlaintexts);
                    $freshRows = DB::table($spec['table'])
                        ->select(array_merge([$pk], $existingColumns))
                        ->whereIn($pk, $ids)
                        ->get()
                        ->keyBy($pk);

                    foreach ($expectedPlaintexts as $rowId => $cols) {
                        $fresh = $freshRows->get($rowId);
                        $freshArray = $fresh !== null ? (array) $fresh : [];

                        foreach ($cols as $column => $expectedPlain) {
                            $stored = $freshArray[$column] ?? null;
                            $check = is_string($stored) ? $this->tryDecryptValue($strictPrimary, $stored) : null;
                            if ($check === null || $check['serialized'] !== false || ! hash_equals($expectedPlain, $check['value'])) {
                                $stats['failed']++;
                                $errors[] = sprintf(
                                    '%s#%s.%s: verificación post-escritura falló con la clave primaria.',
                                    $targetKey,
                                    (string) $rowId,
                                    $column
                                );
                                continue;
                            }

                            $stats['verified']++;
                        }
                    }
                }
            }, $pk);

            $perModel[$targetKey] = $stats;
            foreach (array_keys($totals) as $metric) {
                $totals[$metric] += $stats[$metric];
            }
        }

        if (! $dryRun) {
            Log::channel((string) config('encryption.options.log_channel', 'security'))
                ->info('security:reencrypt-data ejecutado', [
                    'cipher' => $targetCipher,
                    'verify' => $verify,
                    'force' => $force,
                    'previous_keys_count' => count($previousKeys),
                    'totals' => $totals,
                    'errors_count' => count($errors),
                ]);
        }

        return [
            'cipher' => $targetCipher,
            'dry_run' => $dryRun,
            'verify' => $verify,
            'force' => $force,
            'chunk_size' => $chunkSize,
            'previous_keys_count' => count($previousKeys),
            'totals' => $totals,
            'models' => $perModel,
            'errors' => $errors,
        ];
    }

    /**
     * Resolver la lista de targets seleccionados por nombre corto o nombre de clase.
     *
     * @param  list<string>  $models
     * @return array<string, array{
     *     model: class-string<\Illuminate\Database\Eloquent\Model>,
     *     table: string,
     *     primary_key: string,
     *     columns: list<string>,
     *     where?: array<string, mixed>
     * }>
     */
    private function resolveTargets(array $models): array
    {
        $filtered = array_values(array_filter(
            array_map(static fn (string $m): string => trim($m), $models),
            static fn (string $m): bool => $m !== ''
        ));

        if ($filtered === []) {
            return self::TARGETS;
        }

        $resolved = [];
        foreach ($filtered as $requested) {
            $normalized = strtolower($requested);
            if (isset(self::TARGETS[$normalized])) {
                $resolved[$normalized] = self::TARGETS[$normalized];
                continue;
            }

            $matchedKey = null;
            foreach (self::TARGETS as $key => $spec) {
                if (
                    strcasecmp($spec['model'], $requested) === 0
                    || strcasecmp(class_basename($spec['model']), $requested) === 0
                    || strcasecmp($spec['table'], $requested) === 0
                ) {
                    $matchedKey = $key;
                    break;
                }
            }

            if ($matchedKey === null) {
                throw new InvalidArgumentException(sprintf(
                    "Modelo no soportado para re-cifrado: '%s'. Disponibles: %s.",
                    $requested,
                    implode(', ', array_keys(self::TARGETS))
                ));
            }

            $resolved[$matchedKey] = self::TARGETS[$matchedKey];
        }

        return $resolved;
    }

    private function parseKey(string $rawKey): ?string
    {
        $trimmed = trim($rawKey);
        if ($trimmed === '') {
            return null;
        }

        if (str_starts_with($trimmed, 'base64:')) {
            $decoded = base64_decode(substr($trimmed, 7), true);

            return $decoded !== false ? $decoded : null;
        }

        return $trimmed;
    }

    /**
     * @return list<string>
     */
    private function resolvePreviousKeys(string $cipher, string $primaryKey): array
    {
        $configured = config('app.previous_keys', []);
        $rawList = [];

        if (is_string($configured)) {
            $rawList = explode(',', $configured);
        } elseif (is_array($configured)) {
            foreach ($configured as $item) {
                if (is_string($item)) {
                    $rawList[] = $item;
                }
            }
        }

        $keys = [];
        foreach ($rawList as $raw) {
            $parsed = $this->parseKey($raw);
            if (
                $parsed !== null
                && $parsed !== $primaryKey
                && Encrypter::supported($parsed, $cipher)
                && ! in_array($parsed, $keys, true)
            ) {
                $keys[] = $parsed;
            }
        }

        return $keys;
    }

    /**
     * @param  list<string>  $previousKeys
     * @return list<Encrypter>
     */
    private function buildFallbackEncrypters(string $primaryKey, array $previousKeys, string $targetCipher): array
    {
        $alternateCipher = $targetCipher === 'AES-256-GCM' ? 'AES-256-CBC' : 'AES-256-GCM';
        $encrypters = [];

        if (Encrypter::supported($primaryKey, $alternateCipher)) {
            $encrypters[] = new Encrypter($primaryKey, $alternateCipher);
        }

        foreach ($previousKeys as $prevKey) {
            if (Encrypter::supported($prevKey, $targetCipher)) {
                $encrypters[] = new Encrypter($prevKey, $targetCipher);
            }
            if (Encrypter::supported($prevKey, $alternateCipher)) {
                $encrypters[] = new Encrypter($prevKey, $alternateCipher);
            }
        }

        return $encrypters;
    }

    /**
     * @param  list<Encrypter>  $encrypters
     * @return array{value: string, serialized: bool}|null
     */
    private function decryptWithFallbacks(array $encrypters, string $ciphertext): ?array
    {
        foreach ($encrypters as $encrypter) {
            $decoded = $this->tryDecryptValue($encrypter, $ciphertext);
            if ($decoded !== null) {
                return $decoded;
            }
        }

        return null;
    }

    /**
     * Intenta descifrar un payload Laravel (sin serialización primero; luego serializado legado).
     *
     * @return array{value: string, serialized: bool}|null
     */
    private function tryDecryptValue(Encrypter $encrypter, string $ciphertext): ?array
    {
        try {
            $plain = $encrypter->decrypt($ciphertext, false);
            if (is_string($plain)) {
                return ['value' => $plain, 'serialized' => false];
            }
        } catch (DecryptException) {
            return null;
        } catch (\Throwable) {
            return null;
        }

        try {
            $unserialized = $encrypter->decrypt($ciphertext, true);
            if (is_string($unserialized)) {
                return ['value' => $unserialized, 'serialized' => true];
            }
            if (is_array($unserialized)) {
                $encoded = json_encode($unserialized, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
                if (is_string($encoded)) {
                    return ['value' => $encoded, 'serialized' => true];
                }
            }
        } catch (\Throwable) {
            return null;
        }

        return null;
    }
}
