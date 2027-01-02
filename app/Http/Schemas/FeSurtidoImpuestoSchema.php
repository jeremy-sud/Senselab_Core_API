<?php

declare(strict_types=1);

namespace App\Http\Schemas;

use OpenApi\Attributes as OA;

#[OA\Schema(
    schema: 'FeSurtidoImpuesto',
    description: 'Esquema OpenAPI del modelo FeSurtidoImpuesto (tabla `fe_surtido_impuesto`).',
    required: ['detalle_surtido_id', 'codigo'],
    properties: [
        new OA\Property(property: 'id', type: 'integer', readOnly: true),
        new OA\Property(property: 'detalle_surtido_id', type: 'integer'),
        new OA\Property(property: 'codigo', type: 'string'),
        new OA\Property(property: 'codigo_tarifa_iva', type: 'string', nullable: true),
        new OA\Property(property: 'tarifa', type: 'number', format: 'float', nullable: true),
        new OA\Property(property: 'monto', type: 'number', format: 'float'),
        new OA\Property(property: 'monto_exportacion', type: 'number', format: 'float', nullable: true),
        new OA\Property(property: 'created_at', type: 'string', format: 'date-time', nullable: true, readOnly: true),
        new OA\Property(property: 'updated_at', type: 'string', format: 'date-time', nullable: true, readOnly: true),
    ]
)]
class FeSurtidoImpuestoSchema
{
}
