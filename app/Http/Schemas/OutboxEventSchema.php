<?php

declare(strict_types=1);

namespace App\Http\Schemas;

use OpenApi\Attributes as OA;

#[OA\Schema(
    schema: 'OutboxEvent',
    description: 'Esquema OpenAPI del modelo OutboxEvent (tabla `outbox_events`).',
    required: ['uuid', 'empresa_id', 'aggregate_type', 'event_type', 'payload'],
    properties: [
        new OA\Property(property: 'id', type: 'integer', readOnly: true),
        new OA\Property(property: 'uuid', type: 'string'),
        new OA\Property(property: 'empresa_id', type: 'integer'),
        new OA\Property(property: 'aggregate_type', type: 'string'),
        new OA\Property(property: 'aggregate_id', type: 'string', nullable: true),
        new OA\Property(property: 'event_type', type: 'string'),
        new OA\Property(property: 'channel', type: 'string'),
        new OA\Property(property: 'payload', type: 'array', items: new OA\Items()),
        new OA\Property(property: 'status', type: 'string'),
        new OA\Property(property: 'attempts', type: 'integer'),
        new OA\Property(property: 'max_attempts', type: 'integer'),
        new OA\Property(property: 'available_at', type: 'string', format: 'date-time'),
        new OA\Property(property: 'dispatched_at', type: 'string', format: 'date-time', nullable: true),
        new OA\Property(property: 'failed_at', type: 'string', format: 'date-time', nullable: true),
        new OA\Property(property: 'last_error', type: 'string', nullable: true),
        new OA\Property(property: 'created_at', type: 'string', format: 'date-time', nullable: true, readOnly: true),
        new OA\Property(property: 'updated_at', type: 'string', format: 'date-time', nullable: true, readOnly: true),
    ]
)]
class OutboxEventSchema
{
}
