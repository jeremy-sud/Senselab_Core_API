<?php

declare(strict_types=1);

namespace App\Http\Schemas;

use OpenApi\Attributes as OA;

#[OA\Schema(
    schema: 'BusAsiento',
    description: 'Esquema OpenAPI del modelo BusAsiento (tabla `bus_asientos`).',
    required: ['empresa_id', 'fila', 'columna'],
    properties: [
        new OA\Property(property: 'id', type: 'integer', readOnly: true),
        new OA\Property(property: 'empresa_id', type: 'integer'),
        new OA\Property(property: 'plantilla_id', type: 'integer', nullable: true),
        new OA\Property(property: 'bus_id', type: 'integer', nullable: true),
        new OA\Property(property: 'piso', type: 'integer'),
        new OA\Property(property: 'fila', type: 'integer'),
        new OA\Property(property: 'columna', type: 'integer'),
        new OA\Property(property: 'tipo_elemento', type: 'string'),
        new OA\Property(property: 'numero_asiento', type: 'string', nullable: true),
        new OA\Property(property: 'clase', type: 'string'),
        new OA\Property(property: 'ubicacion', type: 'string', nullable: true),
        new OA\Property(property: 'es_asiento', type: 'boolean'),
        new OA\Property(property: 'activo', type: 'boolean'),
        new OA\Property(property: 'eliminado', type: 'boolean'),
        new OA\Property(property: 'creado_en', type: 'string', format: 'date-time', readOnly: true),
        new OA\Property(property: 'actualizado_en', type: 'string', format: 'date-time', readOnly: true),
    ]
)]
class BusAsientoSchema
{
}
