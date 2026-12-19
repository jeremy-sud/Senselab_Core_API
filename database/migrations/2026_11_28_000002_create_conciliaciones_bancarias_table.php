<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class () extends Migration {
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('conciliaciones_bancarias', function (Blueprint $table) {
            $table->id();
            $table->unsignedInteger('empresa_id');
            $table->unsignedBigInteger('cuenta_bancaria_id');
            $table->unsignedInteger('usuario_id')->nullable();
            $table->string('banco', 32)->default('SINPE');
            $table->date('periodo_inicio');
            $table->date('periodo_fin');
            $table->decimal('saldo_banco', 15, 2)->default(0.00);
            $table->decimal('saldo_libros', 15, 2)->default(0.00);
            $table->decimal('diferencia', 15, 2)->default(0.00);
            $table->unsignedInteger('total_extracto')->default(0);
            $table->unsignedInteger('total_conciliados')->default(0);
            $table->unsignedInteger('total_pendientes')->default(0);
            $table->string('estado', 32)->default('en_proceso');
            $table->json('resumen_matching')->nullable();
            $table->timestamps();

            $table->foreign('empresa_id')->references('id')->on('empresas')->onDelete('cascade');
            $table->foreign('cuenta_bancaria_id')->references('id')->on('cuentas_bancarias')->onDelete('cascade');
            $table->foreign('usuario_id')->references('id')->on('usuarios')->onDelete('set null');

            $table->index(['empresa_id', 'cuenta_bancaria_id'], 'idx_concil_empresa_cuenta');
            $table->index(['empresa_id', 'estado'], 'idx_concil_empresa_estado');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('conciliaciones_bancarias');
    }
};
