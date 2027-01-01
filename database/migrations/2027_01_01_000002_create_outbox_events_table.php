<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * FASE 68.2: Tabla de Outbox Transaccional (`outbox_events`) para entrega
 * garantizada at-least-once con backoff exponencial y DLQ auditable.
 *
 * Reversible y portable entre MySQL 8.0, PostgreSQL 16 y SQLite.
 */
return new class () extends Migration {
    public function up(): void
    {
        if (Schema::hasTable('outbox_events')) {
            return;
        }

        Schema::create('outbox_events', function (Blueprint $table): void {
            $table->bigIncrements('id');
            $table->char('uuid', 36)->unique('uq_outbox_events_uuid');
            $table->unsignedInteger('empresa_id');
            $table->string('aggregate_type', 100);
            $table->string('aggregate_id', 64)->nullable();
            $table->string('event_type', 100);
            $table->string('channel', 32)->default('webhook');
            $table->json('payload');
            $table->string('status', 20)->default('pending');
            $table->unsignedTinyInteger('attempts')->default(0);
            $table->unsignedTinyInteger('max_attempts')->default(5);
            $table->timestamp('available_at')->useCurrent();
            $table->timestamp('dispatched_at')->nullable();
            $table->timestamp('failed_at')->nullable();
            $table->text('last_error')->nullable();
            $table->timestamps();

            $table->foreign('empresa_id', 'outbox_empresa_id_fk')
                ->references('id')
                ->on('empresas')
                ->onDelete('restrict');

            $table->index(['status', 'available_at'], 'idx_outbox_status_available');
            $table->index(['empresa_id', 'status', 'created_at'], 'idx_outbox_empresa_status_created');
            $table->index(['channel', 'status', 'available_at'], 'idx_outbox_channel_status_available');
            $table->index(['event_type', 'status'], 'idx_outbox_event_type_status');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('outbox_events');
    }
};
