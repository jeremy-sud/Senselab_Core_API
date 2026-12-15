<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class () extends Migration {
    /**
     * FASE 56 (DOM-12 / FASE 26.1):
     * 1. Crea tabla paramétrica versionada por vigencia `parametros_planilla` (tasas CCSS, INS, LISR, prestaciones CR).
     * 2. Añade `empresa_id` + índice + FK RESTRICT a `nomina_empleados` (con backfill desde `periodos_nomina`/`empleados`).
     * 3. Amplía `deducciones_legales.porcentaje_base` a `decimal(5,3)` para tasas exactas como 10.667% / 4.167%.
     */
    public function up(): void
    {
        if (! Schema::hasTable('parametros_planilla')) {
            Schema::create('parametros_planilla', function (Blueprint $table): void {
                $table->id();
                $table->date('vigente_desde');
                $table->date('vigente_hasta')->nullable();
                $table->string('tipo', 40);
                $table->string('clave', 60);
                $table->string('nombre', 120);
                $table->decimal('porcentaje', 8, 4)->nullable();
                $table->decimal('monto_desde', 18, 2)->nullable();
                $table->decimal('monto_hasta', 18, 2)->nullable();
                $table->decimal('monto_fijo', 18, 2)->nullable();
                $table->unsignedSmallInteger('orden')->default(0);
                $table->text('descripcion')->nullable();
                $table->boolean('activo')->default(true);
                $table->timestamps();

                $table->unique(
                    ['vigente_desde', 'tipo', 'clave'],
                    'uq_parametros_planilla_vigencia_tipo_clave'
                );
                $table->index(['tipo', 'vigente_desde', 'activo'], 'idx_parametros_planilla_lookup');
            });
        }

        if (Schema::hasTable('nomina_empleados') && ! Schema::hasColumn('nomina_empleados', 'empresa_id')) {
            Schema::table('nomina_empleados', function (Blueprint $table): void {
                $table->unsignedInteger('empresa_id')->nullable()->after('id');
                $table->index('empresa_id', 'idx_nomina_empleados_empresa_id');
                $table->foreign('empresa_id', 'fk_nomina_empleados_empresa_id')
                    ->references('id')
                    ->on('empresas')
                    ->onDelete('restrict');
            });

            // Backfill portable (MySQL 8, PostgreSQL 16, SQLite) desde periodos_nomina o empleados
            $rows = DB::table('nomina_empleados')
                ->whereNull('empresa_id')
                ->select(['id', 'periodo_nomina_id', 'empleado_id'])
                ->get();

            foreach ($rows as $row) {
                $empresaId = DB::table('periodos_nomina')
                    ->where('id', $row->periodo_nomina_id)
                    ->value('empresa_id');

                if ($empresaId === null) {
                    $empresaId = DB::table('empleados')
                        ->where('id', $row->empleado_id)
                        ->value('empresa_id');
                }

                if ($empresaId !== null) {
                    DB::table('nomina_empleados')
                        ->where('id', $row->id)
                        ->update(['empresa_id' => (int) $empresaId]);
                }
            }
        }

        if (Schema::hasTable('deducciones_legales') && Schema::hasColumn('deducciones_legales', 'porcentaje_base')) {
            Schema::table('deducciones_legales', function (Blueprint $table): void {
                $table->decimal('porcentaje_base', 6, 3)->nullable()->change();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('deducciones_legales') && Schema::hasColumn('deducciones_legales', 'porcentaje_base')) {
            Schema::table('deducciones_legales', function (Blueprint $table): void {
                $table->decimal('porcentaje_base', 5, 2)->nullable()->change();
            });
        }

        if (Schema::hasTable('nomina_empleados') && Schema::hasColumn('nomina_empleados', 'empresa_id')) {
            Schema::table('nomina_empleados', function (Blueprint $table): void {
                if (DB::getDriverName() === 'sqlite') {
                    $table->dropForeign(['empresa_id']);
                } else {
                    $table->dropForeign('fk_nomina_empleados_empresa_id');
                }
                $table->dropIndex('idx_nomina_empleados_empresa_id');
                $table->dropColumn('empresa_id');
            });
        }

        Schema::dropIfExists('parametros_planilla');
    }
};
