<?php

declare(strict_types=1);

namespace App\Http\Schemas;

use OpenApi\Attributes as OA;

#[OA\Schema(
    schema: 'AiBatchJob',
    description: 'Trabajo asíncrono de procesamiento en lote IA (tabla `ai_batch_jobs`).',
    required: ['job_uuid', 'type', 'status'],
    properties: [
        new OA\Property(property: 'id', type: 'integer', readOnly: true),
        new OA\Property(property: 'job_uuid', type: 'string', format: 'uuid'),
        new OA\Property(property: 'empresa_id', type: 'integer', readOnly: true),
        new OA\Property(property: 'usuario_id', type: 'integer', nullable: true),
        new OA\Property(property: 'type', type: 'string', enum: ['ocr_batch', 'cabys_batch']),
        new OA\Property(property: 'status', type: 'string', enum: ['queued', 'processing', 'completed', 'failed']),
        new OA\Property(property: 'total_items', type: 'integer'),
        new OA\Property(property: 'processed_items', type: 'integer'),
        new OA\Property(property: 'failed_items', type: 'integer'),
        new OA\Property(property: 'results', type: 'object', nullable: true),
        new OA\Property(property: 'error_message', type: 'string', nullable: true),
        new OA\Property(property: 'webhook_url', type: 'string', nullable: true),
        new OA\Property(property: 'started_at', type: 'string', format: 'date-time', nullable: true),
        new OA\Property(property: 'completed_at', type: 'string', format: 'date-time', nullable: true),
        new OA\Property(property: 'created_at', type: 'string', format: 'date-time', nullable: true, readOnly: true),
        new OA\Property(property: 'updated_at', type: 'string', format: 'date-time', nullable: true, readOnly: true),
    ]
)]
class AiBatchJobSchema
{
}
