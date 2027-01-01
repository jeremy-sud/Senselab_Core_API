<?php

declare(strict_types=1);

namespace App\Http\Schemas;

use OpenApi\Attributes as OA;

#[OA\Schema(
    schema: 'RetencionImpuesto',
    description: 'Esquema OpenAPI del modelo RetencionImpuesto (tabla `retenciones_impuestos`).',
    required: ['empresa_id', 'tipo_retencion', 'porcentaje_retencion', 'monto_base', 'monto_retenido', 'fecha_retencion', 'periodo_declaracion'],
    properties: [
        new OA\Property(property: 'id', type: 'integer', readOnly: true),
        new OA\Property(property: 'empresa_id', type: 'integer'),
        new OA\Property(property: 'proveedor_id', type: 'integer', nullable: true),
        new OA\Property(property: 'compra_id', type: 'integer', nullable: true),
        new OA\Property(property: 'venta_id', type: 'integer', nullable: true),
        new OA\Property(property: 'tipo_retencion', type: 'string'),
        new OA\Property(property: 'porcentaje_retencion', type: 'number', format: 'float'),
        new OA\Property(property: 'monto_base', type: 'number', format: 'float'),
        new OA\Property(property: 'monto_retenido', type: 'number', format: 'float'),
        new OA\Property(property: 'numero_comprobante', type: 'string', nullable: true),
        new OA\Property(property: 'fecha_retencion', type: 'string', format: 'date'),
        new OA\Property(property: 'periodo_declaracion', type: 'string'),
        new OA\Property(property: 'declarado', type: 'boolean'),
        new OA\Property(property: 'notas', type: 'string', nullable: true),
        new OA\Property(property: 'eliminado', type: 'boolean'),
        new OA\Property(property: 'created_at', type: 'string', format: 'date-time', nullable: true, readOnly: true),
        new OA\Property(property: 'updated_at', type: 'string', format: 'date-time', nullable: true, readOnly: true),
    ]
)]
class RetencionImpuestoSchema
{
}
