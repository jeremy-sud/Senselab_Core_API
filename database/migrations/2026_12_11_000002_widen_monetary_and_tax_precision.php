<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * FASE 48 (DB-03, DB-03b):
 * - Amplía las columnas monetarias decimal(10,2) y decimal(12,2) a decimal(18,2)
 *   para soportar montos en colones CRC ≥ ₡100,000,000.00 sin desbordamiento (Error 1264).
 * - Fija default 'CRC' en pagos.moneda.
 * - Amplía porcentajes/tarifas en tablas fe_* de decimal(4,2) a decimal(5,2)
 *   para permitir exoneraciones del 100.00%.
 *
 * Nota: Migración intencionalmente forward-only para la ampliación de precisión;
 * reducir columnas monetarias en down() truncaría datos reales en producción.
 */
return new class () extends Migration {
    public function up(): void
    {
        $driver = Schema::getConnection()->getDriverName();

        // En SQLite los valores numéricos no tienen techo fijo de dígitos (NUMERIC dinámico),
        // pero sí actualizamos pagos.moneda default a 'CRC' y aplicamos cambios de precisión en MySQL/PostgreSQL.
        if (Schema::hasTable('pagos')) {
            Schema::table('pagos', function (Blueprint $table) use ($driver) {
                if ($driver !== 'sqlite' && Schema::hasColumn('pagos', 'monto')) {
                    $table->decimal('monto', 18, 2)->change();
                }
                if (Schema::hasColumn('pagos', 'moneda')) {
                    $table->string('moneda', 3)->default('CRC')->change();
                }
            });
        }

        if ($driver === 'sqlite') {
            return;
        }

        if (Schema::hasTable('ventas')) {
            Schema::table('ventas', function (Blueprint $table) {
                foreach ([
                    'subtotal_bruto_total',
                    'monto_descuento_total',
                    'subtotal_neto_total',
                    'monto_impuesto_total',
                    'monto_total_venta',
                ] as $col) {
                    if (Schema::hasColumn('ventas', $col)) {
                        $table->decimal($col, 18, 2)->default(0.00)->change();
                    }
                }
            });
        }

        if (Schema::hasTable('detalle_asientos')) {
            Schema::table('detalle_asientos', function (Blueprint $table) {
                if (Schema::hasColumn('detalle_asientos', 'debe')) {
                    $table->decimal('debe', 18, 2)->default(0.00)->change();
                }
                if (Schema::hasColumn('detalle_asientos', 'haber')) {
                    $table->decimal('haber', 18, 2)->default(0.00)->change();
                }
            });
        }

        if (Schema::hasTable('pagos_nomina')) {
            Schema::table('pagos_nomina', function (Blueprint $table) {
                foreach (['monto_bruto', 'total_deducciones', 'monto_neto_pagado'] as $col) {
                    if (Schema::hasColumn('pagos_nomina', $col)) {
                        $table->decimal($col, 18, 2)->change();
                    }
                }
            });
        }

        if (Schema::hasTable('tiquetes_detalle')) {
            Schema::table('tiquetes_detalle', function (Blueprint $table) {
                if (Schema::hasColumn('tiquetes_detalle', 'precio_final_tiquete')) {
                    $table->decimal('precio_final_tiquete', 18, 2)->change();
                }
                if (Schema::hasColumn('tiquetes_detalle', 'diferencia_tarifa_cambio')) {
                    $table->decimal('diferencia_tarifa_cambio', 18, 2)->nullable()->default(0.00)->change();
                }
            });
        }

        if (Schema::hasTable('asientos_bloqueos_temporales') && Schema::hasColumn('asientos_bloqueos_temporales', 'monto_pago')) {
            Schema::table('asientos_bloqueos_temporales', function (Blueprint $table) {
                $table->decimal('monto_pago', 18, 2)->nullable()->change();
            });
        }

        if (Schema::hasTable('rutas') && Schema::hasColumn('rutas', 'tarifa_base')) {
            Schema::table('rutas', function (Blueprint $table) {
                $table->decimal('tarifa_base', 18, 2)->nullable()->change();
            });
        }

        if (Schema::hasTable('ruta_tarifas_tramos')) {
            Schema::table('ruta_tarifas_tramos', function (Blueprint $table) {
                if (Schema::hasColumn('ruta_tarifas_tramos', 'precio_general')) {
                    $table->decimal('precio_general', 18, 2)->change();
                }
                if (Schema::hasColumn('ruta_tarifas_tramos', 'precio_adulto_mayor')) {
                    $table->decimal('precio_adulto_mayor', 18, 2)->default(0.00)->change();
                }
                if (Schema::hasColumn('ruta_tarifas_tramos', 'precio_estudiante')) {
                    $table->decimal('precio_estudiante', 18, 2)->nullable()->change();
                }
                if (Schema::hasColumn('ruta_tarifas_tramos', 'precio_menor')) {
                    $table->decimal('precio_menor', 18, 2)->nullable()->change();
                }
            });
        }

        if (Schema::hasTable('deducciones_legales') && Schema::hasColumn('deducciones_legales', 'monto_fijo')) {
            Schema::table('deducciones_legales', function (Blueprint $table) {
                $table->decimal('monto_fijo', 18, 2)->nullable()->change();
            });
        }

        if (Schema::hasTable('reservas') && Schema::hasColumn('reservas', 'monto_total')) {
            Schema::table('reservas', function (Blueprint $table) {
                $table->decimal('monto_total', 18, 2)->nullable()->change();
            });
        }

        // DB-03b: ampliar porcentajes de impuestos/exoneraciones FE a decimal(5,2) para permitir 100.00%
        if (Schema::hasTable('fe_linea_impuestos')) {
            Schema::table('fe_linea_impuestos', function (Blueprint $table) {
                foreach (['tarifa', 'porcentaje', 'exoneracion_porcentaje', 'exoneracion_tarifa_exonerada'] as $col) {
                    if (Schema::hasColumn('fe_linea_impuestos', $col)) {
                        $table->decimal($col, 5, 2)->nullable()->change();
                    }
                }
            });
        }

        if (Schema::hasTable('fe_lineas_detalle') && Schema::hasColumn('fe_lineas_detalle', 'exoneracion_tarifa_exonerada')) {
            Schema::table('fe_lineas_detalle', function (Blueprint $table) {
                $table->decimal('exoneracion_tarifa_exonerada', 5, 2)->nullable()->change();
            });
        }

        if (Schema::hasTable('fe_surtido_impuesto') && Schema::hasColumn('fe_surtido_impuesto', 'tarifa')) {
            Schema::table('fe_surtido_impuesto', function (Blueprint $table) {
                $table->decimal('tarifa', 5, 2)->nullable()->change();
            });
        }
    }

    public function down(): void
    {
        // Forward-only por diseño: reducir precisión decimal en columnas con datos reales
        // provocaría SQLSTATE[22003] / truncamiento destructivo.
    }
};
