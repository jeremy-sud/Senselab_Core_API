<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * FASE 68.3: Circuit breaker por endpoint de webhooks (auto-pausa tras >= 10 fallos consecutivos).
 *
 * Reversible y portable entre MySQL 8.0, PostgreSQL 16 y SQLite.
 */
return new class () extends Migration {
    public function up(): void
    {
        if (! Schema::hasTable('webhooks')) {
            return;
        }

        Schema::table('webhooks', function (Blueprint $table): void {
            if (! Schema::hasColumn('webhooks', 'consecutive_failures')) {
                $table->unsignedSmallInteger('consecutive_failures')->default(0)->after('activo');
            }
            if (! Schema::hasColumn('webhooks', 'auto_paused_at')) {
                $table->timestamp('auto_paused_at')->nullable()->after('consecutive_failures');
            }
            if (! Schema::hasColumn('webhooks', 'last_failure_at')) {
                $table->timestamp('last_failure_at')->nullable()->after('auto_paused_at');
            }
            if (! Schema::hasColumn('webhooks', 'last_failure_reason')) {
                $table->string('last_failure_reason', 500)->nullable()->after('last_failure_at');
            }
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('webhooks')) {
            return;
        }

        $columns = [
            'consecutive_failures',
            'auto_paused_at',
            'last_failure_at',
            'last_failure_reason',
        ];

        $toDrop = array_values(array_filter(
            $columns,
            static fn (string $col): bool => Schema::hasColumn('webhooks', $col)
        ));

        if ($toDrop !== []) {
            Schema::table('webhooks', function (Blueprint $table) use ($toDrop): void {
                $table->dropColumn($toDrop);
            });
        }
    }
};
