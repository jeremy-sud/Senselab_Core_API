<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Doble factor de autenticación (TOTP, RFC 6238) por usuario.
 *
 * - mfa_secret:          secreto TOTP en base32, cifrado a nivel de aplicación (cast "encrypted").
 * - mfa_enabled:         true solo después de confirmar un código válido durante el enrolamiento.
 * - mfa_confirmed_at:    momento de la confirmación.
 * - mfa_recovery_codes:  hashes SHA-256 de los códigos de recuperación vigentes (cast "encrypted:array").
 * - mfa_last_used_step:  último intervalo TOTP aceptado; impide reutilizar un mismo código (replay).
 */
return new class () extends Migration {
    public function up(): void
    {
        Schema::table('usuarios', function (Blueprint $table) {
            $table->text('mfa_secret')->nullable()->after('password_hash');
            $table->boolean('mfa_enabled')->default(false)->after('mfa_secret');
            $table->timestamp('mfa_confirmed_at')->nullable()->after('mfa_enabled');
            $table->text('mfa_recovery_codes')->nullable()->after('mfa_confirmed_at');
            $table->unsignedBigInteger('mfa_last_used_step')->nullable()->after('mfa_recovery_codes');
        });
    }

    public function down(): void
    {
        Schema::table('usuarios', function (Blueprint $table) {
            $table->dropColumn([
                'mfa_secret',
                'mfa_enabled',
                'mfa_confirmed_at',
                'mfa_recovery_codes',
                'mfa_last_used_step',
            ]);
        });
    }
};
