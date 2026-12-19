<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * FASE 48 (DB-05 y §5.6 Matriz UNIQUE vs Soft-Delete):
 * Reemplaza índices UNIQUE globales que colisionan con registros soft-deleted o liberados por
 * índices únicos parciales (SQLite / PostgreSQL) o columnas generadas VIRTUAL con NULL (MySQL 8):
 * 1. `tiquetes_detalle`: libera asientos Cancelado / Cambiado / Reembolsado y soporta multitramo.
 * 2. `usuarios`: permite re-registrar correo de usuario eliminado (`active_email`).
 * 3. `url_shorter_db`: aísla slugs por empresa y libera slugs eliminados (`empresa_id, active_slug`).
 * 4. `productos`: libera SKUs eliminados dentro del tenant (`empresa_id, active_codigo`).
 * 5. `ruta_paradas`: libera orden de parada eliminada dentro de la ruta (`ruta_id, active_orden`).
 */
return new class () extends Migration {
    public function up(): void
    {
        $driver = Schema::getConnection()->getDriverName();

        // 1. tiquetes_detalle: reemplazar unique_horario_asiento por índice único activo multitramo
        if (Schema::hasTable('tiquetes_detalle')) {
            $this->dropIndexIfExists('tiquetes_detalle', 'unique_horario_asiento');

            if ($driver === 'mysql' || $driver === 'mariadb') {
                if (!Schema::hasColumn('tiquetes_detalle', 'active_seat_lock')) {
                    DB::statement("
                        ALTER TABLE tiquetes_detalle
                        ADD COLUMN active_seat_lock VARCHAR(80) GENERATED ALWAYS AS (
                            IF(
                                eliminado = 0 AND estado NOT IN ('Cancelado', 'Cambiado', 'Reembolsado'),
                                CONCAT(
                                    horario_ruta_id, '#', asiento_numero, '#',
                                    COALESCE(parada_origen_id, 0), '-', COALESCE(parada_destino_id, 0)
                                ),
                                NULL
                            )
                        ) VIRTUAL
                    ");
                }
                if (!$this->hasIndex('tiquetes_detalle', 'uq_tiquetes_active_seat_segment')) {
                    DB::statement('ALTER TABLE tiquetes_detalle ADD UNIQUE KEY uq_tiquetes_active_seat_segment (active_seat_lock)');
                }
            } elseif ($driver === 'pgsql') {
                DB::statement("
                    CREATE UNIQUE INDEX IF NOT EXISTS uq_tiquetes_active_seat_segment
                    ON tiquetes_detalle (horario_ruta_id, asiento_numero, COALESCE(parada_origen_id, 0), COALESCE(parada_destino_id, 0))
                    WHERE eliminado = false AND estado NOT IN ('Cancelado', 'Cambiado', 'Reembolsado')
                ");
            } elseif ($driver === 'sqlite') {
                DB::statement("
                    CREATE UNIQUE INDEX IF NOT EXISTS uq_tiquetes_active_seat_segment
                    ON tiquetes_detalle (horario_ruta_id, asiento_numero, COALESCE(parada_origen_id, 0), COALESCE(parada_destino_id, 0))
                    WHERE eliminado = 0 AND estado NOT IN ('Cancelado', 'Cambiado', 'Reembolsado')
                ");
            }
        }

        // 2. usuarios: active_email (permite recrear email tras soft-delete)
        if (Schema::hasTable('usuarios')) {
            $this->dropIndexIfExists('usuarios', 'usuarios_email_unique');
            $this->dropIndexIfExists('usuarios', 'usuarios_email_index');

            if ($driver === 'mysql' || $driver === 'mariadb') {
                if (!Schema::hasColumn('usuarios', 'active_email')) {
                    DB::statement('ALTER TABLE usuarios ADD COLUMN active_email VARCHAR(255) GENERATED ALWAYS AS (IF(eliminado = 0, email, NULL)) VIRTUAL');
                }
                if (!$this->hasIndex('usuarios', 'uq_usuarios_active_email')) {
                    DB::statement('ALTER TABLE usuarios ADD UNIQUE KEY uq_usuarios_active_email (active_email)');
                }
            } elseif ($driver === 'pgsql') {
                DB::statement('CREATE UNIQUE INDEX IF NOT EXISTS uq_usuarios_active_email ON usuarios (email) WHERE eliminado = false');
            } elseif ($driver === 'sqlite') {
                DB::statement('CREATE UNIQUE INDEX IF NOT EXISTS uq_usuarios_active_email ON usuarios (email) WHERE eliminado = 0');
            }
        }

        // 3. url_shorter_db: (empresa_id, active_slug)
        if (Schema::hasTable('url_shorter_db')) {
            $this->dropIndexIfExists('url_shorter_db', 'url_shorter_db_slug_unique');
            $this->dropIndexIfExists('url_shorter_db', 'url_shorter_db_url_corta_unique');

            if ($driver === 'mysql' || $driver === 'mariadb') {
                if (!Schema::hasColumn('url_shorter_db', 'active_slug')) {
                    DB::statement('ALTER TABLE url_shorter_db ADD COLUMN active_slug VARCHAR(50) GENERATED ALWAYS AS (IF(eliminado = 0, slug, NULL)) VIRTUAL');
                }
                if (!$this->hasIndex('url_shorter_db', 'uq_url_shorter_tenant_active_slug')) {
                    DB::statement('ALTER TABLE url_shorter_db ADD UNIQUE KEY uq_url_shorter_tenant_active_slug (empresa_id, active_slug)');
                }
            } elseif ($driver === 'pgsql') {
                DB::statement('CREATE UNIQUE INDEX IF NOT EXISTS uq_url_shorter_tenant_active_slug ON url_shorter_db (empresa_id, slug) WHERE eliminado = false');
            } elseif ($driver === 'sqlite') {
                DB::statement('CREATE UNIQUE INDEX IF NOT EXISTS uq_url_shorter_tenant_active_slug ON url_shorter_db (empresa_id, slug) WHERE eliminado = 0');
            }
        }

        // 4. productos: (empresa_id, active_codigo)
        if (Schema::hasTable('productos')) {
            $this->dropIndexIfExists('productos', 'unique_empresa_codigo_producto');

            if ($driver === 'mysql' || $driver === 'mariadb') {
                if (!Schema::hasColumn('productos', 'active_codigo')) {
                    DB::statement('ALTER TABLE productos ADD COLUMN active_codigo VARCHAR(100) GENERATED ALWAYS AS (IF(eliminado = 0, codigo, NULL)) VIRTUAL');
                }
                if (!$this->hasIndex('productos', 'uq_productos_empresa_active_codigo')) {
                    DB::statement('ALTER TABLE productos ADD UNIQUE KEY uq_productos_empresa_active_codigo (empresa_id, active_codigo)');
                }
            } elseif ($driver === 'pgsql') {
                DB::statement('CREATE UNIQUE INDEX IF NOT EXISTS uq_productos_empresa_active_codigo ON productos (empresa_id, codigo) WHERE eliminado = false');
            } elseif ($driver === 'sqlite') {
                DB::statement('CREATE UNIQUE INDEX IF NOT EXISTS uq_productos_empresa_active_codigo ON productos (empresa_id, codigo) WHERE eliminado = 0');
            }
        }

        // 5. ruta_paradas: (ruta_id, active_orden)
        if (Schema::hasTable('ruta_paradas')) {
            $this->dropIndexIfExists('ruta_paradas', 'unique_ruta_parada_orden');

            if ($driver === 'mysql' || $driver === 'mariadb') {
                if (!Schema::hasColumn('ruta_paradas', 'active_orden')) {
                    DB::statement('ALTER TABLE ruta_paradas ADD COLUMN active_orden INT UNSIGNED GENERATED ALWAYS AS (IF(eliminado = 0, orden, NULL)) VIRTUAL');
                }
                if (!$this->hasIndex('ruta_paradas', 'uq_ruta_paradas_active_orden')) {
                    DB::statement('ALTER TABLE ruta_paradas ADD UNIQUE KEY uq_ruta_paradas_active_orden (ruta_id, active_orden)');
                }
            } elseif ($driver === 'pgsql') {
                DB::statement('CREATE UNIQUE INDEX IF NOT EXISTS uq_ruta_paradas_active_orden ON ruta_paradas (ruta_id, orden) WHERE eliminado = false');
            } elseif ($driver === 'sqlite') {
                DB::statement('CREATE UNIQUE INDEX IF NOT EXISTS uq_ruta_paradas_active_orden ON ruta_paradas (ruta_id, orden) WHERE eliminado = 0');
            }
        }
    }

    public function down(): void
    {
        $driver = Schema::getConnection()->getDriverName();

        $drops = [
            ['ruta_paradas', 'uq_ruta_paradas_active_orden', 'active_orden'],
            ['productos', 'uq_productos_empresa_active_codigo', 'active_codigo'],
            ['url_shorter_db', 'uq_url_shorter_tenant_active_slug', 'active_slug'],
            ['usuarios', 'uq_usuarios_active_email', 'active_email'],
            ['tiquetes_detalle', 'uq_tiquetes_active_seat_segment', 'active_seat_lock'],
        ];

        foreach ($drops as [$table, $idx, $col]) {
            if (!Schema::hasTable($table)) {
                continue;
            }
            if ($driver === 'mysql' || $driver === 'mariadb') {
                $this->dropIndexIfExists($table, $idx);
                if (Schema::hasColumn($table, $col)) {
                    DB::statement("ALTER TABLE {$table} DROP COLUMN {$col}");
                }
            } else {
                DB::statement("DROP INDEX IF EXISTS {$idx}");
            }
        }

        // Restaurar índices base solo si no causan colisión en rollback limpio
        if (Schema::hasTable('tiquetes_detalle') && !$this->hasIndex('tiquetes_detalle', 'unique_horario_asiento')) {
            Schema::table('tiquetes_detalle', function (Blueprint $table) {
                $table->unique(['horario_ruta_id', 'asiento_numero'], 'unique_horario_asiento');
            });
        }
        if (Schema::hasTable('usuarios') && !$this->hasIndex('usuarios', 'usuarios_email_unique')) {
            Schema::table('usuarios', function (Blueprint $table) {
                $table->unique('email', 'usuarios_email_unique');
            });
        }
        if (Schema::hasTable('productos') && !$this->hasIndex('productos', 'unique_empresa_codigo_producto')) {
            Schema::table('productos', function (Blueprint $table) {
                $table->unique(['empresa_id', 'codigo'], 'unique_empresa_codigo_producto');
            });
        }
        if (Schema::hasTable('ruta_paradas') && !$this->hasIndex('ruta_paradas', 'unique_ruta_parada_orden')) {
            Schema::table('ruta_paradas', function (Blueprint $table) {
                $table->unique(['ruta_id', 'orden'], 'unique_ruta_parada_orden');
            });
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

    private function dropIndexIfExists(string $table, string $indexName): void
    {
        if (!$this->hasIndex($table, $indexName)) {
            return;
        }

        $driver = Schema::getConnection()->getDriverName();
        if ($driver === 'sqlite' || $driver === 'pgsql') {
            DB::statement("DROP INDEX IF EXISTS {$indexName}");
            return;
        }

        Schema::table($table, function (Blueprint $blueprint) use ($indexName) {
            $blueprint->dropIndex($indexName);
        });
    }
};
