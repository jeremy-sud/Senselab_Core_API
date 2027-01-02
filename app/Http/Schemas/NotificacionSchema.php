<?php

declare(strict_types=1);

namespace App\Http\Schemas;

use OpenApi\Attributes as OA;

#[OA\Schema(
    schema: 'Notificacion',
    description: 'Esquema OpenAPI del modelo Notificacion (tabla `notificaciones`).',
    required: ['usuario_id', 'empresa_id', 'tipo', 'titulo', 'mensaje'],
    properties: [
        new OA\Property(property: 'id', type: 'integer', readOnly: true),
        new OA\Property(property: 'usuario_id', type: 'integer'),
        new OA\Property(property: 'empresa_id', type: 'integer'),
        new OA\Property(property: 'tipo', type: 'string'),
        new OA\Property(property: 'titulo', type: 'string'),
        new OA\Property(property: 'mensaje', type: 'string'),
        new OA\Property(property: 'datos', type: 'array', items: new OA\Items(), nullable: true),
        new OA\Property(property: 'leida', type: 'boolean'),
        new OA\Property(property: 'leida_en', type: 'string', format: 'date-time', nullable: true),
        new OA\Property(property: 'url', type: 'string', nullable: true),
        new OA\Property(property: 'prioridad', type: 'integer'),
        new OA\Property(property: 'creado_en', type: 'string', format: 'date-time', readOnly: true),
    ]
)]
class NotificacionSchema
{
}
