<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * FASE 48 (DB-04, DB-06, DT-1):
 * 1. Convierte 35+ FKs fiscales, contables, bancarias, planilla, inventario, auditoría y GDPR
 *    de ON DELETE CASCADE a ON DELETE RESTRICT (cumplimiento retención tributaria CNPT Art. 109).
 * 2. Añade FKs + índices faltantes en `pagos` (7), `pagos_nomina` (4) y `etiquetas.empresa_id`.
 * 3. Elimina FK duplicada contradictoria `cuentas_contables_ibfk_2` y añade unicidad activa
 *    `(empresa_id, codigo)` en `cuentas_contables`.
 * 4. Añade `creado_en`/`actualizado_en` a `modelos_buses` (DT-1) y `activo`/`eliminado` a `configuraciones` (DB-06).
 */
return new class () extends Migration {
    /**
     * FKs fiscales/contables/auditoría que deben forzar ON DELETE RESTRICT
     * [tabla => [columna => tabla_referenciada]]
     *
     * @var array<string, array<string, string>>
     */
    private array $fiscalRestrictFks = [
        'ventas' => ['empresa_id' => 'empresas'],
        'detalle_ventas' => ['venta_id' => 'ventas'],
        'comprobantes_electronicos_fe' => ['empresa_id' => 'empresas'],
        'fe_lineas_detalle' => ['comprobante_id' => 'comprobantes_electronicos_fe'],
        'fe_linea_impuestos' => ['linea_detalle_id' => 'fe_lineas_detalle'],
        'fe_linea_descuentos' => ['linea_detalle_id' => 'fe_lineas_detalle'],
        'fe_medios_pago' => ['comprobante_id' => 'comprobantes_electronicos_fe'],
        'fe_informacion_referencia' => ['comprobante_id' => 'comprobantes_electronicos_fe'],
        'fe_otros_cargos' => ['comprobante_id' => 'comprobantes_electronicos_fe'],
        'fe_codigo_comercial' => ['linea_detalle_id' => 'fe_lineas_detalle'],
        'fe_detalle_surtido' => ['linea_detalle_id' => 'fe_lineas_detalle'],
        'fe_surtido_impuesto' => ['detalle_surtido_id' => 'fe_detalle_surtido'],
        'consecutivos_fe' => ['empresa_id' => 'empresas'],
        'comprobantes_recibidos_electronicos' => ['empresa_id' => 'empresas'],
        'mensajes_hacienda' => ['empresa_id' => 'empresas'],
        'asientos_contables' => ['empresa_id' => 'empresas'],
        'detalle_asientos' => ['asiento_contable_id' => 'asientos_contables'],
        'declaraciones_tributarias' => ['empresa_id' => 'empresas'],
        'retenciones_impuestos' => ['empresa_id' => 'empresas'],
        'cuentas_por_cobrar' => ['empresa_id' => 'empresas'],
        'pagos_cuentas_cobrar' => ['cuenta_por_cobrar_id' => 'cuentas_por_cobrar'],
        'cuentas_por_pagar' => ['empresa_id' => 'empresas'],
        'pagos_cuentas_pagar' => ['cuenta_por_pagar_id' => 'cuentas_por_pagar'],
        'cuentas_bancarias' => ['empresa_id' => 'empresas'],
        'movimientos_bancarios' => ['empresa_id' => 'empresas', 'cuenta_bancaria_id' => 'cuentas_bancarias'],
        'conciliaciones_bancarias' => ['empresa_id' => 'empresas', 'cuenta_bancaria_id' => 'cuentas_bancarias'],
        'caja_chica' => ['empresa_id' => 'empresas'],
        'movimientos_caja_chica' => ['caja_chica_id' => 'caja_chica'],
        'periodos_nomina' => ['empresa_id' => 'empresas'],
        'nomina_empleados' => ['periodo_nomina_id' => 'periodos_nomina'],
        'planillas_ccss' => ['empresa_id' => 'empresas'],
        'entradas_inventario' => ['empresa_id' => 'empresas'],
        'salidas_inventario' => ['empresa_id' => 'empresas'],
        'ordenes_compra' => ['empresa_id' => 'empresas'],
        'auditoria_actividades' => ['empresa_id' => 'empresas'],
        'gdpr_deletion_requests' => ['user_id' => 'usuarios', 'empresa_id' => 'empresas'],
    ];

    public function up(): void
    {
        $driver = Schema::getConnection()->getDriverName();

        // 1. DB-06: Añadir activo y eliminado a configuraciones
        if (Schema::hasTable('configuraciones')) {
            Schema::table('configuraciones', function (Blueprint $table) {
                if (!Schema::hasColumn('configuraciones', 'activo')) {
                    $table->boolean('activo')->default(true)->after('tipo_dato');
                }
                if (!Schema::hasColumn('configuraciones', 'eliminado')) {
                    $table->boolean('eliminado')->default(false)->after('activo');
                }
            });

            if (!$this->hasIndex('configuraciones', 'idx_configuraciones_empresa_activo_eliminado')) {
                Schema::table('configuraciones', function (Blueprint $table) {
                    $table->index(['empresa_id', 'activo', 'eliminado'], 'idx_configuraciones_empresa_activo_eliminado');
                });
            }
        }

        // 2. DT-1: Añadir timestamps creado_en y actualizado_en a modelos_buses
        if (Schema::hasTable('modelos_buses')) {
            Schema::table('modelos_buses', function (Blueprint $table) {
                if (!Schema::hasColumn('modelos_buses', 'creado_en')) {
                    $table->timestamp('creado_en')->nullable();
                }
                if (!Schema::hasColumn('modelos_buses', 'actualizado_en')) {
                    $table->timestamp('actualizado_en')->nullable();
                }
            });
        }

        // 3. Índice faltante en etiquetas.empresa_id
        if (Schema::hasTable('etiquetas') && !$this->hasIndexOnColumns('etiquetas', ['empresa_id'])) {
            Schema::table('etiquetas', function (Blueprint $table) {
                $table->index('empresa_id', 'idx_etiquetas_empresa_id');
            });
        }

        // 4. FKs e índices faltantes en pagos (7) y pagos_nomina (4)
        $this->addMissingIndexesAndFks('pagos', [
            'empresa_id' => 'empresas',
            'orden_compra_id' => 'ordenes_compra',
            'cuenta_por_pagar_id' => 'cuentas_por_pagar',
            'proveedor_id' => 'proveedores',
            'cliente_id' => 'clientes',
            'cuenta_por_cobrar_id' => 'cuentas_por_cobrar',
            'forma_pago_id' => 'formas_pago',
        ], $driver);

        $this->addMissingIndexesAndFks('pagos_nomina', [
            'empresa_id' => 'empresas',
            'empleado_id' => 'empleados',
            'periodo_nomina_id' => 'periodos_nomina',
            'metodo_pago_id' => 'formas_pago',
        ], $driver);

        // 5. cuentas_contables: retirar FK duplicada contradictoria `cuentas_contables_ibfk_2` y añadir unicidad activa (empresa_id, codigo)
        if (Schema::hasTable('cuentas_contables')) {
            if ($driver !== 'sqlite') {
                $fks = Schema::getForeignKeys('cuentas_contables');
                foreach ($fks as $fk) {
                    if (($fk['name'] ?? '') === 'cuentas_contables_ibfk_2') {
                        Schema::table('cuentas_contables', function (Blueprint $table) {
                            $table->dropForeign('cuentas_contables_ibfk_2');
                        });
                        break;
                    }
                }
            }

            if ($driver === 'mysql' || $driver === 'mariadb') {
                if (!Schema::hasColumn('cuentas_contables', 'active_codigo')) {
                    DB::statement("ALTER TABLE cuentas_contables ADD COLUMN active_codigo VARCHAR(50) GENERATED ALWAYS AS (IF(eliminado = 0, codigo, NULL)) STORED");
                }
                if (!$this->hasIndex('cuentas_contables', 'uq_cuentas_contables_empresa_active_codigo')) {
                    DB::statement("ALTER TABLE cuentas_contables ADD UNIQUE KEY uq_cuentas_contables_empresa_active_codigo (empresa_id, active_codigo)");
                }
            } elseif ($driver === 'pgsql') {
                DB::statement("CREATE UNIQUE INDEX IF NOT EXISTS uq_cuentas_contables_empresa_active_codigo ON cuentas_contables (empresa_id, codigo) WHERE eliminado = false");
            } elseif ($driver === 'sqlite') {
                DB::statement("CREATE UNIQUE INDEX IF NOT EXISTS uq_cuentas_contables_empresa_active_codigo ON cuentas_contables (empresa_id, codigo) WHERE eliminado = 0");
            }
        }

        // 6. Convertir 35+ FKs fiscales/contables/auditoría/GDPR de CASCADE → RESTRICT
        foreach ($this->fiscalRestrictFks as $table => $columns) {
            if (!Schema::hasTable($table)) {
                continue;
            }

            $existingFks = Schema::getForeignKeys($table);

            foreach ($columns as $column => $refTable) {
                if (!Schema::hasColumn($table, $column) || !Schema::hasTable($refTable)) {
                    continue;
                }

                // Buscar FK existente sobre esta columna que tenga ON DELETE CASCADE
                $cascadeFks = array_filter($existingFks, static function (array $fk) use ($column, $refTable): bool {
                    $cols = $fk['columns'] ?? [];
                    $onDelete = strtolower((string) ($fk['on_delete'] ?? ''));

                    return $cols === [$column]
                        && ($fk['foreign_table'] ?? '') === $refTable
                        && $onDelete === 'cascade';
                });

                if ($cascadeFks === []) {
                    continue;
                }

                if ($driver === 'sqlite') {
                    // En SQLite la reconstrucción de tabla requiere dropForeign por columna (sin nombre) y re-creación
                    Schema::table($table, function (Blueprint $blueprint) use ($table, $column, $refTable) {
                        $blueprint->dropForeign([$column]);
                        $blueprint->foreign($column, "fk_{$table}_{$column}_restrict")
                            ->references('id')
                            ->on($refTable)
                            ->onDelete('restrict');
                    });
                    continue;
                }

                foreach ($cascadeFks as $fk) {
                    $fkName = (string) ($fk['name'] ?? '');
                    Schema::table($table, function (Blueprint $blueprint) use ($fkName, $table, $column, $refTable) {
                        if ($fkName !== '') {
                            $blueprint->dropForeign($fkName);
                        }
                        $blueprint->foreign($column, "fk_{$table}_{$column}_restrict")
                            ->references('id')
                            ->on($refTable)
                            ->onDelete('restrict');
                    });
                }
            }
        }
    }

    public function down(): void
    {
        $driver = Schema::getConnection()->getDriverName();

        // FASE 70.0 (B-17): Soltar FKs añadidas a pagos y pagos_nomina para permitir rollback completo en MySQL/PG
        if ($driver !== 'sqlite') {
            $addedFks = [
                'pagos' => ['empresa_id', 'orden_compra_id', 'cuenta_por_pagar_id', 'proveedor_id', 'cliente_id', 'cuenta_por_cobrar_id', 'forma_pago_id'],
                'pagos_nomina' => ['empresa_id', 'empleado_id', 'periodo_nomina_id', 'metodo_pago_id'],
            ];

            foreach ($addedFks as $table => $columns) {
                if (! Schema::hasTable($table)) {
                    continue;
                }
                $existingFkNames = array_column(Schema::getForeignKeys($table), 'name');
                foreach ($columns as $column) {
                    $fkName = "fk_{$table}_{$column}_restrict";
                    if (in_array($fkName, $existingFkNames, true)) {
                        Schema::table($table, static function (Blueprint $blueprint) use ($fkName): void {
                            $blueprint->dropForeign($fkName);
                        });
                    }
                }
            }
        }

        if (Schema::hasTable('etiquetas') && $this->hasIndex('etiquetas', 'idx_etiquetas_empresa_id')) {
            Schema::table('etiquetas', static function (Blueprint $table): void {
                $table->dropIndex('idx_etiquetas_empresa_id');
            });
        }

        if (Schema::hasTable('cuentas_contables')) {
            if ($driver === 'mysql' || $driver === 'mariadb') {
                if ($this->hasIndex('cuentas_contables', 'uq_cuentas_contables_empresa_active_codigo')) {
                    DB::statement('ALTER TABLE cuentas_contables DROP INDEX uq_cuentas_contables_empresa_active_codigo');
                }
                if (Schema::hasColumn('cuentas_contables', 'active_codigo')) {
                    DB::statement('ALTER TABLE cuentas_contables DROP COLUMN active_codigo');
                }
            } else {
                DB::statement('DROP INDEX IF EXISTS uq_cuentas_contables_empresa_active_codigo');
            }
        }

        if (Schema::hasTable('modelos_buses')) {
            Schema::table('modelos_buses', function (Blueprint $table) {
                $cols = array_filter(['creado_en', 'actualizado_en'], static fn (string $c): bool => Schema::hasColumn('modelos_buses', $c));
                if ($cols !== []) {
                    $table->dropColumn($cols);
                }
            });
        }

        if (Schema::hasTable('configuraciones')) {
            if ($this->hasIndex('configuraciones', 'idx_configuraciones_empresa_activo_eliminado')) {
                Schema::table('configuraciones', function (Blueprint $table) {
                    $table->dropIndex('idx_configuraciones_empresa_activo_eliminado');
                });
            }
            Schema::table('configuraciones', function (Blueprint $table) {
                $cols = array_filter(['activo', 'eliminado'], static fn (string $c): bool => Schema::hasColumn('configuraciones', $c));
                if ($cols !== []) {
                    $table->dropColumn($cols);
                }
            });
        }
    }

    /**
     * @param array<string, string> $columnToRefTable
     */
    private function addMissingIndexesAndFks(string $table, array $columnToRefTable, string $driver): void
    {
        if (!Schema::hasTable($table)) {
            return;
        }

        $existingFks = Schema::getForeignKeys($table);

        foreach ($columnToRefTable as $column => $refTable) {
            if (!Schema::hasColumn($table, $column) || !Schema::hasTable($refTable)) {
                continue;
            }

            if (!$this->hasIndexOnColumns($table, [$column])) {
                Schema::table($table, function (Blueprint $blueprint) use ($table, $column) {
                    $blueprint->index($column, "idx_{$table}_{$column}");
                });
            }

            $alreadyHasFk = false;
            foreach ($existingFks as $fk) {
                if (($fk['columns'] ?? []) === [$column]) {
                    $alreadyHasFk = true;
                    break;
                }
            }

            if (!$alreadyHasFk && $driver !== 'sqlite') {
                // Solo añadir FK si no hay registros huérfanos en producción
                $orphans = DB::table($table)
                    ->whereNotNull($column)
                    ->whereNotIn($column, DB::table($refTable)->select('id'))
                    ->count();

                if ($orphans === 0) {
                    Schema::table($table, function (Blueprint $blueprint) use ($table, $column, $refTable) {
                        $blueprint->foreign($column, "fk_{$table}_{$column}_restrict")
                            ->references('id')
                            ->on($refTable)
                            ->onDelete('restrict');
                    });
                }
            }
        }
    }

    private function hasIndex(string $table, string $indexName): bool
    {
        foreach (Schema::getIndexes($table) as $index) {
            if (($index['name'] ?? '') === $indexName) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param array<int, string> $columns
     */
    private function hasIndexOnColumns(string $table, array $columns): bool
    {
        foreach (Schema::getIndexes($table) as $index) {
            if (($index['columns'] ?? []) === $columns) {
                return true;
            }
        }

        return false;
    }
};
