<?php

declare(strict_types=1);

namespace App\Http\Schemas;

use OpenApi\Attributes as OA;

#[OA\Schema(
    schema: 'MovimientoPresupuesto',
    description: 'Esquema OpenAPI del modelo MovimientoPresupuesto (tabla `movimiento_presupuestos`).',
    required: ['empresa_id', 'detalle_presupuesto_id', 'monto', 'fecha', 'descripcion'],
    properties: [
        new OA\Property(property: 'id', type: 'integer', readOnly: true),
        new OA\Property(property: 'empresa_id', type: 'integer'),
        new OA\Property(property: 'sucursal_id', type: 'integer', nullable: true),
        new OA\Property(property: 'detalle_presupuesto_id', type: 'integer'),
        new OA\Property(property: 'monto', type: 'number', format: 'float'),
        new OA\Property(property: 'fecha', type: 'string', format: 'date'),
        new OA\Property(property: 'descripcion', type: 'string'),
        new OA\Property(property: 'tipo', type: 'string'),
        new OA\Property(property: 'referencia_tipo', type: 'string', nullable: true),
        new OA\Property(property: 'referencia_id', type: 'integer', nullable: true),
        new OA\Property(property: 'activo', type: 'boolean'),
        new OA\Property(property: 'eliminado', type: 'boolean'),
        new OA\Property(property: 'usuario_creacion_id', type: 'integer', nullable: true),
        new OA\Property(property: 'usuario_modificacion_id', type: 'integer', nullable: true),
        new OA\Property(property: 'usuario_eliminacion_id', type: 'integer', nullable: true),
        new OA\Property(property: 'creado_en', type: 'string', format: 'date-time', readOnly: true),
        new OA\Property(property: 'actualizado_en', type: 'string', format: 'date-time', readOnly: true),
        new OA\Property(property: 'eliminado_en', type: 'string', format: 'date-time', nullable: true),
    ]
)]
class MovimientoPresupuestoSchema
{
}
