<?php

declare(strict_types=1);

namespace App\Http\Schemas;

use OpenApi\Attributes as OA;

#[OA\Schema(
    schema: 'ApiIdempotencyKey',
    description: 'Esquema OpenAPI del modelo ApiIdempotencyKey (tabla `api_idempotency_keys`).',
    required: ['empresa_id', 'idempotency_key', 'method', 'route_hash', 'request_hash', 'status_code', 'response_body', 'expires_at'],
    properties: [
        new OA\Property(property: 'id', type: 'integer', readOnly: true),
        new OA\Property(property: 'empresa_id', type: 'integer'),
        new OA\Property(property: 'idempotency_key', type: 'string'),
        new OA\Property(property: 'method', type: 'string'),
        new OA\Property(property: 'route_hash', type: 'string'),
        new OA\Property(property: 'request_hash', type: 'string'),
        new OA\Property(property: 'status_code', type: 'integer'),
        new OA\Property(property: 'response_headers', type: 'array', items: new OA\Items(), nullable: true),
        new OA\Property(property: 'response_body', type: 'string'),
        new OA\Property(property: 'expires_at', type: 'string', format: 'date-time'),
        new OA\Property(property: 'created_at', type: 'string', format: 'date-time', nullable: true, readOnly: true),
        new OA\Property(property: 'updated_at', type: 'string', format: 'date-time', nullable: true, readOnly: true),
    ]
)]
class ApiIdempotencyKeySchema
{
}
