<?php

declare(strict_types=1);

namespace App\Http\Schemas;

use OpenApi\Attributes as OA;

#[OA\Schema(
    schema: 'Presupuesto',
    description: 'Esquema OpenAPI del modelo Presupuesto (tabla `presupuestos`).',
    required: ['empresa_id', 'nombre', 'periodo_inicio', 'periodo_fin', 'estado'],
    properties: [
        new OA\Property(property: 'id', type: 'integer', readOnly: true),
        new OA\Property(property: 'empresa_id', type: 'integer'),
        new OA\Property(property: 'nombre', type: 'string'),
        new OA\Property(property: 'periodo_inicio', type: 'string', format: 'date'),
        new OA\Property(property: 'periodo_fin', type: 'string', format: 'date'),
        new OA\Property(property: 'estado', type: 'string'),
        new OA\Property(property: 'activo', type: 'boolean'),
        new OA\Property(property: 'eliminado', type: 'boolean'),
        new OA\Property(property: 'creado_en', type: 'string', format: 'date-time', nullable: true, readOnly: true),
        new OA\Property(property: 'actualizado_en', type: 'string', format: 'date-time', nullable: true, readOnly: true),
    ]
)]
class PresupuestoSchema
{
}
