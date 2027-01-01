<?php

declare(strict_types=1);

namespace App\Http\Schemas;

use OpenApi\Attributes as OA;

#[OA\Schema(
    schema: 'Caja',
    description: 'Esquema OpenAPI del modelo Caja (tabla `cajas`).',
    required: ['nombre'],
    properties: [
        new OA\Property(property: 'id', type: 'integer', readOnly: true),
        new OA\Property(property: 'sucursal_id', type: 'integer', nullable: true),
        new OA\Property(property: 'nombre', type: 'string'),
        new OA\Property(property: 'descripcion', type: 'string', nullable: true),
        new OA\Property(property: 'activo', type: 'boolean'),
        new OA\Property(property: 'eliminado', type: 'boolean'),
        new OA\Property(property: 'creado_en', type: 'string', format: 'date-time', nullable: true, readOnly: true),
        new OA\Property(property: 'actualizado_en', type: 'string', format: 'date-time', nullable: true, readOnly: true),
        new OA\Property(property: 'usuario_id', type: 'integer', nullable: true),
        new OA\Property(property: 'empresa_id', type: 'integer', nullable: true),
    ]
)]
class CajaSchema
{
}
