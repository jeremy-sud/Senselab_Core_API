<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * FASE 68.1: Ledger multi-inquilino de llaves de idempotencia HTTP (`Idempotency-Key`).
 *
 * Reversible y portable entre MySQL 8.0, PostgreSQL 16 y SQLite.
 */
return new class () extends Migration {
    public function up(): void
    {
        if (Schema::hasTable('api_idempotency_keys')) {
            return;
        }

        Schema::create('api_idempotency_keys', function (Blueprint $table): void {
            $table->bigIncrements('id');
            $table->unsignedInteger('empresa_id');
            $table->string('idempotency_key', 128);
            $table->string('method', 10);
            $table->char('route_hash', 64);
            $table->char('request_hash', 64);
            $table->unsignedSmallInteger('status_code');
            $table->json('response_headers')->nullable();
            $table->longText('response_body');
            $table->timestamp('expires_at');
            $table->timestamps();

            $table->foreign('empresa_id', 'aik_empresa_id_fk')
                ->references('id')
                ->on('empresas')
                ->onDelete('restrict');

            $table->unique(
                ['empresa_id', 'idempotency_key', 'method', 'route_hash'],
                'uq_idempotency_tenant_key_route'
            );
            $table->index('expires_at', 'idx_idempotency_expires_at');
            $table->index(['empresa_id', 'expires_at'], 'idx_idempotency_empresa_expires');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('api_idempotency_keys');
    }
};
