<?php

declare(strict_types=1);

namespace App\Http\Schemas;

use OpenApi\Attributes as OA;

#[OA\Schema(
    schema: 'CodigoActividadEconomica',
    description: 'Esquema OpenAPI del modelo CodigoActividadEconomica (tabla `codigos_actividad_economica`).',
    required: ['codigo', 'descripcion'],
    properties: [
        new OA\Property(property: 'id', type: 'integer', readOnly: true),
        new OA\Property(property: 'codigo', type: 'string'),
        new OA\Property(property: 'descripcion', type: 'string'),
        new OA\Property(property: 'categoria_principal', type: 'string', nullable: true),
        new OA\Property(property: 'activo', type: 'boolean'),
        new OA\Property(property: 'eliminado', type: 'boolean'),
        new OA\Property(property: 'created_at', type: 'string', format: 'date-time', nullable: true, readOnly: true),
        new OA\Property(property: 'updated_at', type: 'string', format: 'date-time', nullable: true, readOnly: true),
    ]
)]
class CodigoActividadEconomicaSchema
{
}
