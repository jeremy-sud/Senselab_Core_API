<?php

declare(strict_types=1);

namespace App\Http\Schemas;

use OpenApi\Attributes as OA;

#[OA\Schema(
    schema: 'FeMedioPago',
    description: 'Esquema OpenAPI del modelo FeMedioPago (tabla `fe_medios_pago`).',
    required: ['comprobante_id', 'tipo_medio_pago', 'total_medio_pago'],
    properties: [
        new OA\Property(property: 'id', type: 'integer', readOnly: true),
        new OA\Property(property: 'comprobante_id', type: 'integer'),
        new OA\Property(property: 'tipo_medio_pago', type: 'string'),
        new OA\Property(property: 'medio_pago_otros', type: 'string', nullable: true),
        new OA\Property(property: 'total_medio_pago', type: 'number', format: 'float'),
        new OA\Property(property: 'created_at', type: 'string', format: 'date-time', nullable: true, readOnly: true),
        new OA\Property(property: 'updated_at', type: 'string', format: 'date-time', nullable: true, readOnly: true),
    ]
)]
class FeMedioPagoSchema
{
}
