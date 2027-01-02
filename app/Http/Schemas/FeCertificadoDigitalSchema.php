<?php

declare(strict_types=1);

namespace App\Http\Schemas;

use OpenApi\Attributes as OA;

#[OA\Schema(
    schema: 'FeCertificadoDigital',
    description: 'Esquema OpenAPI del modelo FeCertificadoDigital (tabla `fe_certificados_digitales`).',
    required: ['empresa_id', 'nombre', 'ruta_archivo'],
    properties: [
        new OA\Property(property: 'id', type: 'integer', readOnly: true),
        new OA\Property(property: 'empresa_id', type: 'integer'),
        new OA\Property(property: 'nombre', type: 'string'),
        new OA\Property(property: 'tipo', type: 'string'),
        new OA\Property(property: 'numero_serie', type: 'string', nullable: true),
        new OA\Property(property: 'emisor', type: 'string', nullable: true),
        new OA\Property(property: 'sujeto', type: 'string', nullable: true),
        new OA\Property(property: 'ruta_archivo', type: 'string'),
        new OA\Property(property: 'fecha_emision', type: 'string', format: 'date', nullable: true),
        new OA\Property(property: 'fecha_vencimiento', type: 'string', format: 'date', nullable: true),
        new OA\Property(property: 'activo', type: 'boolean'),
        new OA\Property(property: 'valido', type: 'boolean'),
        new OA\Property(property: 'ambiente', type: 'string'),
        new OA\Property(property: 'metadata', type: 'array', items: new OA\Items(), nullable: true),
        new OA\Property(property: 'created_at', type: 'string', format: 'date-time', nullable: true, readOnly: true),
        new OA\Property(property: 'updated_at', type: 'string', format: 'date-time', nullable: true, readOnly: true),
        new OA\Property(property: 'deleted_at', type: 'string', format: 'date-time', nullable: true),
    ]
)]
class FeCertificadoDigitalSchema
{
}
