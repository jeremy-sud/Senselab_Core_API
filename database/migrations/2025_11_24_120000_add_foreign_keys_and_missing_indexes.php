<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class () extends Migration {
    /**
     * Tablas que tienen columna empresa_id sin foreign key explícita.
     * Política: ON UPDATE CASCADE, ON DELETE RESTRICT para no borrar datos históricos accidentalmente.
     * Introspección portable compatible con MySQL 8 y PostgreSQL 16 (sin DATABASE() ni backticks).
     *
     * @var array<int, string>
     */
    private array $empresaTables = [
        'almacenes', 'archivos', 'asientos_contables', 'buses_unidades', 'caja_chica', 'clientes',
        'comprobantes_recibidos_electronicos', 'configuraciones', 'configuraciones_api', 'consecutivos_fe',
        'cuentas_bancarias', 'cuentas_contables', 'cuentas_por_cobrar', 'cuentas_por_pagar', 'declaraciones_tributarias',
        'empleados', 'entradas_inventario', 'etiquetas', 'mensajes_hacienda', 'movimientos_bancarios', 'notificaciones',
        'ordenes_compra', 'pagos', 'pagos_nomina', 'periodos_nomina', 'planillas_ccss', 'presupuestos', 'productos',
        'proveedores', 'retenciones_impuestos', 'rutas', 'salidas_inventario', 'sucursales', 'url_shorter_db', 'usuarios',
        'ventas', 'zonas_geograficas',
    ];

    /**
     * Columnas a indexar si falta índice: (tabla => columnas simples)
     *
     * @var array<string, array<int, string>>
     */
    private array $simpleIndexes = [
        'pagos' => ['empresa_id'],
        'pagos_nomina' => ['empresa_id'],
        'logs_acceso_sistema' => ['email'],
    ];

    public function up(): void
    {
        if (DB::connection()->getDriverName() === 'sqlite') {
            return;
        }

        // Agregar índices simples si no existen usando introspección portable Schema::getIndexes()
        foreach ($this->simpleIndexes as $table => $columns) {
            if (!Schema::hasTable($table)) {
                continue;
            }
            foreach ($columns as $col) {
                if (!Schema::hasColumn($table, $col) || $this->hasIndexOnColumn($table, $col)) {
                    continue;
                }
                Schema::table($table, function (Blueprint $blueprint) use ($table, $col) {
                    $blueprint->index($col, "{$table}_{$col}_idx");
                });
            }
        }

        // Agregar FKs a empresa_id si no existen ya
        foreach ($this->empresaTables as $table) {
            if (!Schema::hasTable($table) || !Schema::hasColumn($table, 'empresa_id')) {
                continue;
            }

            // Excluir filas donde empresa_id IS NULL (válido para registros globales / sistema)
            $orphans = DB::table($table)
                ->whereNotNull('empresa_id')
                ->whereNotIn('empresa_id', DB::table('empresas')->select('id'))
                ->count();

            if ($orphans > 0) {
                logger()->warning("[Migración FKs] Se encontraron {$orphans} registros huérfanos en {$table}, se omite FK.");
                continue;
            }

            if ($this->hasForeignKeyToEmpresas($table)) {
                continue;
            }

            if (!$this->hasIndexOnColumn($table, 'empresa_id')) {
                Schema::table($table, function (Blueprint $blueprint) use ($table) {
                    $blueprint->index('empresa_id', "{$table}_empresa_id_idx");
                });
            }

            Schema::table($table, function (Blueprint $blueprint) use ($table) {
                $blueprint->foreign('empresa_id', "{$table}_empresa_id_foreign")
                    ->references('id')->on('empresas')
                    ->onUpdate('cascade')
                    ->onDelete('restrict');
            });
        }
    }

    public function down(): void
    {
        if (DB::connection()->getDriverName() === 'sqlite') {
            return;
        }

        foreach ($this->empresaTables as $table) {
            if (!Schema::hasTable($table)) {
                continue;
            }

            $fkName = "{$table}_empresa_id_foreign";
            if ($this->hasForeignKeyByName($table, $fkName)) {
                Schema::table($table, function (Blueprint $blueprint) use ($fkName) {
                    // Pasar nombre string directo (no array), evitando doble sufijo _foreign_foreign
                    $blueprint->dropForeign($fkName);
                });
            }

            $idxName = "{$table}_empresa_id_idx";
            if ($this->hasIndexByName($table, $idxName)) {
                Schema::table($table, function (Blueprint $blueprint) use ($idxName) {
                    $blueprint->dropIndex($idxName);
                });
            }
        }

        foreach ($this->simpleIndexes as $table => $columns) {
            if (!Schema::hasTable($table)) {
                continue;
            }
            foreach ($columns as $col) {
                $idxName = "{$table}_{$col}_idx";
                if ($this->hasIndexByName($table, $idxName)) {
                    Schema::table($table, function (Blueprint $blueprint) use ($idxName) {
                        $blueprint->dropIndex($idxName);
                    });
                }
            }
        }
    }

    private function hasIndexOnColumn(string $table, string $column): bool
    {
        foreach (Schema::getIndexes($table) as $index) {
            $cols = $index['columns'] ?? [];
            if ($cols !== [] && $cols[0] === $column) {
                return true;
            }
        }

        return false;
    }

    private function hasIndexByName(string $table, string $name): bool
    {
        foreach (Schema::getIndexes($table) as $index) {
            if (($index['name'] ?? '') === $name) {
                return true;
            }
        }

        return false;
    }

    private function hasForeignKeyToEmpresas(string $table): bool
    {
        foreach (Schema::getForeignKeys($table) as $fk) {
            if (($fk['columns'] ?? []) === ['empresa_id'] && ($fk['foreign_table'] ?? '') === 'empresas') {
                return true;
            }
        }

        return false;
    }

    private function hasForeignKeyByName(string $table, string $name): bool
    {
        foreach (Schema::getForeignKeys($table) as $fk) {
            if (($fk['name'] ?? '') === $name) {
                return true;
            }
        }

        return false;
    }
};
