<?php

declare(strict_types=1);

namespace App\Http\Schemas;

use OpenApi\Attributes as OA;

#[OA\Schema(
    schema: 'FeOAuthToken',
    description: 'Esquema OpenAPI del modelo FeOAuthToken (tabla `fe_oauth_tokens`).',
    required: ['ambiente', 'expires_in', 'expires_at'],
    properties: [
        new OA\Property(property: 'id', type: 'integer', readOnly: true),
        new OA\Property(property: 'ambiente', type: 'string'),
        new OA\Property(property: 'token_type', type: 'string'),
        new OA\Property(property: 'expires_in', type: 'integer'),
        new OA\Property(property: 'expires_at', type: 'string', format: 'date-time'),
        new OA\Property(property: 'scope', type: 'string', nullable: true),
        new OA\Property(property: 'activo', type: 'boolean'),
        new OA\Property(property: 'uso_contador', type: 'integer'),
        new OA\Property(property: 'ultimo_uso', type: 'string', format: 'date-time', nullable: true),
        new OA\Property(property: 'metadata', type: 'array', items: new OA\Items(), nullable: true),
        new OA\Property(property: 'created_at', type: 'string', format: 'date-time', nullable: true, readOnly: true),
        new OA\Property(property: 'updated_at', type: 'string', format: 'date-time', nullable: true, readOnly: true),
        new OA\Property(property: 'empresa_id', type: 'integer', nullable: true),
    ]
)]
class FeOAuthTokenSchema
{
}
