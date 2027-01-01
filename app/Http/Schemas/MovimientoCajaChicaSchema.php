<?php

declare(strict_types=1);

namespace App\Http\Schemas;

use OpenApi\Attributes as OA;

#[OA\Schema(
    schema: 'MovimientoCajaChica',
    description: 'Esquema OpenAPI del modelo MovimientoCajaChica (tabla `movimientos_caja_chica`).',
    required: ['caja_chica_id', 'fecha_movimiento', 'tipo_movimiento', 'monto', 'concepto'],
    properties: [
        new OA\Property(property: 'id', type: 'integer', readOnly: true),
        new OA\Property(property: 'caja_chica_id', type: 'integer'),
        new OA\Property(property: 'fecha_movimiento', type: 'string', format: 'date'),
        new OA\Property(property: 'tipo_movimiento', type: 'string'),
        new OA\Property(property: 'monto', type: 'number', format: 'float'),
        new OA\Property(property: 'numero_comprobante', type: 'string', nullable: true),
        new OA\Property(property: 'concepto', type: 'string'),
        new OA\Property(property: 'cuenta_contable_id', type: 'integer', nullable: true),
        new OA\Property(property: 'activo', type: 'boolean'),
        new OA\Property(property: 'eliminado', type: 'boolean'),
        new OA\Property(property: 'creado_en', type: 'string', format: 'date-time', readOnly: true),
        new OA\Property(property: 'actualizado_en', type: 'string', format: 'date-time', readOnly: true),
    ]
)]
class MovimientoCajaChicaSchema
{
}
