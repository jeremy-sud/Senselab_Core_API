<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * FASE 54 (SEC-07, SEC-18):
 * Añade aislamiento multi-inquilino (`empresa_id` + FK RESTRICT + índices compuestos)
 * y backfill portable (MySQL 8 / PostgreSQL 16 / SQLite) a `audit_logs`,
 * `gdpr_deletion_requests` y `data_retention_policies`.
 */
return new class () extends Migration {
    public function up(): void
    {
        $fallbackEmpresaId = Schema::hasTable('empresas')
            ? DB::table('empresas')->orderBy('id')->value('id')
            : null;
        $fallbackEmpresaId = $fallbackEmpresaId !== null ? (int) $fallbackEmpresaId : null;

        // 1. audit_logs
        if (Schema::hasTable('audit_logs') && !Schema::hasColumn('audit_logs', 'empresa_id')) {
            Schema::table('audit_logs', function (Blueprint $table): void {
                $table->unsignedInteger('empresa_id')->nullable()->after('id');
                $table->index(['empresa_id', 'created_at'], 'idx_audit_logs_empresa_created');
                $table->foreign('empresa_id', 'fk_audit_logs_empresa_id')
                    ->references('id')
                    ->on('empresas')
                    ->onDelete('restrict');
            });

            $this->backfillFromUserColumn('audit_logs', 'user_id', $fallbackEmpresaId);
        }

        // 2. gdpr_deletion_requests
        if (Schema::hasTable('gdpr_deletion_requests') && !Schema::hasColumn('gdpr_deletion_requests', 'empresa_id')) {
            Schema::table('gdpr_deletion_requests', function (Blueprint $table): void {
                $table->unsignedInteger('empresa_id')->nullable()->after('id');
                $table->index(['empresa_id', 'status'], 'idx_gdpr_requests_empresa_status');
                $table->foreign('empresa_id', 'fk_gdpr_requests_empresa_id')
                    ->references('id')
                    ->on('empresas')
                    ->onDelete('restrict');
            });

            $this->backfillFromUserColumn('gdpr_deletion_requests', 'user_id', $fallbackEmpresaId);
        }

        // 3. data_retention_policies
        if (Schema::hasTable('data_retention_policies') && !Schema::hasColumn('data_retention_policies', 'empresa_id')) {
            Schema::table('data_retention_policies', function (Blueprint $table): void {
                $table->unsignedInteger('empresa_id')->nullable()->after('id');
                $table->index(['empresa_id', 'table_name'], 'idx_retention_policies_empresa_table');
                $table->foreign('empresa_id', 'fk_retention_policies_empresa_id')
                    ->references('id')
                    ->on('empresas')
                    ->onDelete('restrict');
            });

            $this->backfillFromUserColumn('data_retention_policies', 'created_by', $fallbackEmpresaId);
        }
    }

    public function down(): void
    {
        $tables = [
            'data_retention_policies' => ['fk_retention_policies_empresa_id', 'idx_retention_policies_empresa_table'],
            'gdpr_deletion_requests' => ['fk_gdpr_requests_empresa_id', 'idx_gdpr_requests_empresa_status'],
            'audit_logs' => ['fk_audit_logs_empresa_id', 'idx_audit_logs_empresa_created'],
        ];

        foreach ($tables as $tableName => [$fkName, $indexName]) {
            if (!Schema::hasTable($tableName) || !Schema::hasColumn($tableName, 'empresa_id')) {
                continue;
            }

            try {
                Schema::table($tableName, function (Blueprint $table) use ($fkName): void {
                    $table->dropForeign($fkName);
                });
            } catch (\Throwable) {
                try {
                    Schema::table($tableName, function (Blueprint $table): void {
                        $table->dropForeign(['empresa_id']);
                    });
                } catch (\Throwable) {
                    // FK ya eliminada o inexistente
                }
            }

            try {
                Schema::table($tableName, function (Blueprint $table) use ($indexName): void {
                    $table->dropIndex($indexName);
                });
            } catch (\Throwable) {
                // Índice ya eliminado o inexistente
            }

            Schema::table($tableName, function (Blueprint $table): void {
                $table->dropColumn('empresa_id');
            });
        }
    }

    private function backfillFromUserColumn(string $table, string $userColumn, ?int $fallbackEmpresaId): void
    {
        if (!Schema::hasColumn($table, $userColumn)) {
            return;
        }

        DB::table($table)
            ->select(['id', $userColumn])
            ->whereNull('empresa_id')
            ->orderBy('id')
            ->chunkById(200, function ($rows) use ($table, $userColumn, $fallbackEmpresaId): void {
                $userIds = [];
                foreach ($rows as $row) {
                    $uid = $row->{$userColumn};
                    if ($uid !== null) {
                        $userIds[] = (int) $uid;
                    }
                }

                $userEmpresaMap = $userIds !== []
                    ? DB::table('usuarios')
                        ->whereIn('id', array_unique($userIds))
                        ->pluck('empresa_id', 'id')
                        ->all()
                    : [];

                foreach ($rows as $row) {
                    $uid = $row->{$userColumn};
                    $empresaId = ($uid !== null && isset($userEmpresaMap[(int) $uid]))
                        ? (int) $userEmpresaMap[(int) $uid]
                        : $fallbackEmpresaId;

                    if ($empresaId !== null) {
                        DB::table($table)
                            ->where('id', $row->id)
                            ->update(['empresa_id' => $empresaId]);
                    }
                }
            });
    }
};
