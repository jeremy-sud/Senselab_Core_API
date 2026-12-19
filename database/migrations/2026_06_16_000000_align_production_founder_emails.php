<?php

use Illuminate\Database\Migrations\Migration;

return new class () extends Migration {
    /**
     * Run the migrations.
     *
     * FASE 46 Security Hardening:
     * Migración histórica neutralizada a no-op para eliminar hashes de contraseñas
     * hardcodeadas del código fuente preservando compatibilidad con el registro de
     * migraciones aplicadas en producción.
     * Para rotación segura de credenciales use `php artisan senselab:admin-reset-password`.
     */
    public function up(): void
    {
        // Intencionalmente no-op tras remediación de seguridad FASE 46 (v5.7.0).
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        // No rollback required.
    }
};
