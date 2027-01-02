<?php

declare(strict_types=1);

namespace App\Http\Schemas;

use OpenApi\Attributes as OA;

#[OA\Schema(
    schema: 'RolPermiso',
    description: 'Esquema OpenAPI del modelo RolPermiso (tabla `roles_permisos`).',
    required: ['rol_id', 'permiso_id'],
    properties: [
        new OA\Property(property: 'id', type: 'integer', readOnly: true),
        new OA\Property(property: 'rol_id', type: 'integer'),
        new OA\Property(property: 'permiso_id', type: 'integer'),
        new OA\Property(property: 'activo', type: 'boolean'),
        new OA\Property(property: 'creado_en', type: 'string', format: 'date-time', readOnly: true),
        new OA\Property(property: 'actualizado_en', type: 'string', format: 'date-time', readOnly: true),
    ]
)]
class RolPermisoSchema
{
}
