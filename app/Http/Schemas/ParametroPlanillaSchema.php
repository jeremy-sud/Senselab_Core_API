<?php

declare(strict_types=1);

namespace App\Http\Schemas;

use OpenApi\Attributes as OA;

#[OA\Schema(
    schema: 'ParametroPlanilla',
    description: 'Esquema OpenAPI del modelo ParametroPlanilla (tabla `parametros_planilla`).',
    required: ['vigente_desde', 'tipo', 'clave', 'nombre'],
    properties: [
        new OA\Property(property: 'id', type: 'integer', readOnly: true),
        new OA\Property(property: 'vigente_desde', type: 'string', format: 'date'),
        new OA\Property(property: 'vigente_hasta', type: 'string', format: 'date', nullable: true),
        new OA\Property(property: 'tipo', type: 'string'),
        new OA\Property(property: 'clave', type: 'string'),
        new OA\Property(property: 'nombre', type: 'string'),
        new OA\Property(property: 'porcentaje', type: 'number', format: 'float', nullable: true),
        new OA\Property(property: 'monto_desde', type: 'number', format: 'float', nullable: true),
        new OA\Property(property: 'monto_hasta', type: 'number', format: 'float', nullable: true),
        new OA\Property(property: 'monto_fijo', type: 'number', format: 'float', nullable: true),
        new OA\Property(property: 'orden', type: 'integer'),
        new OA\Property(property: 'descripcion', type: 'string', nullable: true),
        new OA\Property(property: 'activo', type: 'boolean'),
        new OA\Property(property: 'created_at', type: 'string', format: 'date-time', nullable: true, readOnly: true),
        new OA\Property(property: 'updated_at', type: 'string', format: 'date-time', nullable: true, readOnly: true),
    ]
)]
class ParametroPlanillaSchema
{
}
