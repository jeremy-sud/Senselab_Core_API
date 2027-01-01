<?php

declare(strict_types=1);

namespace App\Http\Schemas;

use OpenApi\Attributes as OA;

#[OA\Schema(
    schema: 'AuditoriaActividad',
    description: 'Esquema OpenAPI del modelo AuditoriaActividad (tabla `auditoria_actividades`).',
    required: ['empresa_id', 'accion', 'tabla'],
    properties: [
        new OA\Property(property: 'id', type: 'integer', readOnly: true),
        new OA\Property(property: 'usuario_id', type: 'integer', nullable: true),
        new OA\Property(property: 'empresa_id', type: 'integer'),
        new OA\Property(property: 'accion', type: 'string'),
        new OA\Property(property: 'tabla', type: 'string'),
        new OA\Property(property: 'registro_id', type: 'integer', nullable: true),
        new OA\Property(property: 'datos_anteriores', type: 'array', items: new OA\Items(), nullable: true),
        new OA\Property(property: 'datos_nuevos', type: 'array', items: new OA\Items(), nullable: true),
        new OA\Property(property: 'ip_address', type: 'string', nullable: true),
        new OA\Property(property: 'user_agent', type: 'string', nullable: true),
        new OA\Property(property: 'creado_en', type: 'string', format: 'date-time', readOnly: true),
    ]
)]
class AuditoriaActividadSchema
{
}
