<?php

declare(strict_types=1);

namespace App\Http\Schemas;

use OpenApi\Attributes as OA;

#[OA\Schema(
    schema: 'Ruta',
    description: 'Esquema OpenAPI del modelo Ruta (tabla `rutas`).',
    required: ['empresa_id', 'nombre', 'origen', 'destino', 'tarifa_base'],
    properties: [
        new OA\Property(property: 'id', type: 'integer', readOnly: true),
        new OA\Property(property: 'empresa_id', type: 'integer'),
        new OA\Property(property: 'nombre', type: 'string'),
        new OA\Property(property: 'origen', type: 'string'),
        new OA\Property(property: 'destino', type: 'string'),
        new OA\Property(property: 'distancia_km', type: 'number', format: 'float', nullable: true),
        new OA\Property(property: 'duracion_estimada', type: 'integer', nullable: true),
        new OA\Property(property: 'tarifa_base', type: 'number', format: 'float'),
        new OA\Property(property: 'observaciones', type: 'string', nullable: true),
        new OA\Property(property: 'activo', type: 'boolean'),
        new OA\Property(property: 'eliminado', type: 'boolean'),
        new OA\Property(property: 'creado_en', type: 'string', format: 'date-time', readOnly: true),
        new OA\Property(property: 'actualizado_en', type: 'string', format: 'date-time', readOnly: true),
    ]
)]
class RutaSchema
{
}
