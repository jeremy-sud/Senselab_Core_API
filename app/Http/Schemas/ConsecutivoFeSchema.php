<?php

declare(strict_types=1);

namespace App\Http\Schemas;

use OpenApi\Attributes as OA;

#[OA\Schema(
    schema: 'ConsecutivoFe',
    description: 'Esquema OpenAPI del modelo ConsecutivoFe (tabla `consecutivos_fe`).',
    required: ['empresa_id', 'sucursal_id', 'tipo_comprobante'],
    properties: [
        new OA\Property(property: 'id', type: 'integer', readOnly: true),
        new OA\Property(property: 'empresa_id', type: 'integer'),
        new OA\Property(property: 'sucursal_id', type: 'integer'),
        new OA\Property(property: 'tipo_comprobante', type: 'string'),
        new OA\Property(property: 'prefijo', type: 'string', nullable: true),
        new OA\Property(property: 'consecutivo_actual', type: 'integer'),
        new OA\Property(property: 'consecutivo_inicial', type: 'integer'),
        new OA\Property(property: 'consecutivo_final', type: 'integer', nullable: true),
        new OA\Property(property: 'fecha_resolucion', type: 'string', format: 'date', nullable: true),
        new OA\Property(property: 'numero_resolucion', type: 'string', nullable: true),
        new OA\Property(property: 'activo', type: 'boolean'),
        new OA\Property(property: 'eliminado', type: 'boolean'),
        new OA\Property(property: 'creado_en', type: 'string', format: 'date-time', readOnly: true),
        new OA\Property(property: 'actualizado_en', type: 'string', format: 'date-time', readOnly: true),
        new OA\Property(property: 'estado', type: 'string'),
    ]
)]
class ConsecutivoFeSchema
{
}
