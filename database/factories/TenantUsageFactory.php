<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\TenantUsage;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<TenantUsage>
 */
class TenantUsageFactory extends Factory
{
    protected $model = TenantUsage::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'tenant_id' => 'sl_tenant_' . Str::lower(Str::random(12)),
            'active_users_count' => 1,
            'invoices_count_current_month' => 0,
            'ai_queries_count_current_month' => 0,
        ];
    }
}
