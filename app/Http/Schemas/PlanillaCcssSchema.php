<?php

declare(strict_types=1);

namespace App\Http\Schemas;

use OpenApi\Attributes as OA;

#[OA\Schema(
    schema: 'PlanillaCcss',
    description: 'Esquema OpenAPI del modelo PlanillaCcss (tabla `planillas_ccss`).',
    required: ['empresa_id', 'periodo', 'fecha_generacion', 'total_empleados', 'total_salarios', 'total_cuota_obrera', 'total_cuota_patronal', 'total_a_pagar'],
    properties: [
        new OA\Property(property: 'id', type: 'integer', readOnly: true),
        new OA\Property(property: 'empresa_id', type: 'integer'),
        new OA\Property(property: 'periodo_nomina_id', type: 'integer', nullable: true),
        new OA\Property(property: 'periodo', type: 'string'),
        new OA\Property(property: 'fecha_generacion', type: 'string', format: 'date'),
        new OA\Property(property: 'fecha_presentacion', type: 'string', format: 'date', nullable: true),
        new OA\Property(property: 'numero_planilla', type: 'string', nullable: true),
        new OA\Property(property: 'total_empleados', type: 'integer'),
        new OA\Property(property: 'total_salarios', type: 'number', format: 'float'),
        new OA\Property(property: 'total_cuota_obrera', type: 'number', format: 'float'),
        new OA\Property(property: 'total_cuota_patronal', type: 'number', format: 'float'),
        new OA\Property(property: 'total_a_pagar', type: 'number', format: 'float'),
        new OA\Property(property: 'archivo_xml', type: 'string', nullable: true),
        new OA\Property(property: 'archivo_pdf', type: 'string', nullable: true),
        new OA\Property(property: 'estado', type: 'string'),
        new OA\Property(property: 'fecha_pago', type: 'string', format: 'date', nullable: true),
        new OA\Property(property: 'notas', type: 'string', nullable: true),
        new OA\Property(property: 'eliminado', type: 'boolean'),
        new OA\Property(property: 'creado_en', type: 'string', format: 'date-time', nullable: true, readOnly: true),
        new OA\Property(property: 'actualizado_en', type: 'string', format: 'date-time', nullable: true, readOnly: true),
    ]
)]
class PlanillaCcssSchema
{
}
