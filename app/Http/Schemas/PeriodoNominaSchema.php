<?php

declare(strict_types=1);

namespace App\Http\Schemas;

use OpenApi\Attributes as OA;

#[OA\Schema(
    schema: 'PeriodoNomina',
    description: 'Esquema OpenAPI del modelo PeriodoNomina (tabla `periodos_nomina`).',
    required: ['empresa_id', 'nombre_periodo', 'fecha_inicio', 'fecha_fin'],
    properties: [
        new OA\Property(property: 'id', type: 'integer', readOnly: true),
        new OA\Property(property: 'empresa_id', type: 'integer'),
        new OA\Property(property: 'nombre_periodo', type: 'string'),
        new OA\Property(property: 'fecha_inicio', type: 'string', format: 'date'),
        new OA\Property(property: 'fecha_fin', type: 'string', format: 'date'),
        new OA\Property(property: 'fecha_pago', type: 'string', format: 'date', nullable: true),
        new OA\Property(property: 'estado', type: 'string'),
        new OA\Property(property: 'total_salarios', type: 'number', format: 'float'),
        new OA\Property(property: 'total_deducciones', type: 'number', format: 'float'),
        new OA\Property(property: 'total_neto', type: 'number', format: 'float'),
        new OA\Property(property: 'observaciones', type: 'string', nullable: true),
        new OA\Property(property: 'activo', type: 'boolean'),
        new OA\Property(property: 'eliminado', type: 'boolean'),
        new OA\Property(property: 'creado_en', type: 'string', format: 'date-time', readOnly: true),
        new OA\Property(property: 'actualizado_en', type: 'string', format: 'date-time', readOnly: true),
    ]
)]
class PeriodoNominaSchema
{
}
