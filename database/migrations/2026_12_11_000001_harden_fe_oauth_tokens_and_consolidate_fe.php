<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * FASE 47 (DB-01, DB-08, DOM-03):
 * 1. Aislamiento multi-tenant estricto en fe_oauth_tokens (empresa_id + FK RESTRICT + índice compuesto).
 * 2. Consolidación de comprobantes_electronicos_fe: añadir venta_id (FK RESTRICT), consultas_estado_count,
 *    backfill desde ventas.clave_numerica_hacienda y migración de historial útil desde hacienda_comprobantes.
 * 3. Endurecimiento de consecutivos_fe: columna estado + ampliación a BIGINT para tope oficial 9,999,999,999.
 */
return new class () extends Migration {
    public function up(): void
    {
        $driver = Schema::getConnection()->getDriverName();

        // 1. fe_oauth_tokens: añadir empresa_id con FK RESTRICT e índice compuesto multi-tenant
        if (Schema::hasTable('fe_oauth_tokens') && !Schema::hasColumn('fe_oauth_tokens', 'empresa_id')) {
            Schema::table('fe_oauth_tokens', function (Blueprint $table) {
                $table->unsignedInteger('empresa_id')
                    ->nullable()
                    ->after('id')
                    ->comment('Tenant propietario del token OAuth de Hacienda');
                $table->index(['empresa_id', 'ambiente', 'activo'], 'fe_oauth_tokens_tenant_env_active_idx');
            });

            // Invalidar tokens huérfanos legados sin empresa_id para evitar fuga cross-tenant
            DB::table('fe_oauth_tokens')
                ->whereNull('empresa_id')
                ->update(['activo' => false]);

            if ($driver !== 'sqlite') {
                Schema::table('fe_oauth_tokens', function (Blueprint $table) {
                    $table->foreign('empresa_id', 'fe_oauth_tokens_empresa_id_fk')
                        ->references('id')
                        ->on('empresas')
                        ->onDelete('restrict');
                });
            }
        }

        // 2. comprobantes_electronicos_fe: añadir venta_id (FK RESTRICT) y consultas_estado_count
        if (Schema::hasTable('comprobantes_electronicos_fe')) {
            Schema::table('comprobantes_electronicos_fe', function (Blueprint $table) {
                if (!Schema::hasColumn('comprobantes_electronicos_fe', 'venta_id')) {
                    $table->unsignedInteger('venta_id')
                        ->nullable()
                        ->after('empresa_id')
                        ->comment('Venta ERP asociada al comprobante electrónico');
                    $table->index(['empresa_id', 'venta_id'], 'fe_comprobantes_empresa_venta_idx');
                }

                if (!Schema::hasColumn('comprobantes_electronicos_fe', 'consultas_estado_count')) {
                    $table->unsignedSmallInteger('consultas_estado_count')
                        ->default(0)
                        ->after('intentos_envio')
                        ->comment('Contador de consultas de estado en Hacienda (acota polling)');
                }
            });

            if ($driver !== 'sqlite' && Schema::hasTable('ventas')) {
                $existingFks = array_column(Schema::getForeignKeys('comprobantes_electronicos_fe'), 'name');
                if (!in_array('fe_comprobantes_venta_id_fk', $existingFks, true)) {
                    Schema::table('comprobantes_electronicos_fe', function (Blueprint $table) {
                        $table->foreign('venta_id', 'fe_comprobantes_venta_id_fk')
                            ->references('id')
                            ->on('ventas')
                            ->onDelete('restrict');
                    });
                }
            }

            // Backfill venta_id desde ventas.clave_numerica_hacienda = comprobantes_electronicos_fe.clave
            if (Schema::hasTable('ventas') && Schema::hasColumn('ventas', 'clave_numerica_hacienda')) {
                $matches = DB::table('ventas')
                    ->select('id', 'empresa_id', 'clave_numerica_hacienda')
                    ->whereNotNull('clave_numerica_hacienda')
                    ->where('clave_numerica_hacienda', '!=', '')
                    ->get();

                foreach ($matches as $venta) {
                    DB::table('comprobantes_electronicos_fe')
                        ->where('empresa_id', $venta->empresa_id)
                        ->where('clave', $venta->clave_numerica_hacienda)
                        ->whereNull('venta_id')
                        ->update(['venta_id' => $venta->id]);
                }
            }

            // Migrar historial útil de hacienda_comprobantes hacia comprobantes_electronicos_fe
            if (Schema::hasTable('hacienda_comprobantes')) {
                $legacyRows = DB::table('hacienda_comprobantes')
                    ->whereNotNull('comprobante_id')
                    ->get();

                foreach ($legacyRows as $legacy) {
                    $target = DB::table('comprobantes_electronicos_fe')
                        ->where('id', $legacy->comprobante_id)
                        ->where('empresa_id', $legacy->empresa_id)
                        ->first();

                    if (!$target) {
                        continue;
                    }

                    $updates = [];
                    if (empty($target->xml_firmado) && !empty($legacy->xml_contenido) && in_array($legacy->estado, ['signed', 'sent', 'accepted'], true)) {
                        $updates['xml_firmado'] = $legacy->xml_contenido;
                    }
                    if (empty($target->fecha_respuesta) && !empty($legacy->fecha_respuesta)) {
                        $updates['fecha_respuesta'] = $legacy->fecha_respuesta;
                    }
                    if (empty($target->ultimo_error) && !empty($legacy->mensaje_error)) {
                        $updates['ultimo_error'] = $legacy->mensaje_error;
                    }
                    if ($target->estado === 'pendiente' && !empty($legacy->estado)) {
                        $estadoMapeado = match ($legacy->estado) {
                            'accepted' => 'aceptado',
                            'rejected' => 'rechazado',
                            'sent' => 'recibido',
                            'error' => 'error',
                            default => null,
                        };
                        if ($estadoMapeado !== null) {
                            $updates['estado'] = $estadoMapeado;
                        }
                    }

                    if ($updates !== []) {
                        DB::table('comprobantes_electronicos_fe')
                            ->where('id', $target->id)
                            ->update($updates);
                    }
                }
            }
        }

        // 3. consecutivos_fe: asegurar columna estado y capacidad BIGINT para tope DGT 9,999,999,999
        if (Schema::hasTable('consecutivos_fe')) {
            Schema::table('consecutivos_fe', function (Blueprint $table) use ($driver) {
                if (!Schema::hasColumn('consecutivos_fe', 'estado')) {
                    $table->string('estado', 20)
                        ->default('Activo')
                        ->after('activo')
                        ->comment('Activo|Agotado|Inactivo');
                    $table->index('estado', 'consecutivos_fe_estado_idx');
                }

                if ($driver !== 'sqlite') {
                    $table->unsignedBigInteger('consecutivo_actual')->default(1)->change();
                    $table->unsignedBigInteger('consecutivo_inicial')->default(1)->change();
                    $table->unsignedBigInteger('consecutivo_final')->nullable()->change();
                }
            });

            DB::table('consecutivos_fe')
                ->where('activo', false)
                ->where('estado', 'Activo')
                ->update(['estado' => 'Inactivo']);
        }
    }

    public function down(): void
    {
        $driver = Schema::getConnection()->getDriverName();

        if (Schema::hasTable('consecutivos_fe') && Schema::hasColumn('consecutivos_fe', 'estado')) {
            Schema::table('consecutivos_fe', function (Blueprint $table) {
                $table->dropIndex('consecutivos_fe_estado_idx');
                $table->dropColumn('estado');
            });
        }

        if (Schema::hasTable('comprobantes_electronicos_fe')) {
            if ($driver !== 'sqlite') {
                $existingFks = array_column(Schema::getForeignKeys('comprobantes_electronicos_fe'), 'name');
                if (in_array('fe_comprobantes_venta_id_fk', $existingFks, true)) {
                    Schema::table('comprobantes_electronicos_fe', function (Blueprint $table) {
                        $table->dropForeign('fe_comprobantes_venta_id_fk');
                    });
                }
            }

            Schema::table('comprobantes_electronicos_fe', function (Blueprint $table) {
                if (Schema::hasColumn('comprobantes_electronicos_fe', 'venta_id')) {
                    $table->dropIndex('fe_comprobantes_empresa_venta_idx');
                    $table->dropColumn('venta_id');
                }
                if (Schema::hasColumn('comprobantes_electronicos_fe', 'consultas_estado_count')) {
                    $table->dropColumn('consultas_estado_count');
                }
            });
        }

        if (Schema::hasTable('fe_oauth_tokens') && Schema::hasColumn('fe_oauth_tokens', 'empresa_id')) {
            if ($driver !== 'sqlite') {
                $existingFks = array_column(Schema::getForeignKeys('fe_oauth_tokens'), 'name');
                if (in_array('fe_oauth_tokens_empresa_id_fk', $existingFks, true)) {
                    Schema::table('fe_oauth_tokens', function (Blueprint $table) {
                        $table->dropForeign('fe_oauth_tokens_empresa_id_fk');
                    });
                }
            }

            Schema::table('fe_oauth_tokens', function (Blueprint $table) {
                $table->dropIndex('fe_oauth_tokens_tenant_env_active_idx');
                $table->dropColumn('empresa_id');
            });
        }
    }
};
