<?php

declare(strict_types=1);

namespace App\Http\Schemas;

use OpenApi\Attributes as OA;

#[OA\Schema(
    schema: 'RolUsuario',
    description: 'Esquema OpenAPI del modelo RolUsuario (tabla `rol_usuario`).',
    required: ['usuario_id', 'rol_id'],
    properties: [
        new OA\Property(property: 'id', type: 'integer', readOnly: true),
        new OA\Property(property: 'usuario_id', type: 'integer'),
        new OA\Property(property: 'rol_id', type: 'integer'),
        new OA\Property(property: 'activo', type: 'boolean'),
        new OA\Property(property: 'eliminado', type: 'boolean'),
        new OA\Property(property: 'creado_en', type: 'string', format: 'date-time', readOnly: true),
        new OA\Property(property: 'actualizado_en', type: 'string', format: 'date-time', readOnly: true),
    ]
)]
class RolUsuarioSchema
{
}
