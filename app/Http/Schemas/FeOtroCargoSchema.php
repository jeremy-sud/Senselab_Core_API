<?php

declare(strict_types=1);

namespace App\Http\Schemas;

use OpenApi\Attributes as OA;

#[OA\Schema(
    schema: 'FeOtroCargo',
    description: 'Esquema OpenAPI del modelo FeOtroCargo (tabla `fe_otros_cargos`).',
    required: ['comprobante_id', 'tipo_documento_oc', 'detalle', 'monto_cargo'],
    properties: [
        new OA\Property(property: 'id', type: 'integer', readOnly: true),
        new OA\Property(property: 'comprobante_id', type: 'integer'),
        new OA\Property(property: 'tipo_documento_oc', type: 'string'),
        new OA\Property(property: 'tipo_documento_otros', type: 'string', nullable: true),
        new OA\Property(property: 'tercero_tipo_identificacion', type: 'string', nullable: true),
        new OA\Property(property: 'tercero_numero_identificacion', type: 'string', nullable: true),
        new OA\Property(property: 'nombre_tercero', type: 'string', nullable: true),
        new OA\Property(property: 'detalle', type: 'string'),
        new OA\Property(property: 'porcentaje_oc', type: 'number', format: 'float', nullable: true),
        new OA\Property(property: 'monto_cargo', type: 'number', format: 'float'),
        new OA\Property(property: 'created_at', type: 'string', format: 'date-time', nullable: true, readOnly: true),
        new OA\Property(property: 'updated_at', type: 'string', format: 'date-time', nullable: true, readOnly: true),
    ]
)]
class FeOtroCargoSchema
{
}
