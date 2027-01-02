<?php

declare(strict_types=1);

namespace App\Http\Schemas;

use OpenApi\Attributes as OA;

#[OA\Schema(
    schema: 'TipoCliente',
    description: 'Esquema OpenAPI del modelo TipoCliente (tabla `tipos_clientes`).',
    required: ['codigo', 'nombre'],
    properties: [
        new OA\Property(property: 'id', type: 'integer', readOnly: true),
        new OA\Property(property: 'codigo', type: 'string'),
        new OA\Property(property: 'nombre', type: 'string'),
        new OA\Property(property: 'descripcion', type: 'string', nullable: true),
        new OA\Property(property: 'descuento_default', type: 'number', format: 'float'),
        new OA\Property(property: 'dias_credito_default', type: 'integer'),
        new OA\Property(property: 'activo', type: 'boolean'),
        new OA\Property(property: 'eliminado', type: 'boolean'),
        new OA\Property(property: 'created_at', type: 'string', format: 'date-time', nullable: true, readOnly: true),
        new OA\Property(property: 'updated_at', type: 'string', format: 'date-time', nullable: true, readOnly: true),
    ]
)]
class TipoClienteSchema
{
}
