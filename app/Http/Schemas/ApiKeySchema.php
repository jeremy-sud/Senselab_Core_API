<?php

declare(strict_types=1);

namespace App\Http\Schemas;

use OpenApi\Attributes as OA;

#[OA\Schema(
    schema: 'ApiKey',
    description: 'Esquema OpenAPI del modelo ApiKey (tabla `api_keys`).',
    required: ['empresa_id', 'name', 'prefix'],
    properties: [
        new OA\Property(property: 'id', type: 'integer', readOnly: true),
        new OA\Property(property: 'empresa_id', type: 'integer'),
        new OA\Property(property: 'name', type: 'string'),
        new OA\Property(property: 'prefix', type: 'string'),
        new OA\Property(property: 'environment', type: 'string'),
        new OA\Property(property: 'activo', type: 'boolean'),
        new OA\Property(property: 'last_used_at', type: 'string', format: 'date-time', nullable: true),
        new OA\Property(property: 'created_at', type: 'string', format: 'date-time', nullable: true, readOnly: true),
        new OA\Property(property: 'updated_at', type: 'string', format: 'date-time', nullable: true, readOnly: true),
        new OA\Property(property: 'scopes', type: 'array', items: new OA\Items(), nullable: true),
        new OA\Property(property: 'expires_at', type: 'string', format: 'date-time', nullable: true),
        new OA\Property(property: 'allowed_ips', type: 'array', items: new OA\Items(), nullable: true),
        new OA\Property(property: 'rotated_from_id', type: 'integer', nullable: true),
        new OA\Property(property: 'grace_until', type: 'string', format: 'date-time', nullable: true),
        new OA\Property(property: 'created_by_usuario_id', type: 'integer', nullable: true),
    ]
)]
class ApiKeySchema
{
}
