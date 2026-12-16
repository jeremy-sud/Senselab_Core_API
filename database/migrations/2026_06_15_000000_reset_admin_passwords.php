<?php

use Illuminate\Database\Migrations\Migration;

return new class () extends Migration {
    /**
     * Run the migrations.
     *
     * FASE 46 Security Hardening:
     * Esta migración histórica restablecía contraseñas de administradores con valores literales.
     * Se neutraliza a no-op preservando su nombre para mantener intacto el historial de la tabla
     * `migrations` en producción. Utilice `php artisan senselab:admin-reset-password <email>` para
     * restablecer credenciales administrativas de forma segura.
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
        // No operation needed.
    }
};
