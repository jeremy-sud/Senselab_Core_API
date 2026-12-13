<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\Empresa;
use App\Models\Subscription;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Subscription>
 */
class SubscriptionFactory extends Factory
{
    protected $model = Subscription::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'tenant_id' => 'sl_tenant_' . Str::lower(Str::random(12)),
            'empresa_id' => Empresa::factory(),
            'usuario_id' => null,
            'plan' => 'starter',
            'status' => 'active',
            'max_users' => 5,
            'max_invoices_month' => 200,
            'max_ai_queries_month' => 50,
            'current_period_end' => now()->addMonth(),
        ];
    }
}
