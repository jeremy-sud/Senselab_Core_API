<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class () extends Migration {
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('tenant_domains', function (Blueprint $table) {
            $table->increments('id');
            $table->unsignedInteger('empresa_id');
            $table->string('domain', 255)->unique();
            $table->string('status', 32)->default('pending');
            $table->boolean('ssl_enabled')->default(false);
            $table->string('type', 32)->default('custom');
            $table->string('cname_target', 255)->nullable();
            $table->timestamp('verified_at')->nullable();
            $table->timestamps();

            $table->foreign('empresa_id')
                ->references('id')
                ->on('empresas')
                ->onDelete('cascade');

            $table->index(['empresa_id', 'status'], 'idx_tenant_domains_empresa_status');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('tenant_domains');
    }
};
