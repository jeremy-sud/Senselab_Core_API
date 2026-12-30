<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * FASE 67.1 (B-01): Reconciliación del esquema `comprobantes_recibidos_electronicos`
 * y soporte persistente completo para `MensajeReceptor` DGT v4.4 (tipos 05/06/07).
 *
 * Reversible y 100% portable entre MySQL 8.0, PostgreSQL 16 y SQLite.
 */
return new class () extends Migration {
    public function up(): void
    {
        if (! Schema::hasTable('comprobantes_recibidos_electronicos')) {
            return;
        }

        Schema::table('comprobantes_recibidos_electronicos', function (Blueprint $table): void {
            if (! Schema::hasColumn('comprobantes_recibidos_electronicos', 'confirmado_usuario')) {
                $table->unsignedTinyInteger('confirmado_usuario')->default(0)->after('contabilizado');
            }
            if (! Schema::hasColumn('comprobantes_recibidos_electronicos', 'fecha_confirmacion_usuario')) {
                $table->timestamp('fecha_confirmacion_usuario')->nullable()->after('confirmado_usuario');
            }
            if (! Schema::hasColumn('comprobantes_recibidos_electronicos', 'usuario_confirmacion_id')) {
                $table->unsignedInteger('usuario_confirmacion_id')->nullable()->after('fecha_confirmacion_usuario');
            }
            if (! Schema::hasColumn('comprobantes_recibidos_electronicos', 'entrada_inventario_id')) {
                $table->unsignedInteger('entrada_inventario_id')->nullable()->after('proveedor_id');
            }
            if (! Schema::hasColumn('comprobantes_recibidos_electronicos', 'tipo_mensaje_receptor')) {
                $table->string('tipo_mensaje_receptor', 2)->nullable()->after('mensaje_hacienda');
            }
            if (! Schema::hasColumn('comprobantes_recibidos_electronicos', 'consecutivo_receptor')) {
                $table->string('consecutivo_receptor', 20)->nullable()->after('tipo_mensaje_receptor');
            }
            if (! Schema::hasColumn('comprobantes_recibidos_electronicos', 'codigo_actividad_receptor')) {
                $table->string('codigo_actividad_receptor', 6)->nullable()->after('consecutivo_receptor');
            }
            if (! Schema::hasColumn('comprobantes_recibidos_electronicos', 'monto_total_gasto_aplicable')) {
                $table->decimal('monto_total_gasto_aplicable', 18, 2)->nullable()->after('monto_impuesto');
            }
            if (! Schema::hasColumn('comprobantes_recibidos_electronicos', 'xml_mensaje_receptor')) {
                $table->longText('xml_mensaje_receptor')->nullable()->after('xml_original');
            }
            if (! Schema::hasColumn('comprobantes_recibidos_electronicos', 'xml_mensaje_receptor_firmado')) {
                $table->longText('xml_mensaje_receptor_firmado')->nullable()->after('xml_mensaje_receptor');
            }
            if (! Schema::hasColumn('comprobantes_recibidos_electronicos', 'xml_respuesta_hacienda')) {
                $table->longText('xml_respuesta_hacienda')->nullable()->after('xml_mensaje_receptor_firmado');
            }
            if (! Schema::hasColumn('comprobantes_recibidos_electronicos', 'estado_hacienda')) {
                $table->string('estado_hacienda', 50)->nullable()->after('estado_validacion');
            }
            if (! Schema::hasColumn('comprobantes_recibidos_electronicos', 'fecha_respuesta_hacienda')) {
                $table->timestamp('fecha_respuesta_hacienda')->nullable()->after('estado_hacienda');
            }
            if (! Schema::hasColumn('comprobantes_recibidos_electronicos', 'fecha_limite_aceptacion')) {
                $table->date('fecha_limite_aceptacion')->nullable()->after('fecha_emision');
            }
        });

        // Índices y claves foráneas defensivas (SQLite no soporta DROP FOREIGN KEY al revertir ALTER TABLE)
        $isSqlite = DB::getDriverName() === 'sqlite';
        $existingFks = $isSqlite ? [] : array_column(Schema::getForeignKeys('comprobantes_recibidos_electronicos'), 'name');
        $existingIndexes = array_column(Schema::getIndexes('comprobantes_recibidos_electronicos'), 'name');

        Schema::table('comprobantes_recibidos_electronicos', function (Blueprint $table) use ($isSqlite, $existingFks, $existingIndexes): void {
            if (! $isSqlite && ! in_array('cre_usuario_confirmacion_fk', $existingFks, true) && Schema::hasTable('usuarios')) {
                $table->foreign('usuario_confirmacion_id', 'cre_usuario_confirmacion_fk')
                    ->references('id')
                    ->on('usuarios')
                    ->onDelete('set null');
            }
            if (! $isSqlite && ! in_array('cre_entrada_inventario_fk', $existingFks, true) && Schema::hasTable('entradas_inventario')) {
                $table->foreign('entrada_inventario_id', 'cre_entrada_inventario_fk')
                    ->references('id')
                    ->on('entradas_inventario')
                    ->onDelete('set null');
            }
            if (! in_array('cre_empresa_confirmado_idx', $existingIndexes, true)) {
                $table->index(['empresa_id', 'confirmado_usuario'], 'cre_empresa_confirmado_idx');
            }
            if (! in_array('cre_empresa_limite_idx', $existingIndexes, true)) {
                $table->index(['empresa_id', 'fecha_limite_aceptacion'], 'cre_empresa_limite_idx');
            }
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('comprobantes_recibidos_electronicos')) {
            return;
        }

        $isSqlite = DB::getDriverName() === 'sqlite';
        $existingFks = $isSqlite ? [] : array_column(Schema::getForeignKeys('comprobantes_recibidos_electronicos'), 'name');
        $existingIndexes = array_column(Schema::getIndexes('comprobantes_recibidos_electronicos'), 'name');

        Schema::table('comprobantes_recibidos_electronicos', function (Blueprint $table) use ($isSqlite, $existingFks, $existingIndexes): void {
            if (! $isSqlite && in_array('cre_usuario_confirmacion_fk', $existingFks, true)) {
                $table->dropForeign('cre_usuario_confirmacion_fk');
            }
            if (! $isSqlite && in_array('cre_entrada_inventario_fk', $existingFks, true)) {
                $table->dropForeign('cre_entrada_inventario_fk');
            }
            if (in_array('cre_empresa_confirmado_idx', $existingIndexes, true)) {
                $table->dropIndex('cre_empresa_confirmado_idx');
            }
            if (in_array('cre_empresa_limite_idx', $existingIndexes, true)) {
                $table->dropIndex('cre_empresa_limite_idx');
            }
        });

        $columns = [
            'confirmado_usuario',
            'fecha_confirmacion_usuario',
            'usuario_confirmacion_id',
            'entrada_inventario_id',
            'tipo_mensaje_receptor',
            'consecutivo_receptor',
            'codigo_actividad_receptor',
            'monto_total_gasto_aplicable',
            'xml_mensaje_receptor',
            'xml_mensaje_receptor_firmado',
            'xml_respuesta_hacienda',
            'estado_hacienda',
            'fecha_respuesta_hacienda',
            'fecha_limite_aceptacion',
        ];

        $toDrop = array_values(array_filter(
            $columns,
            static fn (string $col): bool => Schema::hasColumn('comprobantes_recibidos_electronicos', $col)
        ));

        if ($toDrop !== []) {
            Schema::table('comprobantes_recibidos_electronicos', function (Blueprint $table) use ($toDrop): void {
                $table->dropColumn($toDrop);
            });
        }
    }
};
