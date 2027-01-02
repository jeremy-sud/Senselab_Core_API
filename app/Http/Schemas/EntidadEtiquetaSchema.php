<?php

declare(strict_types=1);

namespace App\Http\Schemas;

use OpenApi\Attributes as OA;

#[OA\Schema(
    schema: 'EntidadEtiqueta',
    description: 'Esquema OpenAPI del modelo EntidadEtiqueta (tabla `entidad_etiquetas`).',
    required: ['etiqueta_id', 'entidad_tipo', 'entidad_id'],
    properties: [
        new OA\Property(property: 'id', type: 'integer', readOnly: true),
        new OA\Property(property: 'etiqueta_id', type: 'integer'),
        new OA\Property(property: 'entidad_tipo', type: 'string'),
        new OA\Property(property: 'entidad_id', type: 'integer'),
        new OA\Property(property: 'activo', type: 'boolean'),
        new OA\Property(property: 'creado_en', type: 'string', format: 'date-time', nullable: true, readOnly: true),
        new OA\Property(property: 'actualizado_en', type: 'string', format: 'date-time', nullable: true, readOnly: true),
    ]
)]
class EntidadEtiquetaSchema
{
}
