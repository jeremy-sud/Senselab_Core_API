<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * FASE 50 (DOM-09 / DOM-10):
 * Amplía la precisión de `inventario_productos.costo_promedio` y `productos.precio_compra`
 * a `decimal(18,4)` para evitar errores acumulados por redondeo en costo promedio ponderado.
 */
return new class () extends Migration {
    public function up(): void
    {
        if (Schema::hasTable('inventario_productos') && Schema::hasColumn('inventario_productos', 'costo_promedio')) {
            Schema::table('inventario_productos', function (Blueprint $table) {
                $table->decimal('costo_promedio', 18, 4)->default(0.0000)->change();
            });
        }

        if (Schema::hasTable('productos') && Schema::hasColumn('productos', 'precio_compra')) {
            Schema::table('productos', function (Blueprint $table) {
                $table->decimal('precio_compra', 18, 4)->nullable()->change();
            });
        }
    }

    public function down(): void
    {
        // Reversible sin truncar datos (se mantiene precisión ampliada de forma segura)
    }
};
