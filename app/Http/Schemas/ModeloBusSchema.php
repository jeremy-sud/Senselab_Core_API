<?php

declare(strict_types=1);

namespace App\Http\Schemas;

use OpenApi\Attributes as OA;

#[OA\Schema(
    schema: 'ModeloBus',
    description: 'Esquema OpenAPI del modelo ModeloBus (tabla `modelos_buses`).',
    required: ['nombre'],
    properties: [
        new OA\Property(property: 'id', type: 'integer', readOnly: true),
        new OA\Property(property: 'nombre', type: 'string'),
        new OA\Property(property: 'creado_en', type: 'string', format: 'date-time', nullable: true, readOnly: true),
        new OA\Property(property: 'actualizado_en', type: 'string', format: 'date-time', nullable: true, readOnly: true),
    ]
)]
class ModeloBusSchema
{
}
