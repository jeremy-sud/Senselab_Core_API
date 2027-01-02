<?php

declare(strict_types=1);

namespace App\Http\Schemas;

use OpenApi\Attributes as OA;

#[OA\Schema(
    schema: 'Etiqueta',
    description: 'Esquema OpenAPI del modelo Etiqueta (tabla `etiquetas`).',
    required: ['empresa_id', 'nombre'],
    properties: [
        new OA\Property(property: 'id', type: 'integer', readOnly: true),
        new OA\Property(property: 'empresa_id', type: 'integer'),
        new OA\Property(property: 'nombre', type: 'string'),
        new OA\Property(property: 'color_hex', type: 'string'),
        new OA\Property(property: 'activo', type: 'boolean'),
        new OA\Property(property: 'creado_en', type: 'string', format: 'date-time', nullable: true, readOnly: true),
        new OA\Property(property: 'actualizado_en', type: 'string', format: 'date-time', nullable: true, readOnly: true),
    ]
)]
class EtiquetaSchema
{
}
