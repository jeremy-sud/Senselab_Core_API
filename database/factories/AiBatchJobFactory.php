<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\AiBatchJob;
use App\Models\Empresa;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<AiBatchJob>
 */
class AiBatchJobFactory extends Factory
{
    protected $model = AiBatchJob::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'empresa_id' => Empresa::factory(),
            'usuario_id' => null,
            'job_uuid' => Str::uuid()->toString(),
            'type' => AiBatchJob::TYPE_CABYS_BATCH,
            'status' => AiBatchJob::STATUS_QUEUED,
            'total_items' => 2,
            'processed_items' => 0,
            'failed_items' => 0,
            'payload' => ['products' => []],
            'results' => null,
            'error_message' => null,
            'webhook_url' => null,
            'started_at' => null,
            'completed_at' => null,
        ];
    }
}
