<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\ApiKey;
use App\Models\Empresa;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<ApiKey>
 */
class ApiKeyFactory extends Factory
{
    protected $model = ApiKey::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $rawToken = 'sk_test_' . Str::random(40);

        return [
            'empresa_id' => Empresa::factory(),
            'name' => $this->faker->word() . ' ' . $this->faker->word() . ' Key',
            'prefix' => substr($rawToken, 0, 12),
            'token_hash' => hash('sha256', $rawToken),
            'environment' => 'sandbox',
            'scopes' => ['invoices:read', 'invoices:write'],
            'activo' => true,
            'last_used_at' => null,
        ];
    }

    public function live(): static
    {
        return $this->state(fn () => ['environment' => 'live']);
    }

    public function inactive(): static
    {
        return $this->state(fn () => ['activo' => false]);
    }
}
