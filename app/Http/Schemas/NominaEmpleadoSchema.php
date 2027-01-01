<?php

declare(strict_types=1);

namespace App\Http\Schemas;

use OpenApi\Attributes as OA;

#[OA\Schema(
    schema: 'NominaEmpleado',
    description: 'Esquema OpenAPI del modelo NominaEmpleado (tabla `nomina_empleados`).',
    required: ['periodo_nomina_id', 'empleado_id'],
    properties: [
        new OA\Property(property: 'id', type: 'integer', readOnly: true),
        new OA\Property(property: 'periodo_nomina_id', type: 'integer'),
        new OA\Property(property: 'empleado_id', type: 'integer'),
        new OA\Property(property: 'salario_bruto', type: 'number', format: 'float'),
        new OA\Property(property: 'horas_extras', type: 'number', format: 'float'),
        new OA\Property(property: 'monto_horas_extras', type: 'number', format: 'float'),
        new OA\Property(property: 'bonificaciones', type: 'number', format: 'float'),
        new OA\Property(property: 'total_devengado', type: 'number', format: 'float'),
        new OA\Property(property: 'deducciones_ccss', type: 'number', format: 'float'),
        new OA\Property(property: 'deducciones_impuesto_renta', type: 'number', format: 'float'),
        new OA\Property(property: 'otras_deducciones', type: 'number', format: 'float'),
        new OA\Property(property: 'total_deducciones', type: 'number', format: 'float'),
        new OA\Property(property: 'salario_neto', type: 'number', format: 'float'),
        new OA\Property(property: 'observaciones', type: 'string', nullable: true),
        new OA\Property(property: 'activo', type: 'boolean'),
        new OA\Property(property: 'eliminado', type: 'boolean'),
        new OA\Property(property: 'creado_en', type: 'string', format: 'date-time', readOnly: true),
        new OA\Property(property: 'actualizado_en', type: 'string', format: 'date-time', readOnly: true),
        new OA\Property(property: 'empresa_id', type: 'integer', nullable: true),
    ]
)]
class NominaEmpleadoSchema
{
}
