<?php

declare(strict_types=1);

namespace App\Http\Schemas;

use OpenApi\Attributes as OA;

#[OA\Schema(
    schema: 'Reserva',
    description: 'Esquema OpenAPI del modelo Reserva (tabla `reservas`).',
    required: ['empresa_id', 'cliente_id', 'servicio', 'fecha_inicio', 'fecha_fin'],
    properties: [
        new OA\Property(property: 'id', type: 'integer', readOnly: true),
        new OA\Property(property: 'empresa_id', type: 'integer'),
        new OA\Property(property: 'cliente_id', type: 'integer'),
        new OA\Property(property: 'usuario_id', type: 'integer', nullable: true),
        new OA\Property(property: 'servicio', type: 'string'),
        new OA\Property(property: 'fecha_inicio', type: 'string', format: 'date-time'),
        new OA\Property(property: 'fecha_fin', type: 'string', format: 'date-time'),
        new OA\Property(property: 'estado', type: 'string'),
        new OA\Property(property: 'monto_total', type: 'number', format: 'float'),
        new OA\Property(property: 'notas', type: 'string', nullable: true),
        new OA\Property(property: 'creado_en', type: 'string', format: 'date-time', nullable: true, readOnly: true),
        new OA\Property(property: 'actualizado_en', type: 'string', format: 'date-time', nullable: true, readOnly: true),
        new OA\Property(property: 'eliminado_en', type: 'string', format: 'date-time', nullable: true),
    ]
)]
class ReservaSchema
{
}
