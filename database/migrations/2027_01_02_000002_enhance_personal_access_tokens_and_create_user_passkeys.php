<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class () extends Migration {
    /**
     * FASE 70.3 — Metadatos de sesión multi-dispositivo + Step-Up en `personal_access_tokens`
     * y tabla `user_passkeys` para WebAuthn/FIDO2 multi-tenant.
     */
    public function up(): void
    {
        if (Schema::hasTable('personal_access_tokens')) {
            Schema::table('personal_access_tokens', function (Blueprint $table): void {
                if (! Schema::hasColumn('personal_access_tokens', 'device_name')) {
                    $table->string('device_name', 120)->nullable();
                }
                if (! Schema::hasColumn('personal_access_tokens', 'ip_address')) {
                    $table->string('ip_address', 45)->nullable();
                }
                if (! Schema::hasColumn('personal_access_tokens', 'user_agent')) {
                    $table->string('user_agent', 512)->nullable();
                }
                if (! Schema::hasColumn('personal_access_tokens', 'step_up_verified_at')) {
                    $table->timestamp('step_up_verified_at')->nullable();
                }
            });
        }

        if (! Schema::hasTable('user_passkeys')) {
            Schema::create('user_passkeys', function (Blueprint $table): void {
                $table->id();
                $table->unsignedInteger('empresa_id');
                $table->unsignedInteger('usuario_id');
                $table->string('name', 120);
                $table->string('credential_id', 512);
                $table->char('credential_id_hash', 64)->unique();
                $table->text('public_key_pem');
                $table->smallInteger('cose_algorithm')->default(-7);
                $table->unsignedBigInteger('sign_count')->default(0);
                $table->string('aaguid', 64)->nullable();
                $table->json('transports')->nullable();
                $table->boolean('backup_eligible')->default(false);
                $table->boolean('backup_state')->default(false);
                $table->timestamp('last_used_at')->nullable();
                $table->timestamps();

                $table->foreign('empresa_id')->references('id')->on('empresas')->onDelete('cascade');
                $table->foreign('usuario_id')->references('id')->on('usuarios')->onDelete('cascade');
                $table->index(['empresa_id', 'usuario_id'], 'idx_user_passkeys_empresa_usuario');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('user_passkeys');

        if (Schema::hasTable('personal_access_tokens')) {
            Schema::table('personal_access_tokens', function (Blueprint $table): void {
                $dropCols = array_values(array_filter(
                    ['step_up_verified_at', 'user_agent', 'ip_address', 'device_name'],
                    static fn (string $col): bool => Schema::hasColumn('personal_access_tokens', $col)
                ));

                if ($dropCols !== []) {
                    $table->dropColumn($dropCols);
                }
            });
        }
    }
};
