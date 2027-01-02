<?php

declare(strict_types=1);

namespace App\Http\Schemas;

use OpenApi\Attributes as OA;

#[OA\Schema(
    schema: 'FeDetalleSurtido',
    description: 'Esquema OpenAPI del modelo FeDetalleSurtido (tabla `fe_detalle_surtido`).',
    required: ['linea_detalle_id', 'numero_linea_surtido', 'codigo_cabys_surtido', 'cantidad_surtido', 'detalle_surtido', 'precio_unitario_surtido', 'monto_total_surtido', 'subtotal_surtido'],
    properties: [
        new OA\Property(property: 'id', type: 'integer', readOnly: true),
        new OA\Property(property: 'linea_detalle_id', type: 'integer'),
        new OA\Property(property: 'numero_linea_surtido', type: 'integer'),
        new OA\Property(property: 'codigo_cabys_surtido', type: 'string'),
        new OA\Property(property: 'cantidad_surtido', type: 'number', format: 'float'),
        new OA\Property(property: 'unidad_medida_surtido', type: 'string'),
        new OA\Property(property: 'detalle_surtido', type: 'string'),
        new OA\Property(property: 'precio_unitario_surtido', type: 'number', format: 'float'),
        new OA\Property(property: 'monto_total_surtido', type: 'number', format: 'float'),
        new OA\Property(property: 'monto_descuento_surtido', type: 'number', format: 'float'),
        new OA\Property(property: 'subtotal_surtido', type: 'number', format: 'float'),
        new OA\Property(property: 'created_at', type: 'string', format: 'date-time', nullable: true, readOnly: true),
        new OA\Property(property: 'updated_at', type: 'string', format: 'date-time', nullable: true, readOnly: true),
    ]
)]
class FeDetalleSurtidoSchema
{
}
