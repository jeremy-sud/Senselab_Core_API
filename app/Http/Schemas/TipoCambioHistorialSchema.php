<?php

declare(strict_types=1);

namespace App\Http\Schemas;

use OpenApi\Attributes as OA;

#[OA\Schema(
    schema: 'TipoCambioHistorial',
    description: 'Esquema OpenAPI del modelo TipoCambioHistorial (tabla `tipos_cambio_historial`).',
    required: ['fecha', 'tasa_compra', 'tasa_venta'],
    properties: [
        new OA\Property(property: 'id', type: 'integer', readOnly: true),
        new OA\Property(property: 'fecha', type: 'string', format: 'date'),
        new OA\Property(property: 'moneda_origen', type: 'string'),
        new OA\Property(property: 'moneda_destino', type: 'string'),
        new OA\Property(property: 'tasa_compra', type: 'number', format: 'float'),
        new OA\Property(property: 'tasa_venta', type: 'number', format: 'float'),
        new OA\Property(property: 'fuente', type: 'string'),
        new OA\Property(property: 'creado_en', type: 'string', format: 'date-time', readOnly: true),
    ]
)]
class TipoCambioHistorialSchema
{
}
