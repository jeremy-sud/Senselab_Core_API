<?php

declare(strict_types=1);

namespace App\Http\Schemas;

use OpenApi\Attributes as OA;

#[OA\Schema(
    schema: 'SesionUsuario',
    description: 'Esquema OpenAPI del modelo SesionUsuario (tabla `sesiones_usuarios`).',
    required: ['usuario_id'],
    properties: [
        new OA\Property(property: 'id', type: 'integer', readOnly: true),
        new OA\Property(property: 'usuario_id', type: 'integer'),
        new OA\Property(property: 'ip_address', type: 'string', nullable: true),
        new OA\Property(property: 'user_agent', type: 'string', nullable: true),
        new OA\Property(property: 'ultimo_acceso', type: 'string', format: 'date-time'),
        new OA\Property(property: 'activo', type: 'boolean'),
        new OA\Property(property: 'creado_en', type: 'string', format: 'date-time', readOnly: true),
    ]
)]
class SesionUsuarioSchema
{
}
