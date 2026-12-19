<?php

declare(strict_types=1);

use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * FASE 53 (SEC-09, SEC-16):
 * 1. Agrega `empresas.ai_data_processing_consent` (boolean, default false).
 * 2. Amplía columnas sensibles (`webhooks.secret`, `cuentas_bancarias.numero_cuenta`,
 *    `cuentas_bancarias.iban`) a TEXT para almacenar cifrado nativo AES-256 ('encrypted' cast),
 *    incorpora blind-index `iban_hash` / `numero_cuenta_hash` para unicidad determinística,
 *    y cifra en chunks de 100 las filas existentes en texto plano de forma idempotente.
 */
return new class () extends Migration {
    public function up(): void
    {
        // 1. Consentimiento de procesamiento IA por tenant (SEC-09)
        if (Schema::hasTable('empresas') && !Schema::hasColumn('empresas', 'ai_data_processing_consent')) {
            Schema::table('empresas', function (Blueprint $table): void {
                $table->boolean('ai_data_processing_consent')
                    ->default(false)
                    ->after('activo')
                    ->comment('Consentimiento explícito del tenant para procesamiento de datos con IA (SEC-09)');
            });
        }

        // 2. Ampliar webhooks.secret a TEXT y cifrar valores existentes en chunks
        if (Schema::hasTable('webhooks') && Schema::hasColumn('webhooks', 'secret')) {
            Schema::table('webhooks', function (Blueprint $table): void {
                $table->text('secret')->change();
            });

            DB::table('webhooks')
                ->select(['id', 'secret'])
                ->whereNotNull('secret')
                ->orderBy('id')
                ->chunkById(100, function ($rows): void {
                    foreach ($rows as $row) {
                        $raw = (string) $row->secret;
                        if ($raw === '' || $this->isEncryptedString($raw)) {
                            continue;
                        }

                        DB::table('webhooks')
                            ->where('id', $row->id)
                            ->update(['secret' => Crypt::encryptString($raw)]);
                    }
                });
        }

        // 3. Cuentas Bancarias: crear índice blind-index que cubra FK empresa_id ANTES de eliminar idx_empresa_numero (MySQL 8 error 1553)
        if (Schema::hasTable('cuentas_bancarias')) {
            Schema::table('cuentas_bancarias', function (Blueprint $table): void {
                if (!Schema::hasColumn('cuentas_bancarias', 'numero_cuenta_hash')) {
                    $table->string('numero_cuenta_hash', 64)->nullable()->after('numero_cuenta');
                }
                if (!Schema::hasColumn('cuentas_bancarias', 'iban_hash')) {
                    $table->string('iban_hash', 64)->nullable()->after('iban');
                }
            });

            if (!$this->indexExists('cuentas_bancarias', 'idx_cuentas_bancarias_empresa_num_hash')) {
                Schema::table('cuentas_bancarias', function (Blueprint $table): void {
                    $table->index(['empresa_id', 'numero_cuenta_hash'], 'idx_cuentas_bancarias_empresa_num_hash');
                });
            }

            $this->dropIndexIfExists('cuentas_bancarias', 'idx_empresa_numero', true);
            $this->dropIndexIfExists('cuentas_bancarias', 'idx_iban', false);

            Schema::table('cuentas_bancarias', function (Blueprint $table): void {
                if (Schema::hasColumn('cuentas_bancarias', 'numero_cuenta')) {
                    $table->text('numero_cuenta')->change();
                }
                if (Schema::hasColumn('cuentas_bancarias', 'iban')) {
                    $table->text('iban')->nullable()->change();
                }
            });

            DB::table('cuentas_bancarias')
                ->select(['id', 'numero_cuenta', 'iban', 'numero_cuenta_hash', 'iban_hash'])
                ->orderBy('id')
                ->chunkById(100, function ($rows): void {
                    foreach ($rows as $row) {
                        $updates = [];

                        if ($row->numero_cuenta !== null && (string) $row->numero_cuenta !== '') {
                            $rawNum = (string) $row->numero_cuenta;
                            $plainNum = $this->tryDecrypt($rawNum) ?? $rawNum;
                            if (!$this->isEncryptedString($rawNum)) {
                                $updates['numero_cuenta'] = Crypt::encryptString($plainNum);
                            }
                            if (empty($row->numero_cuenta_hash)) {
                                $updates['numero_cuenta_hash'] = $this->blindHash($plainNum);
                            }
                        }

                        if ($row->iban !== null && (string) $row->iban !== '') {
                            $rawIban = (string) $row->iban;
                            $plainIban = $this->tryDecrypt($rawIban) ?? $rawIban;
                            if (!$this->isEncryptedString($rawIban)) {
                                $updates['iban'] = Crypt::encryptString($plainIban);
                            }
                            if (empty($row->iban_hash)) {
                                $updates['iban_hash'] = $this->blindHash($plainIban);
                            }
                        }

                        if ($updates !== []) {
                            DB::table('cuentas_bancarias')
                                ->where('id', $row->id)
                                ->update($updates);
                        }
                    }
                });

            if (!$this->indexExists('cuentas_bancarias', 'idx_cuentas_bancarias_iban_hash')) {
                Schema::table('cuentas_bancarias', function (Blueprint $table): void {
                    $table->unique('iban_hash', 'idx_cuentas_bancarias_iban_hash');
                });
            }
        }

        // 4. Certificados FE: cifrar en chunks cualquier password_encrypted heredado sin Crypt
        if (Schema::hasTable('fe_certificados_digitales') && Schema::hasColumn('fe_certificados_digitales', 'password_encrypted')) {
            DB::table('fe_certificados_digitales')
                ->select(['id', 'password_encrypted'])
                ->whereNotNull('password_encrypted')
                ->orderBy('id')
                ->chunkById(100, function ($rows): void {
                    foreach ($rows as $row) {
                        $raw = (string) $row->password_encrypted;
                        if ($raw === '' || $this->isEncryptedString($raw)) {
                            continue;
                        }

                        DB::table('fe_certificados_digitales')
                            ->where('id', $row->id)
                            ->update(['password_encrypted' => Crypt::encryptString($raw)]);
                    }
                });
        }
    }

    public function down(): void
    {
        // Revertir cuentas_bancarias (restaurar idx_empresa_numero ANTES de eliminar idx_cuentas_bancarias_empresa_num_hash por FK InnoDB)
        if (Schema::hasTable('cuentas_bancarias')) {
            $this->dropIndexIfExists('cuentas_bancarias', 'idx_cuentas_bancarias_iban_hash', true);

            DB::table('cuentas_bancarias')
                ->select(['id', 'numero_cuenta', 'iban'])
                ->orderBy('id')
                ->chunkById(100, function ($rows): void {
                    foreach ($rows as $row) {
                        $updates = [];
                        if ($row->numero_cuenta !== null) {
                            $plain = $this->tryDecrypt((string) $row->numero_cuenta);
                            if ($plain !== null) {
                                $updates['numero_cuenta'] = mb_substr($plain, 0, 50);
                            }
                        }
                        if ($row->iban !== null) {
                            $plain = $this->tryDecrypt((string) $row->iban);
                            if ($plain !== null) {
                                $updates['iban'] = mb_substr($plain, 0, 34);
                            }
                        }
                        if ($updates !== []) {
                            DB::table('cuentas_bancarias')->where('id', $row->id)->update($updates);
                        }
                    }
                });

            Schema::table('cuentas_bancarias', function (Blueprint $table): void {
                $table->string('numero_cuenta', 50)->change();
                $table->string('iban', 34)->nullable()->change();
            });

            if (!$this->indexExists('cuentas_bancarias', 'idx_empresa_numero')) {
                Schema::table('cuentas_bancarias', function (Blueprint $table): void {
                    $table->unique(['empresa_id', 'numero_cuenta'], 'idx_empresa_numero');
                });
            }
            if (!$this->indexExists('cuentas_bancarias', 'idx_iban')) {
                Schema::table('cuentas_bancarias', function (Blueprint $table): void {
                    $table->index('iban', 'idx_iban');
                });
            }

            $this->dropIndexIfExists('cuentas_bancarias', 'idx_cuentas_bancarias_empresa_num_hash', false);

            Schema::table('cuentas_bancarias', function (Blueprint $table): void {
                if (Schema::hasColumn('cuentas_bancarias', 'numero_cuenta_hash')) {
                    $table->dropColumn('numero_cuenta_hash');
                }
                if (Schema::hasColumn('cuentas_bancarias', 'iban_hash')) {
                    $table->dropColumn('iban_hash');
                }
            });
        }

        // Revertir webhooks.secret
        if (Schema::hasTable('webhooks') && Schema::hasColumn('webhooks', 'secret')) {
            DB::table('webhooks')
                ->select(['id', 'secret'])
                ->whereNotNull('secret')
                ->orderBy('id')
                ->chunkById(100, function ($rows): void {
                    foreach ($rows as $row) {
                        $plain = $this->tryDecrypt((string) $row->secret);
                        if ($plain !== null) {
                            DB::table('webhooks')
                                ->where('id', $row->id)
                                ->update(['secret' => mb_substr($plain, 0, 64)]);
                        }
                    }
                });

            Schema::table('webhooks', function (Blueprint $table): void {
                $table->string('secret', 64)->change();
            });
        }

        // Revertir empresas.ai_data_processing_consent
        if (Schema::hasTable('empresas') && Schema::hasColumn('empresas', 'ai_data_processing_consent')) {
            Schema::table('empresas', function (Blueprint $table): void {
                $table->dropColumn('ai_data_processing_consent');
            });
        }
    }

    private function isEncryptedString(string $value): bool
    {
        return $this->tryDecrypt($value) !== null;
    }

    private function tryDecrypt(string $value): ?string
    {
        try {
            return Crypt::decryptString($value);
        } catch (DecryptException|\Throwable) {
            return null;
        }
    }

    private function blindHash(string $plain): string
    {
        return hash_hmac('sha256', strtoupper(trim($plain)), (string) config('app.key'));
    }

    private function indexExists(string $table, string $indexName): bool
    {
        $driver = DB::getDriverName();

        if ($driver === 'mysql') {
            $exists = DB::select(
                'SELECT 1 FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND INDEX_NAME = ? LIMIT 1',
                [$table, $indexName]
            );

            return $exists !== [];
        }

        if ($driver === 'pgsql') {
            $exists = DB::select(
                'SELECT 1 FROM pg_indexes WHERE tablename = ? AND indexname = ? LIMIT 1',
                [$table, $indexName]
            );

            return $exists !== [];
        }

        if ($driver === 'sqlite') {
            $indexes = DB::select("PRAGMA index_list('{$table}')");
            foreach ($indexes as $idx) {
                if (($idx->name ?? null) === $indexName) {
                    return true;
                }
            }

            return false;
        }

        return false;
    }

    private function dropIndexIfExists(string $table, string $indexName, bool $isUnique): void
    {
        if (!$this->indexExists($table, $indexName)) {
            return;
        }

        Schema::table($table, function (Blueprint $blueprint) use ($indexName, $isUnique): void {
            if ($isUnique) {
                $blueprint->dropUnique($indexName);
            } else {
                $blueprint->dropIndex($indexName);
            }
        });
    }
};
