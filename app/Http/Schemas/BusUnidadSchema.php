<?php

declare(strict_types=1);

namespace App\Http\Schemas;

use OpenApi\Attributes as OA;

#[OA\Schema(
    schema: 'BusUnidad',
    description: 'Esquema OpenAPI del modelo BusUnidad (tabla `buses_unidades`).',
    required: ['empresa_id', 'placa', 'capacidad_asientos'],
    properties: [
        new OA\Property(property: 'id', type: 'integer', readOnly: true),
        new OA\Property(property: 'empresa_id', type: 'integer'),
        new OA\Property(property: 'placa', type: 'string'),
        new OA\Property(property: 'modelo_id', type: 'integer', nullable: true),
        new OA\Property(property: 'capacidad_asientos', type: 'integer'),
        new OA\Property(property: 'identificador_interno', type: 'string', nullable: true),
        new OA\Property(property: 'activo', type: 'boolean'),
        new OA\Property(property: 'eliminado', type: 'boolean'),
        new OA\Property(property: 'creado_en', type: 'string', format: 'date-time', nullable: true, readOnly: true),
        new OA\Property(property: 'actualizado_en', type: 'string', format: 'date-time', nullable: true, readOnly: true),
        new OA\Property(property: 'cantidad_pisos', type: 'integer'),
        new OA\Property(property: 'plantilla_id', type: 'integer', nullable: true),
        new OA\Property(property: 'layout_matriz_cache', type: 'array', items: new OA\Items(), nullable: true),
    ]
)]
class BusUnidadSchema
{
}
