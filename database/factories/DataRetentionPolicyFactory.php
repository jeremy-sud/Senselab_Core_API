<?php

namespace Database\Factories;

use App\Models\DataRetentionPolicy;
use App\Models\Empresa;
use App\Models\Usuario;
use Illuminate\Database\Eloquent\Factories\Factory;

class DataRetentionPolicyFactory extends Factory
{
    protected $model = DataRetentionPolicy::class;

    public function definition(): array
    {
        return [
            'empresa_id' => Empresa::factory(),
            'name' => $this->faker->unique()->words(3, true),
            'description' => $this->faker->sentence(),
            'table_name' => $this->faker->randomElement(['notificaciones', 'log_acceso_sistema', 'sesiones_usuarios']),
            'columns' => ['*'],
            'conditions' => [],
            'retention_days' => $this->faker->randomElement([90, 180, 365, 730]),
            'retention_period' => $this->faker->randomElement(['3 months', '6 months', '1 year', '2 years']),
            'action_on_expiry' => $this->faker->randomElement(['soft_delete', 'anonymize', 'archive']),
            'archive_location' => $this->faker->optional()->word(),
            'anonymize_columns' => [],
            'anonymize_strategy' => $this->faker->optional()->randomElement(['hash', 'mask', 'null']),
            'enabled' => $this->faker->boolean(80),
            'auto_execute' => $this->faker->boolean(50),
            'cron_expression' => '0 2 * * 0',
            'rows_affected' => 0,
            'metadata' => [],
            'created_by' => Usuario::factory(),
        ];
    }
}
