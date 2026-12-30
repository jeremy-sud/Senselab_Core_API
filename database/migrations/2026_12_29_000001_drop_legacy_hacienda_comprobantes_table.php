<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * FASE 63.1 (TD-09): Retiro definitivo de la tabla legada `hacienda_comprobantes`.
 *
 * Desde FASE 47 (v5.8.0), `comprobantes_electronicos_fe` es la fuente única de verdad
 * para facturación electrónica Hacienda CR v4.4. Antes de eliminar la tabla legada,
 * se ejecuta un backfill defensivo idempotente de cualquier fila residual útil.
 *
 * Totalmente reversible (`down()`) y portable en MySQL 8.0, PostgreSQL 16 y SQLite.
 */
return new class () extends Migration {
    public function up(): void
    {
        if (! Schema::hasTable('hacienda_comprobantes')) {
            return;
        }

        if (Schema::hasTable('comprobantes_electronicos_fe')) {
            $legacyRows = DB::table('hacienda_comprobantes')
                ->whereNotNull('comprobante_id')
                ->get();

            foreach ($legacyRows as $legacy) {
                $target = DB::table('comprobantes_electronicos_fe')
                    ->where('id', $legacy->comprobante_id)
                    ->where('empresa_id', $legacy->empresa_id)
                    ->first();

                if ($target === null) {
                    continue;
                }

                $updates = [];
                if (
                    empty($target->xml_firmado)
                    && ! empty($legacy->xml_contenido)
                    && in_array($legacy->estado, ['signed', 'sent', 'accepted'], true)
                ) {
                    $updates['xml_firmado'] = $legacy->xml_contenido;
                }
                if (empty($target->fecha_respuesta) && ! empty($legacy->fecha_respuesta)) {
                    $updates['fecha_respuesta'] = $legacy->fecha_respuesta;
                }
                if (empty($target->ultimo_error) && ! empty($legacy->mensaje_error)) {
                    $updates['ultimo_error'] = $legacy->mensaje_error;
                }
                if ($target->estado === 'pendiente' && ! empty($legacy->estado)) {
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

        Schema::dropIfExists('hacienda_comprobantes');
    }

    public function down(): void
    {
        if (Schema::hasTable('hacienda_comprobantes')) {
            return;
        }

        Schema::create('hacienda_comprobantes', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('comprobante_id')->nullable();
            $table->unsignedBigInteger('empresa_id')->nullable();
            $table->string('clave', 50)->unique();
            $table->char('tipo_comprobante', 2);
            $table->enum('estado', ['pending', 'signed', 'sent', 'accepted', 'rejected', 'error'])->default('pending');
            $table->longText('xml_contenido')->nullable();
            $table->json('respuesta_hacienda')->nullable();
            $table->string('numero_secuencia')->nullable();
            $table->timestamp('fecha_respuesta')->nullable();
            $table->text('mensaje_error')->nullable();
            $table->json('metadatos')->nullable();
            $table->timestamps();

            $table->index('comprobante_id');
            $table->index('empresa_id');
            $table->index('tipo_comprobante');
            $table->index('estado');
            $table->index('created_at');
        });
    }
};
