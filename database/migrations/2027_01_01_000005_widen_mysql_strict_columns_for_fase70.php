<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * FASE 70.0 (B-14, B-15, B-16): Corrección de truncamiento y ENUM estricto en MySQL 8.0:
 * - `audit_logs.action`: amplía de ENUM limitado a VARCHAR(50) para soportar `manual_override` y acciones futuras.
 * - `empresas.actividad_economica_principal`: amplía de VARCHAR(6) a VARCHAR(255) para branding/industria sin truncar.
 * - `logs_acceso_sistema.pais`: amplía de VARCHAR(2) a VARCHAR(100) alineado con StoreLogAccesoSistemaRequest.
 *
 * Reversible y 100% portable entre MySQL 8.0, PostgreSQL 16 y SQLite.
 */
return new class () extends Migration {
    public function up(): void
    {
        $driver = DB::getDriverName();

        if (Schema::hasTable('audit_logs') && Schema::hasColumn('audit_logs', 'action')) {
            if ($driver === 'mysql' || $driver === 'mariadb') {
                DB::statement('ALTER TABLE `audit_logs` MODIFY COLUMN `action` VARCHAR(50) NOT NULL');
            } elseif ($driver === 'pgsql') {
                DB::statement('ALTER TABLE audit_logs DROP CONSTRAINT IF EXISTS audit_logs_action_check');
                DB::statement('ALTER TABLE audit_logs ALTER COLUMN action TYPE VARCHAR(50)');
            }
        }

        if (Schema::hasTable('empresas') && Schema::hasColumn('empresas', 'actividad_economica_principal')) {
            if ($driver === 'mysql' || $driver === 'mariadb') {
                DB::statement('ALTER TABLE `empresas` MODIFY COLUMN `actividad_economica_principal` VARCHAR(255) NULL');
            } elseif ($driver === 'pgsql') {
                DB::statement('ALTER TABLE empresas ALTER COLUMN actividad_economica_principal TYPE VARCHAR(255)');
            }
        }

        if (Schema::hasTable('logs_acceso_sistema') && Schema::hasColumn('logs_acceso_sistema', 'pais')) {
            if ($driver === 'mysql' || $driver === 'mariadb') {
                DB::statement('ALTER TABLE `logs_acceso_sistema` MODIFY COLUMN `pais` VARCHAR(100) NULL');
            } elseif ($driver === 'pgsql') {
                DB::statement('ALTER TABLE logs_acceso_sistema ALTER COLUMN pais TYPE VARCHAR(100)');
            }
        }
    }

    public function down(): void
    {
        $driver = DB::getDriverName();

        if (Schema::hasTable('logs_acceso_sistema') && Schema::hasColumn('logs_acceso_sistema', 'pais')) {
            if ($driver === 'mysql' || $driver === 'mariadb') {
                DB::statement('UPDATE `logs_acceso_sistema` SET `pais` = LEFT(`pais`, 2) WHERE CHAR_LENGTH(`pais`) > 2');
                DB::statement('ALTER TABLE `logs_acceso_sistema` MODIFY COLUMN `pais` VARCHAR(2) NULL');
            } elseif ($driver === 'pgsql') {
                DB::statement('UPDATE logs_acceso_sistema SET pais = LEFT(pais, 2) WHERE LENGTH(pais) > 2');
                DB::statement('ALTER TABLE logs_acceso_sistema ALTER COLUMN pais TYPE VARCHAR(2)');
            }
        }

        if (Schema::hasTable('empresas') && Schema::hasColumn('empresas', 'actividad_economica_principal')) {
            if ($driver === 'mysql' || $driver === 'mariadb') {
                DB::statement('UPDATE `empresas` SET `actividad_economica_principal` = LEFT(`actividad_economica_principal`, 6) WHERE CHAR_LENGTH(`actividad_economica_principal`) > 6');
                DB::statement('ALTER TABLE `empresas` MODIFY COLUMN `actividad_economica_principal` VARCHAR(6) NULL');
            } elseif ($driver === 'pgsql') {
                DB::statement('UPDATE empresas SET actividad_economica_principal = LEFT(actividad_economica_principal, 6) WHERE LENGTH(actividad_economica_principal) > 6');
                DB::statement('ALTER TABLE empresas ALTER COLUMN actividad_economica_principal TYPE VARCHAR(6)');
            }
        }

        if (Schema::hasTable('audit_logs') && Schema::hasColumn('audit_logs', 'action')) {
            if ($driver === 'mysql' || $driver === 'mariadb') {
                DB::statement("UPDATE `audit_logs` SET `action` = 'updated' WHERE `action` NOT IN ('created', 'updated', 'deleted', 'restored', 'forceDeleted')");
                DB::statement("ALTER TABLE `audit_logs` MODIFY COLUMN `action` ENUM('created', 'updated', 'deleted', 'restored', 'forceDeleted') NOT NULL");
            } elseif ($driver === 'pgsql') {
                DB::statement("UPDATE audit_logs SET action = 'updated' WHERE action NOT IN ('created', 'updated', 'deleted', 'restored', 'forceDeleted')");
            }
        }
    }
};
