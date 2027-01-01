<?php

declare(strict_types=1);

namespace App\Http\Schemas;

use OpenApi\Attributes as OA;

#[OA\Schema(
    schema: 'TipoComprobanteFe',
    description: 'Esquema OpenAPI del modelo TipoComprobanteFe (tabla `tipos_comprobantes_fe`).',
    required: ['codigo_dgt', 'nombre'],
    properties: [
        new OA\Property(property: 'id', type: 'integer', readOnly: true),
        new OA\Property(property: 'codigo_dgt', type: 'string'),
        new OA\Property(property: 'nombre', type: 'string'),
        new OA\Property(property: 'descripcion', type: 'string', nullable: true),
        new OA\Property(property: 'requiere_referencia', type: 'boolean'),
        new OA\Property(property: 'permite_exportacion', type: 'boolean'),
        new OA\Property(property: 'activo', type: 'boolean'),
        new OA\Property(property: 'eliminado', type: 'boolean'),
        new OA\Property(property: 'created_at', type: 'string', format: 'date-time', nullable: true, readOnly: true),
        new OA\Property(property: 'updated_at', type: 'string', format: 'date-time', nullable: true, readOnly: true),
    ]
)]
class TipoComprobanteFeSchema
{
}
