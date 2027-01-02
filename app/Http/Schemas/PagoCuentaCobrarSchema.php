<?php

declare(strict_types=1);

namespace App\Http\Schemas;

use OpenApi\Attributes as OA;

#[OA\Schema(
    schema: 'PagoCuentaCobrar',
    description: 'Esquema OpenAPI del modelo PagoCuentaCobrar (tabla `pagos_cuentas_cobrar`).',
    required: ['cuenta_por_cobrar_id', 'forma_pago_id', 'fecha_pago', 'monto_pago'],
    properties: [
        new OA\Property(property: 'id', type: 'integer', readOnly: true),
        new OA\Property(property: 'cuenta_por_cobrar_id', type: 'integer'),
        new OA\Property(property: 'forma_pago_id', type: 'integer'),
        new OA\Property(property: 'fecha_pago', type: 'string', format: 'date'),
        new OA\Property(property: 'monto_pago', type: 'number', format: 'float'),
        new OA\Property(property: 'numero_referencia', type: 'string', nullable: true),
        new OA\Property(property: 'moneda', type: 'string'),
        new OA\Property(property: 'observaciones', type: 'string', nullable: true),
        new OA\Property(property: 'activo', type: 'boolean'),
        new OA\Property(property: 'eliminado', type: 'boolean'),
        new OA\Property(property: 'creado_en', type: 'string', format: 'date-time', readOnly: true),
        new OA\Property(property: 'actualizado_en', type: 'string', format: 'date-time', readOnly: true),
    ]
)]
class PagoCuentaCobrarSchema
{
}
