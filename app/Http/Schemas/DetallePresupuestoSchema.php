<?php

declare(strict_types=1);

namespace App\Http\Schemas;

use OpenApi\Attributes as OA;

#[OA\Schema(
    schema: 'DetallePresupuesto',
    description: 'Esquema OpenAPI del modelo DetallePresupuesto (tabla `detalle_presupuestos`).',
    required: ['presupuesto_id', 'cuenta_contable_id', 'monto_presupuestado'],
    properties: [
        new OA\Property(property: 'id', type: 'integer', readOnly: true),
        new OA\Property(property: 'presupuesto_id', type: 'integer'),
        new OA\Property(property: 'cuenta_contable_id', type: 'integer'),
        new OA\Property(property: 'monto_presupuestado', type: 'number', format: 'float'),
        new OA\Property(property: 'activo', type: 'boolean'),
        new OA\Property(property: 'creado_en', type: 'string', format: 'date-time', nullable: true, readOnly: true),
        new OA\Property(property: 'actualizado_en', type: 'string', format: 'date-time', nullable: true, readOnly: true),
    ]
)]
class DetallePresupuestoSchema
{
}
