<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\AuditLog;
use App\Models\Usuario;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<AuditLog>
 */
class AuditLogFactory extends Factory
{
    protected $model = AuditLog::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => null,
            'user_email' => $this->faker->safeEmail(),
            'user_name' => $this->faker->name(),
            'auditable_type' => Usuario::class,
            'auditable_id' => $this->faker->numberBetween(1, 1000),
            'action' => $this->faker->randomElement(['created', 'updated', 'deleted']),
            'old_values' => ['campo' => 'anterior'],
            'new_values' => ['campo' => 'nuevo'],
            'ip_address' => $this->faker->ipv4(),
            'user_agent' => 'PHPUnit/TestAgent',
            'request_method' => 'POST',
            'request_path' => '/api/v1/test',
            'involves_sensitive_data' => false,
            'sensitive_fields_mask' => null,
            'retention_expires_at' => now()->addYears(5),
            'is_archived' => false,
            'archived_at' => null,
            'change_reason' => null,
            'metadata' => ['source' => 'factory'],
        ];
    }
}
