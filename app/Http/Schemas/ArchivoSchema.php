<?php

declare(strict_types=1);

namespace App\Http\Schemas;

use OpenApi\Attributes as OA;

#[OA\Schema(
    schema: 'Archivo',
    description: 'Esquema OpenAPI del modelo Archivo (tabla `archivos`).',
    required: ['empresa_id', 'entidad_tipo', 'entidad_id', 'nombre_original', 'nombre_almacenado', 'ruta', 'tipo_mime', 'extension', 'tamano_bytes'],
    properties: [
        new OA\Property(property: 'id', type: 'integer', readOnly: true),
        new OA\Property(property: 'empresa_id', type: 'integer'),
        new OA\Property(property: 'usuario_id', type: 'integer', nullable: true),
        new OA\Property(property: 'entidad_tipo', type: 'string'),
        new OA\Property(property: 'entidad_id', type: 'integer'),
        new OA\Property(property: 'nombre_original', type: 'string'),
        new OA\Property(property: 'nombre_almacenado', type: 'string'),
        new OA\Property(property: 'ruta', type: 'string'),
        new OA\Property(property: 'tipo_mime', type: 'string'),
        new OA\Property(property: 'extension', type: 'string'),
        new OA\Property(property: 'tamano_bytes', type: 'integer'),
        new OA\Property(property: 'categoria', type: 'string', nullable: true),
        new OA\Property(property: 'hash_sha256', type: 'string', nullable: true),
        new OA\Property(property: 'activo', type: 'boolean'),
        new OA\Property(property: 'eliminado', type: 'boolean'),
        new OA\Property(property: 'creado_en', type: 'string', format: 'date-time', readOnly: true),
        new OA\Property(property: 'actualizado_en', type: 'string', format: 'date-time', readOnly: true),
    ]
)]
class ArchivoSchema
{
}
