<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\AiBatchJob;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin AiBatchJob
 */
class AiBatchJobResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'job_uuid' => $this->job_uuid,
            'empresa_id' => $this->empresa_id,
            'usuario_id' => $this->usuario_id,
            'type' => $this->type,
            'status' => $this->status,
            'total_items' => $this->total_items,
            'processed_items' => $this->processed_items,
            'failed_items' => $this->failed_items,
            'results' => $this->results,
            'error_message' => $this->error_message,
            'webhook_url' => $this->webhook_url,
            'started_at' => $this->started_at?->toIso8601String(),
            'completed_at' => $this->completed_at?->toIso8601String(),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
