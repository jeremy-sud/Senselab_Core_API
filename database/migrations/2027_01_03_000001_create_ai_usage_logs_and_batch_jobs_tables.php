<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class () extends Migration {
    /**
     * FASE 71.2 / 71.3 — Tablas durables de AI FinOps (`ai_usage_logs`)
     * y trabajos asíncronos de lotes IA (`ai_batch_jobs`).
     */
    public function up(): void
    {
        if (! Schema::hasTable('ai_usage_logs')) {
            Schema::create('ai_usage_logs', function (Blueprint $table): void {
                $table->id();
                $table->unsignedInteger('empresa_id');
                $table->unsignedInteger('usuario_id')->nullable();
                $table->string('provider', 32)->default('gemini');
                $table->string('module', 64)->default('general');
                $table->string('model', 80);
                $table->unsignedInteger('prompt_tokens')->default(0);
                $table->unsignedInteger('completion_tokens')->default(0);
                $table->unsignedInteger('total_tokens')->default(0);
                $table->unsignedInteger('latency_ms')->default(0);
                $table->decimal('estimated_cost_usd', 12, 6)->default(0);
                $table->boolean('cache_hit')->default(false);
                $table->string('status', 24)->default('success');
                $table->string('error_code', 64)->nullable();
                $table->json('metadata')->nullable();
                $table->timestamp('created_at')->useCurrent();

                $table->foreign('empresa_id')->references('id')->on('empresas')->onDelete('cascade');
                $table->foreign('usuario_id')->references('id')->on('usuarios')->onDelete('set null');
                $table->index(['empresa_id', 'created_at'], 'idx_ai_usage_empresa_created');
                $table->index(['empresa_id', 'module', 'created_at'], 'idx_ai_usage_empresa_module');
            });
        }

        if (! Schema::hasTable('ai_batch_jobs')) {
            Schema::create('ai_batch_jobs', function (Blueprint $table): void {
                $table->id();
                $table->unsignedInteger('empresa_id');
                $table->unsignedInteger('usuario_id')->nullable();
                $table->char('job_uuid', 36)->unique();
                $table->string('type', 32); // ocr_batch | cabys_batch
                $table->string('status', 24)->default('queued'); // queued | processing | completed | failed
                $table->unsignedInteger('total_items')->default(0);
                $table->unsignedInteger('processed_items')->default(0);
                $table->unsignedInteger('failed_items')->default(0);
                $table->json('payload');
                $table->json('results')->nullable();
                $table->text('error_message')->nullable();
                $table->string('webhook_url', 500)->nullable();
                $table->timestamp('started_at')->nullable();
                $table->timestamp('completed_at')->nullable();
                $table->timestamps();

                $table->foreign('empresa_id')->references('id')->on('empresas')->onDelete('cascade');
                $table->foreign('usuario_id')->references('id')->on('usuarios')->onDelete('set null');
                $table->index(['empresa_id', 'status', 'created_at'], 'idx_ai_batch_jobs_empresa_status');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('ai_batch_jobs');
        Schema::dropIfExists('ai_usage_logs');
    }
};
