<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class () extends Migration {
    /**
     * FASE 70.2 — Cadena criptográfica tamper-evident CNPT en `audit_logs`.
     */
    public function up(): void
    {
        if (! Schema::hasTable('audit_logs')) {
            return;
        }

        Schema::table('audit_logs', function (Blueprint $table): void {
            if (! Schema::hasColumn('audit_logs', 'tenant_seq')) {
                $table->unsignedBigInteger('tenant_seq')->nullable();
            }
            if (! Schema::hasColumn('audit_logs', 'previous_hash')) {
                $table->char('previous_hash', 64)->nullable();
            }
            if (! Schema::hasColumn('audit_logs', 'entry_hash')) {
                $table->char('entry_hash', 64)->nullable();
            }
            if (! Schema::hasColumn('audit_logs', 'hash_algorithm')) {
                $table->string('hash_algorithm', 32)->default('hmac-sha256');
            }

            $table->index(['empresa_id', 'tenant_seq'], 'idx_audit_logs_empresa_seq');
            $table->index('entry_hash', 'idx_audit_logs_entry_hash');
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('audit_logs')) {
            return;
        }

        Schema::table('audit_logs', function (Blueprint $table): void {
            $table->dropIndex('idx_audit_logs_empresa_seq');
            $table->dropIndex('idx_audit_logs_entry_hash');

            $dropCols = array_values(array_filter(
                ['hash_algorithm', 'entry_hash', 'previous_hash', 'tenant_seq'],
                static fn (string $col): bool => Schema::hasColumn('audit_logs', $col)
            ));

            if ($dropCols !== []) {
                $table->dropColumn($dropCols);
            }
        });
    }
};
