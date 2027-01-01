<?php

declare(strict_types=1);

namespace App\Http\Schemas;

use OpenApi\Attributes as OA;

#[OA\Schema(
    schema: 'UrlShortener',
    description: 'Esquema OpenAPI del modelo UrlShortener (tabla `url_shorter_db`).',
    required: ['empresa_id', 'url_original', 'url_corta', 'slug'],
    properties: [
        new OA\Property(property: 'id', type: 'integer', readOnly: true),
        new OA\Property(property: 'empresa_id', type: 'integer'),
        new OA\Property(property: 'usuario_id', type: 'integer', nullable: true),
        new OA\Property(property: 'url_original', type: 'string'),
        new OA\Property(property: 'url_corta', type: 'string'),
        new OA\Property(property: 'slug', type: 'string'),
        new OA\Property(property: 'clicks', type: 'integer'),
        new OA\Property(property: 'descripcion', type: 'string', nullable: true),
        new OA\Property(property: 'expira_en', type: 'string', format: 'date-time', nullable: true),
        new OA\Property(property: 'activo', type: 'boolean'),
        new OA\Property(property: 'eliminado', type: 'boolean'),
        new OA\Property(property: 'creado_en', type: 'string', format: 'date-time', readOnly: true),
        new OA\Property(property: 'actualizado_en', type: 'string', format: 'date-time', readOnly: true),
    ]
)]
class UrlShortenerSchema
{
}
