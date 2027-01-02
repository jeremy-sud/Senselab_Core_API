<?php

declare(strict_types=1);

namespace App\Http\Schemas;

use OpenApi\Attributes as OA;

#[OA\Schema(
    schema: 'FeCodigoComercial',
    description: 'Esquema OpenAPI del modelo FeCodigoComercial (tabla `fe_codigo_comercial`).',
    required: ['linea_detalle_id', 'tipo', 'codigo'],
    properties: [
        new OA\Property(property: 'id', type: 'integer', readOnly: true),
        new OA\Property(property: 'linea_detalle_id', type: 'integer'),
        new OA\Property(property: 'orden', type: 'integer'),
        new OA\Property(property: 'tipo', type: 'string'),
        new OA\Property(property: 'codigo', type: 'string'),
        new OA\Property(property: 'created_at', type: 'string', format: 'date-time', nullable: true, readOnly: true),
        new OA\Property(property: 'updated_at', type: 'string', format: 'date-time', nullable: true, readOnly: true),
    ]
)]
class FeCodigoComercialSchema
{
}
