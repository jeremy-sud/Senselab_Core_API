<?php

declare(strict_types=1);

namespace App\Http\Schemas;

use OpenApi\Attributes as OA;

#[OA\Schema(
    schema: 'FeInformacionReferencia',
    description: 'Esquema OpenAPI del modelo FeInformacionReferencia (tabla `fe_informacion_referencia`).',
    required: ['comprobante_id', 'tipo_doc', 'fecha_emision'],
    properties: [
        new OA\Property(property: 'id', type: 'integer', readOnly: true),
        new OA\Property(property: 'comprobante_id', type: 'integer'),
        new OA\Property(property: 'tipo_doc', type: 'string'),
        new OA\Property(property: 'tipo_doc_otro', type: 'string', nullable: true),
        new OA\Property(property: 'numero', type: 'string', nullable: true),
        new OA\Property(property: 'fecha_emision', type: 'string', format: 'date-time'),
        new OA\Property(property: 'codigo', type: 'string', nullable: true),
        new OA\Property(property: 'codigo_referencia_otro', type: 'string', nullable: true),
        new OA\Property(property: 'razon', type: 'string', nullable: true),
        new OA\Property(property: 'created_at', type: 'string', format: 'date-time', nullable: true, readOnly: true),
        new OA\Property(property: 'updated_at', type: 'string', format: 'date-time', nullable: true, readOnly: true),
    ]
)]
class FeInformacionReferenciaSchema
{
}
