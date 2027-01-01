<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\ApiIdempotencyKey;
use App\Models\Empresa;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<ApiIdempotencyKey>
 */
class ApiIdempotencyKeyFactory extends Factory
{
    protected $model = ApiIdempotencyKey::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'empresa_id' => Empresa::factory(),
            'idempotency_key' => (string) Str::uuid(),
            'method' => 'POST',
            'route_hash' => hash('sha256', 'POST|/api/ventas'),
            'request_hash' => hash('sha256', '{}'),
            'status_code' => 201,
            'response_headers' => ['Content-Type' => 'application/json'],
            'response_body' => json_encode(['success' => true, 'data' => ['id' => 1]], JSON_THROW_ON_ERROR),
            'expires_at' => now()->addHours(24),
        ];
    }
}
