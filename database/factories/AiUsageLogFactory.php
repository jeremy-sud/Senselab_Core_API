<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\AiUsageLog;
use App\Models\Empresa;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<AiUsageLog>
 */
class AiUsageLogFactory extends Factory
{
    protected $model = AiUsageLog::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $prompt = $this->faker->numberBetween(50, 1200);
        $completion = $this->faker->numberBetween(20, 800);

        return [
            'empresa_id' => Empresa::factory(),
            'usuario_id' => null,
            'provider' => 'gemini',
            'module' => $this->faker->randomElement(['chatbot', 'ocr', 'cabys', 'reconciliation', 'embeddings']),
            'model' => 'gemini-2.5-flash',
            'prompt_tokens' => $prompt,
            'completion_tokens' => $completion,
            'total_tokens' => $prompt + $completion,
            'latency_ms' => $this->faker->numberBetween(120, 2400),
            'estimated_cost_usd' => '0.000450',
            'cache_hit' => false,
            'status' => 'success',
            'error_code' => null,
            'metadata' => null,
            'created_at' => now(),
        ];
    }
}
