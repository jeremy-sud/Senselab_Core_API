<?php

declare(strict_types=1);

namespace App\Http\Schemas;

use OpenApi\Attributes as OA;

#[OA\Schema(
    schema: 'MovimientoBancario',
    description: 'Esquema OpenAPI del modelo MovimientoBancario (tabla `movimientos_bancarios`).',
    required: ['cuenta_bancaria_id', 'empresa_id', 'fecha_movimiento', 'tipo_movimiento', 'descripcion', 'monto'],
    properties: [
        new OA\Property(property: 'id', type: 'integer', readOnly: true),
        new OA\Property(property: 'cuenta_bancaria_id', type: 'integer'),
        new OA\Property(property: 'empresa_id', type: 'integer'),
        new OA\Property(property: 'fecha_movimiento', type: 'string', format: 'date'),
        new OA\Property(property: 'fecha_valor', type: 'string', format: 'date', nullable: true),
        new OA\Property(property: 'tipo_movimiento', type: 'string'),
        new OA\Property(property: 'numero_referencia', type: 'string', nullable: true),
        new OA\Property(property: 'descripcion', type: 'string'),
        new OA\Property(property: 'monto', type: 'number', format: 'float'),
        new OA\Property(property: 'saldo_despues', type: 'number', format: 'float', nullable: true),
        new OA\Property(property: 'beneficiario', type: 'string', nullable: true),
        new OA\Property(property: 'conciliado', type: 'boolean'),
        new OA\Property(property: 'fecha_conciliacion', type: 'string', format: 'date', nullable: true),
        new OA\Property(property: 'asiento_contable_id', type: 'integer', nullable: true),
        new OA\Property(property: 'notas', type: 'string', nullable: true),
        new OA\Property(property: 'eliminado', type: 'boolean'),
        new OA\Property(property: 'creado_en', type: 'string', format: 'date-time', nullable: true, readOnly: true),
        new OA\Property(property: 'actualizado_en', type: 'string', format: 'date-time', nullable: true, readOnly: true),
    ]
)]
class MovimientoBancarioSchema
{
}
