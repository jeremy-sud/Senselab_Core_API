<?php

declare(strict_types=1);

namespace App\Http\Schemas;

use OpenApi\Attributes as OA;

#[OA\Schema(
    schema: 'DetalleOrdenCompra',
    description: 'Esquema OpenAPI del modelo DetalleOrdenCompra (tabla `detalle_ordenes_compra`).',
    required: ['orden_compra_id', 'producto_id', 'cantidad', 'precio_unitario', 'subtotal_linea', 'total_linea'],
    properties: [
        new OA\Property(property: 'id', type: 'integer', readOnly: true),
        new OA\Property(property: 'orden_compra_id', type: 'integer'),
        new OA\Property(property: 'producto_id', type: 'integer'),
        new OA\Property(property: 'numero_linea', type: 'integer'),
        new OA\Property(property: 'cantidad', type: 'number', format: 'float'),
        new OA\Property(property: 'precio_unitario', type: 'number', format: 'float'),
        new OA\Property(property: 'subtotal_linea', type: 'number', format: 'float'),
        new OA\Property(property: 'porcentaje_impuesto', type: 'number', format: 'float'),
        new OA\Property(property: 'monto_impuesto', type: 'number', format: 'float'),
        new OA\Property(property: 'total_linea', type: 'number', format: 'float'),
        new OA\Property(property: 'detalle_adicional', type: 'string', nullable: true),
        new OA\Property(property: 'activo', type: 'boolean'),
        new OA\Property(property: 'creado_en', type: 'string', format: 'date-time', readOnly: true),
        new OA\Property(property: 'actualizado_en', type: 'string', format: 'date-time', readOnly: true),
    ]
)]
class DetalleOrdenCompraSchema
{
}
