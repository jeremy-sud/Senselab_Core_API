<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\Empresa;
use App\Models\OutboxEvent;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<OutboxEvent>
 */
class OutboxEventFactory extends Factory
{
    protected $model = OutboxEvent::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'uuid' => (string) Str::uuid(),
            'empresa_id' => Empresa::factory(),
            'aggregate_type' => 'venta',
            'aggregate_id' => (string) $this->faker->numberBetween(1, 99999),
            'event_type' => 'venta.creada',
            'channel' => OutboxEvent::CHANNEL_WEBHOOK,
            'payload' => ['venta_id' => 1, 'total' => 10000],
            'status' => OutboxEvent::STATUS_PENDING,
            'attempts' => 0,
            'max_attempts' => 5,
            'available_at' => now(),
            'dispatched_at' => null,
            'failed_at' => null,
            'last_error' => null,
        ];
    }
}
