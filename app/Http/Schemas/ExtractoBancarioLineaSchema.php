<?php

declare(strict_types=1);

namespace App\Http\Schemas;

use OpenApi\Attributes as OA;

#[OA\Schema(
    schema: 'ExtractoBancarioLinea',
    description: 'Esquema OpenAPI del modelo ExtractoBancarioLinea (tabla `extractos_bancarios_lineas`).',
    required: ['empresa_id', 'cuenta_bancaria_id', 'fecha_movimiento', 'tipo_movimiento', 'descripcion', 'monto', 'dedupe_hash'],
    properties: [
        new OA\Property(property: 'id', type: 'integer', readOnly: true),
        new OA\Property(property: 'empresa_id', type: 'integer'),
        new OA\Property(property: 'cuenta_bancaria_id', type: 'integer'),
        new OA\Property(property: 'conciliacion_bancaria_id', type: 'integer', nullable: true),
        new OA\Property(property: 'movimiento_bancario_id', type: 'integer', nullable: true),
        new OA\Property(property: 'banco', type: 'string'),
        new OA\Property(property: 'fecha_movimiento', type: 'string', format: 'date'),
        new OA\Property(property: 'tipo_movimiento', type: 'string'),
        new OA\Property(property: 'numero_referencia', type: 'string', nullable: true),
        new OA\Property(property: 'descripcion', type: 'string'),
        new OA\Property(property: 'monto', type: 'number', format: 'float'),
        new OA\Property(property: 'line_seq', type: 'integer'),
        new OA\Property(property: 'dedupe_hash', type: 'string'),
        new OA\Property(property: 'conciliado', type: 'boolean'),
        new OA\Property(property: 'fecha_conciliacion', type: 'string', format: 'date', nullable: true),
        new OA\Property(property: 'created_at', type: 'string', format: 'date-time', nullable: true, readOnly: true),
        new OA\Property(property: 'updated_at', type: 'string', format: 'date-time', nullable: true, readOnly: true),
    ]
)]
class ExtractoBancarioLineaSchema
{
}
