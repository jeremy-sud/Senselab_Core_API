<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class () extends Migration {
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        if (! Schema::hasColumn('usuarios', 'preferences')) {
            Schema::table('usuarios', function (Blueprint $table): void {
                $table->json('preferences')->nullable()->after('mfa_last_used_step');
            });
        }

        if (! Schema::hasColumn('api_keys', 'scopes')) {
            Schema::table('api_keys', function (Blueprint $table): void {
                $table->json('scopes')->nullable()->after('environment');
            });
        }

        if (! Schema::hasTable('tenant_billing_cards')) {
            Schema::create('tenant_billing_cards', function (Blueprint $table): void {
                $table->increments('id');
                $table->unsignedInteger('empresa_id');
                $table->string('brand', 32);
                $table->string('last4', 4);
                $table->string('exp_month', 2);
                $table->string('exp_year', 4);
                $table->string('holder', 120);
                $table->string('stripe_payment_method_id', 120)->nullable();
                $table->timestamps();

                $table->foreign('empresa_id')
                    ->references('id')
                    ->on('empresas')
                    ->onDelete('cascade');

                $table->unique('empresa_id', 'uq_tenant_billing_cards_empresa');
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('tenant_billing_cards');

        if (Schema::hasColumn('api_keys', 'scopes')) {
            Schema::table('api_keys', function (Blueprint $table): void {
                $table->dropColumn('scopes');
            });
        }

        if (Schema::hasColumn('usuarios', 'preferences')) {
            Schema::table('usuarios', function (Blueprint $table): void {
                $table->dropColumn('preferences');
            });
        }
    }
};
