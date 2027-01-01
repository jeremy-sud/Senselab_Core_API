<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\ApiKey;
use App\Models\Empresa;
use Illuminate\Database\Eloquent\Factories\Factory;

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
        $env = $this->faker->randomElement(['live', 'sandbox']);
        $prefix = $env === 'live' ? 'sl_live_' : 'sl_sandbox_';
        $raw = $prefix . bin2hex(random_bytes(32));

        return [
            'empresa_id' => Empresa::factory(),
            'name' => $this->faker->words(3, true),
            'prefix' => $prefix,
            'token_hash' => hash('sha256', $raw),
            'environment' => $env,
            'scopes' => ['invoices:read', 'invoices:write'],
            'expires_at' => null,
            'allowed_ips' => null,
            'rotated_from_id' => null,
            'grace_until' => null,
            'created_by_usuario_id' => null,
            'activo' => true,
            'last_used_at' => null,
        ];
    }
}
