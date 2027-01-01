<?php

declare(strict_types=1);

namespace App\Http\Schemas;

use OpenApi\Attributes as OA;

#[OA\Schema(
    schema: 'FeLineaDescuento',
    description: 'Esquema OpenAPI del modelo FeLineaDescuento (tabla `fe_linea_descuentos`).',
    required: ['linea_detalle_id', 'monto_descuento', 'codigo_descuento'],
    properties: [
        new OA\Property(property: 'id', type: 'integer', readOnly: true),
        new OA\Property(property: 'linea_detalle_id', type: 'integer'),
        new OA\Property(property: 'orden', type: 'integer'),
        new OA\Property(property: 'monto_descuento', type: 'number', format: 'float'),
        new OA\Property(property: 'codigo_descuento', type: 'string'),
        new OA\Property(property: 'codigo_descuento_otro', type: 'string', nullable: true),
        new OA\Property(property: 'naturaleza_descuento', type: 'string', nullable: true),
        new OA\Property(property: 'created_at', type: 'string', format: 'date-time', nullable: true, readOnly: true),
        new OA\Property(property: 'updated_at', type: 'string', format: 'date-time', nullable: true, readOnly: true),
    ]
)]
class FeLineaDescuentoSchema
{
}
