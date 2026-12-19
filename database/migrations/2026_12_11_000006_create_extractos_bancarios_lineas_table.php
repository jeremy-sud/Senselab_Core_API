<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * FASE 49 (DOM-07 y DOM-08):
 * 1. Crea `extractos_bancarios_lineas` para almacenar las líneas importadas desde extractos
 *    bancarios CSV de forma separada a `movimientos_bancarios` (eliminando la auto-conciliación).
 * 2. Añade campos fiscales DGT v4.4 en `comprobantes_recibidos_electronicos` (`condicion_impuesto`,
 *    `monto_impuesto_acreditable`, `tipo_cambio`) requeridos para liquidación exacta del IVA D-104.
 */
return new class () extends Migration {
    public function up(): void
    {
        if (!Schema::hasTable('extractos_bancarios_lineas')) {
            Schema::create('extractos_bancarios_lineas', function (Blueprint $table) {
                $table->id();
                $table->unsignedInteger('empresa_id');
                $table->unsignedBigInteger('cuenta_bancaria_id');
                $table->unsignedBigInteger('conciliacion_bancaria_id')->nullable();
                $table->unsignedBigInteger('movimiento_bancario_id')->nullable();
                $table->string('banco', 32)->default('SINPE');
                $table->date('fecha_movimiento');
                $table->string('tipo_movimiento', 40);
                $table->string('numero_referencia', 50)->nullable();
                $table->string('descripcion', 255);
                $table->decimal('monto', 18, 2);
                $table->unsignedInteger('line_seq')->default(1);
                $table->char('dedupe_hash', 64);
                $table->boolean('conciliado')->default(false);
                $table->date('fecha_conciliacion')->nullable();
                $table->timestamps();

                $table->unique(
                    ['empresa_id', 'cuenta_bancaria_id', 'dedupe_hash'],
                    'uq_extracto_linea_dedupe'
                );
                $table->index(
                    ['empresa_id', 'cuenta_bancaria_id', 'fecha_movimiento'],
                    'idx_extracto_linea_cuenta_fecha'
                );
                $table->index(['cuenta_bancaria_id', 'conciliado'], 'idx_extracto_linea_conciliado');

                $table->foreign('empresa_id', 'fk_extracto_linea_empresa')
                    ->references('id')->on('empresas')->onDelete('restrict');
                $table->foreign('cuenta_bancaria_id', 'fk_extracto_linea_cuenta')
                    ->references('id')->on('cuentas_bancarias')->onDelete('restrict');
                $table->foreign('conciliacion_bancaria_id', 'fk_extracto_linea_conciliacion')
                    ->references('id')->on('conciliaciones_bancarias')->onDelete('set null');
                $table->foreign('movimiento_bancario_id', 'fk_extracto_linea_movimiento')
                    ->references('id')->on('movimientos_bancarios')->onDelete('set null');
            });
        }

        if (Schema::hasTable('comprobantes_recibidos_electronicos')) {
            Schema::table('comprobantes_recibidos_electronicos', function (Blueprint $table) {
                if (!Schema::hasColumn('comprobantes_recibidos_electronicos', 'condicion_impuesto')) {
                    $table->string('condicion_impuesto', 2)
                        ->default('01')
                        ->after('moneda')
                        ->comment('DGT v4.4: 01=Crédito total, 02=Crédito parcial, 03=Bienes capital, 04=Gasto no genera crédito, 05=Proporcionalidad');
                }
                if (!Schema::hasColumn('comprobantes_recibidos_electronicos', 'monto_impuesto_acreditable')) {
                    $table->decimal('monto_impuesto_acreditable', 18, 2)
                        ->nullable()
                        ->after('monto_impuesto')
                        ->comment('Monto de IVA efectivamente acreditable (crédito parcial / proporcionalidad)');
                }
                if (!Schema::hasColumn('comprobantes_recibidos_electronicos', 'tipo_cambio')) {
                    $table->decimal('tipo_cambio', 18, 5)
                        ->default(1.00000)
                        ->after('moneda')
                        ->comment('Tipo de cambio a CRC en la fecha de emisión');
                }
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('comprobantes_recibidos_electronicos')) {
            Schema::table('comprobantes_recibidos_electronicos', function (Blueprint $table) {
                $cols = array_filter(
                    ['condicion_impuesto', 'monto_impuesto_acreditable', 'tipo_cambio'],
                    static fn (string $c): bool => Schema::hasColumn('comprobantes_recibidos_electronicos', $c)
                );
                if ($cols !== []) {
                    $table->dropColumn($cols);
                }
            });
        }

        Schema::dropIfExists('extractos_bancarios_lineas');
    }
};
