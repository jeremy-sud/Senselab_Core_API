<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class () extends Migration {
    /**
     * Agrega columna empresa_id a cajas para cumplir con el trait BelongsToTenant (Regla 1).
     * Reversible en MySQL, PostgreSQL y SQLite.
     */
    public function up(): void
    {
        if (!Schema::hasTable('cajas') || Schema::hasColumn('cajas', 'empresa_id')) {
            return;
        }

        Schema::table('cajas', function (Blueprint $table) {
            $table->unsignedInteger('empresa_id')->nullable()->after('id');
            $table->index('empresa_id', 'cajas_empresa_id_index');
            $table->foreign('empresa_id')
                ->references('id')
                ->on('empresas')
                ->onDelete('cascade')
                ->onUpdate('cascade');
        });

        // Backfill portable compatible con MySQL, PostgreSQL y SQLite
        if (Schema::hasTable('sucursales')) {
            DB::statement(
                'UPDATE cajas
                 SET empresa_id = (
                     SELECT sucursales.empresa_id
                     FROM sucursales
                     WHERE sucursales.id = cajas.sucursal_id
                 )
                 WHERE empresa_id IS NULL AND sucursal_id IS NOT NULL'
            );
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (!Schema::hasTable('cajas') || !Schema::hasColumn('cajas', 'empresa_id')) {
            return;
        }

        try {
            Schema::table('cajas', function (Blueprint $table) {
                $table->dropForeign(['empresa_id']);
            });
        } catch (\Throwable) {
            try {
                Schema::table('cajas', function (Blueprint $table) {
                    $table->dropForeign('fk_cajas_empresa');
                });
            } catch (\Throwable) {
                // FK ya eliminada o no soportada
            }
        }

        try {
            Schema::table('cajas', function (Blueprint $table) {
                $table->dropIndex('cajas_empresa_id_index');
            });
        } catch (\Throwable) {
            // Índice ya eliminado
        }

        Schema::table('cajas', function (Blueprint $table) {
            $table->dropColumn('empresa_id');
        });
    }
};
