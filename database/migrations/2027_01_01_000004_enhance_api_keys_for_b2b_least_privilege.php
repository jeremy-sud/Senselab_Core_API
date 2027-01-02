<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * FASE 69.1: API Keys B2B con least-privilege, expiración, allowlist IP/CIDR,
 * actor auditable y rotación dual sin corte (`grace_until` + `rotated_from_id`).
 *
 * Reversible y portable entre MySQL 8.0, PostgreSQL 16 y SQLite.
 */
return new class () extends Migration {
    public function up(): void
    {
        if (! Schema::hasTable('api_keys')) {
            return;
        }

        Schema::table('api_keys', function (Blueprint $table): void {
            if (! Schema::hasColumn('api_keys', 'scopes')) {
                $table->json('scopes')->nullable()->after('environment');
            }
            if (! Schema::hasColumn('api_keys', 'expires_at')) {
                $table->timestamp('expires_at')->nullable()->after('scopes');
            }
            if (! Schema::hasColumn('api_keys', 'allowed_ips')) {
                $table->json('allowed_ips')->nullable()->after('expires_at');
            }
            if (! Schema::hasColumn('api_keys', 'rotated_from_id')) {
                $table->unsignedInteger('rotated_from_id')->nullable()->after('allowed_ips');
            }
            if (! Schema::hasColumn('api_keys', 'grace_until')) {
                $table->timestamp('grace_until')->nullable()->after('rotated_from_id');
            }
            if (! Schema::hasColumn('api_keys', 'created_by_usuario_id')) {
                $table->unsignedInteger('created_by_usuario_id')->nullable()->after('grace_until');
            }
        });

        $isSqlite = DB::getDriverName() === 'sqlite';
        $existingFks = $isSqlite ? [] : array_column(Schema::getForeignKeys('api_keys'), 'name');
        $existingIndexes = array_column(Schema::getIndexes('api_keys'), 'name');

        Schema::table('api_keys', function (Blueprint $table) use ($isSqlite, $existingFks, $existingIndexes): void {
            if (! $isSqlite && ! in_array('api_keys_rotated_from_fk', $existingFks, true)) {
                $table->foreign('rotated_from_id', 'api_keys_rotated_from_fk')
                    ->references('id')
                    ->on('api_keys')
                    ->onDelete('set null');
            }
            if (! $isSqlite && ! in_array('api_keys_created_by_usuario_fk', $existingFks, true) && Schema::hasTable('usuarios')) {
                $table->foreign('created_by_usuario_id', 'api_keys_created_by_usuario_fk')
                    ->references('id')
                    ->on('usuarios')
                    ->onDelete('set null');
            }
            if (! in_array('idx_api_keys_expires_at', $existingIndexes, true)) {
                $table->index('expires_at', 'idx_api_keys_expires_at');
            }
            if (! in_array('idx_api_keys_grace_until', $existingIndexes, true)) {
                $table->index('grace_until', 'idx_api_keys_grace_until');
            }
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('api_keys')) {
            return;
        }

        $isSqlite = DB::getDriverName() === 'sqlite';
        $existingFks = $isSqlite ? [] : array_column(Schema::getForeignKeys('api_keys'), 'name');
        $existingIndexes = array_column(Schema::getIndexes('api_keys'), 'name');

        Schema::table('api_keys', function (Blueprint $table) use ($isSqlite, $existingFks, $existingIndexes): void {
            if (! $isSqlite && in_array('api_keys_rotated_from_fk', $existingFks, true)) {
                $table->dropForeign('api_keys_rotated_from_fk');
            }
            if (! $isSqlite && in_array('api_keys_created_by_usuario_fk', $existingFks, true)) {
                $table->dropForeign('api_keys_created_by_usuario_fk');
            }
            if (in_array('idx_api_keys_expires_at', $existingIndexes, true)) {
                $table->dropIndex('idx_api_keys_expires_at');
            }
            if (in_array('idx_api_keys_grace_until', $existingIndexes, true)) {
                $table->dropIndex('idx_api_keys_grace_until');
            }
        });

        $columns = [
            'expires_at',
            'allowed_ips',
            'rotated_from_id',
            'grace_until',
            'created_by_usuario_id',
        ];

        $toDrop = array_values(array_filter(
            $columns,
            static fn (string $col): bool => Schema::hasColumn('api_keys', $col)
        ));

        if ($toDrop !== []) {
            Schema::table('api_keys', function (Blueprint $table) use ($toDrop): void {
                $table->dropColumn($toDrop);
            });
        }
    }
};
