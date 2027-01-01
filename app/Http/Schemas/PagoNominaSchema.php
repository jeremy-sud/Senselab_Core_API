<?php

declare(strict_types=1);

namespace App\Http\Schemas;

use OpenApi\Attributes as OA;

#[OA\Schema(
    schema: 'PagoNomina',
    description: 'Esquema OpenAPI del modelo PagoNomina (tabla `pagos_nomina`).',
    required: ['empresa_id', 'empleado_id', 'fecha_pago', 'monto_bruto', 'total_deducciones', 'monto_neto_pagado'],
    properties: [
        new OA\Property(property: 'id', type: 'integer', readOnly: true),
        new OA\Property(property: 'empresa_id', type: 'integer'),
        new OA\Property(property: 'empleado_id', type: 'integer'),
        new OA\Property(property: 'periodo_nomina_id', type: 'integer', nullable: true),
        new OA\Property(property: 'fecha_pago', type: 'string', format: 'date-time'),
        new OA\Property(property: 'monto_bruto', type: 'number', format: 'float'),
        new OA\Property(property: 'total_deducciones', type: 'number', format: 'float'),
        new OA\Property(property: 'monto_neto_pagado', type: 'number', format: 'float'),
        new OA\Property(property: 'metodo_pago_id', type: 'integer', nullable: true),
        new OA\Property(property: 'referencia_pago', type: 'string', nullable: true),
        new OA\Property(property: 'estado', type: 'string'),
        new OA\Property(property: 'observaciones', type: 'string', nullable: true),
        new OA\Property(property: 'activo', type: 'boolean'),
        new OA\Property(property: 'eliminado', type: 'boolean'),
        new OA\Property(property: 'creado_en', type: 'string', format: 'date-time', nullable: true, readOnly: true),
        new OA\Property(property: 'actualizado_en', type: 'string', format: 'date-time', nullable: true, readOnly: true),
    ]
)]
class PagoNominaSchema
{
}
