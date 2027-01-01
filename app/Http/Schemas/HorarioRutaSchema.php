<?php

declare(strict_types=1);

namespace App\Http\Schemas;

use OpenApi\Attributes as OA;

#[OA\Schema(
    schema: 'HorarioRuta',
    description: 'Esquema OpenAPI del modelo HorarioRuta (tabla `horarios_ruta`).',
    required: ['ruta_id', 'fecha_salida', 'hora_salida', 'estado'],
    properties: [
        new OA\Property(property: 'id', type: 'integer', readOnly: true),
        new OA\Property(property: 'ruta_id', type: 'integer'),
        new OA\Property(property: 'bus_id', type: 'integer', nullable: true),
        new OA\Property(property: 'fecha_salida', type: 'string', format: 'date'),
        new OA\Property(property: 'hora_salida', type: 'string'),
        new OA\Property(property: 'fecha_llegada_estimada', type: 'string', format: 'date', nullable: true),
        new OA\Property(property: 'hora_llegada_estimada', type: 'string', nullable: true),
        new OA\Property(property: 'asientos_disponibles', type: 'integer', nullable: true),
        new OA\Property(property: 'estado', type: 'string'),
        new OA\Property(property: 'activo', type: 'boolean'),
        new OA\Property(property: 'creado_en', type: 'string', format: 'date-time', nullable: true, readOnly: true),
        new OA\Property(property: 'actualizado_en', type: 'string', format: 'date-time', nullable: true, readOnly: true),
        new OA\Property(property: 'empresa_id', type: 'integer', nullable: true),
    ]
)]
class HorarioRutaSchema
{
}
