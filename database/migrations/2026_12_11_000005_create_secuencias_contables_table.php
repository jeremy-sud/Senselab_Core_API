<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * FASE 49 (DOM-06):
 * Tabla de secuencias contables atómicas por empresa y año fiscal para garantizar
 * numeración correlativa sin colisiones bajo concurrencia vía SELECT ... FOR UPDATE.
 */
return new class () extends Migration {
    public function up(): void
    {
        if (Schema::hasTable('secuencias_contables')) {
            return;
        }

        Schema::create('secuencias_contables', function (Blueprint $table) {
            $table->id();
            $table->unsignedInteger('empresa_id');
            $table->unsignedSmallInteger('anio');
            $table->unsignedBigInteger('ultimo_numero')->default(0);
            $table->timestamps();

            $table->unique(['empresa_id', 'anio'], 'uq_secuencias_contables_empresa_anio');
            $table->foreign('empresa_id', 'fk_secuencias_contables_empresa')
                ->references('id')
                ->on('empresas')
                ->onDelete('restrict');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('secuencias_contables');
    }
};
