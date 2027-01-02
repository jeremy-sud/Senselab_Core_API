<?php

declare(strict_types=1);

namespace App\Http\Schemas;

use OpenApi\Attributes as OA;

#[OA\Schema(
    schema: 'BusPlantillaAsiento',
    description: 'Esquema OpenAPI del modelo BusPlantillaAsiento (tabla `bus_plantillas_asientos`).',
    required: ['empresa_id', 'nombre'],
    properties: [
        new OA\Property(property: 'id', type: 'integer', readOnly: true),
        new OA\Property(property: 'empresa_id', type: 'integer'),
        new OA\Property(property: 'nombre', type: 'string'),
        new OA\Property(property: 'descripcion', type: 'string', nullable: true),
        new OA\Property(property: 'pisos', type: 'integer'),
        new OA\Property(property: 'total_asientos', type: 'integer'),
        new OA\Property(property: 'filas_piso_1', type: 'integer'),
        new OA\Property(property: 'columnas_piso_1', type: 'integer'),
        new OA\Property(property: 'filas_piso_2', type: 'integer', nullable: true),
        new OA\Property(property: 'columnas_piso_2', type: 'integer', nullable: true),
        new OA\Property(property: 'activo', type: 'boolean'),
        new OA\Property(property: 'eliminado', type: 'boolean'),
        new OA\Property(property: 'creado_en', type: 'string', format: 'date-time', readOnly: true),
        new OA\Property(property: 'actualizado_en', type: 'string', format: 'date-time', readOnly: true),
    ]
)]
class BusPlantillaAsientoSchema
{
}
