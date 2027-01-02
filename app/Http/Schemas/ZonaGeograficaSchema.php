<?php

declare(strict_types=1);

namespace App\Http\Schemas;

use OpenApi\Attributes as OA;

#[OA\Schema(
    schema: 'ZonaGeografica',
    description: 'Esquema OpenAPI del modelo ZonaGeografica (tabla `zonas_geograficas`).',
    required: ['codigo', 'nombre', 'tipo'],
    properties: [
        new OA\Property(property: 'id', type: 'integer', readOnly: true),
        new OA\Property(property: 'empresa_id', type: 'integer', nullable: true),
        new OA\Property(property: 'codigo', type: 'string'),
        new OA\Property(property: 'nombre', type: 'string'),
        new OA\Property(property: 'tipo', type: 'string'),
        new OA\Property(property: 'zona_padre_id', type: 'integer', nullable: true),
        new OA\Property(property: 'provincias_incluidas', type: 'array', items: new OA\Items(), nullable: true),
        new OA\Property(property: 'vendedor_asignado_id', type: 'integer', nullable: true),
        new OA\Property(property: 'activa', type: 'boolean'),
        new OA\Property(property: 'eliminado', type: 'boolean'),
        new OA\Property(property: 'creado_en', type: 'string', format: 'date-time', nullable: true, readOnly: true),
        new OA\Property(property: 'actualizado_en', type: 'string', format: 'date-time', nullable: true, readOnly: true),
    ]
)]
class ZonaGeograficaSchema
{
}
