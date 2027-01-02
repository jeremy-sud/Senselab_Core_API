<?php

declare(strict_types=1);

namespace App\Http\Schemas;

use OpenApi\Attributes as OA;

#[OA\Schema(
    schema: 'DeduccionLegal',
    description: 'Esquema OpenAPI del modelo DeduccionLegal (tabla `deducciones_legales`).',
    required: ['codigo', 'nombre', 'tipo'],
    properties: [
        new OA\Property(property: 'id', type: 'integer', readOnly: true),
        new OA\Property(property: 'codigo', type: 'string'),
        new OA\Property(property: 'nombre', type: 'string'),
        new OA\Property(property: 'descripcion', type: 'string', nullable: true),
        new OA\Property(property: 'tipo', type: 'string'),
        new OA\Property(property: 'porcentaje_base', type: 'number', format: 'float', nullable: true),
        new OA\Property(property: 'monto_fijo', type: 'number', format: 'float', nullable: true),
        new OA\Property(property: 'aplica_sobre', type: 'string'),
        new OA\Property(property: 'es_obligatoria', type: 'boolean'),
        new OA\Property(property: 'activa', type: 'boolean'),
        new OA\Property(property: 'eliminado', type: 'boolean'),
        new OA\Property(property: 'created_at', type: 'string', format: 'date-time', nullable: true, readOnly: true),
        new OA\Property(property: 'updated_at', type: 'string', format: 'date-time', nullable: true, readOnly: true),
    ]
)]
class DeduccionLegalSchema
{
}
