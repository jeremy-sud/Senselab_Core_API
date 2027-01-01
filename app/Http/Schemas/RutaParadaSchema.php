<?php

declare(strict_types=1);

namespace App\Http\Schemas;

use OpenApi\Attributes as OA;

#[OA\Schema(
    schema: 'RutaParada',
    description: 'Esquema OpenAPI del modelo RutaParada (tabla `ruta_paradas`).',
    required: ['empresa_id', 'ruta_id', 'nombre', 'orden'],
    properties: [
        new OA\Property(property: 'id', type: 'integer', readOnly: true),
        new OA\Property(property: 'empresa_id', type: 'integer'),
        new OA\Property(property: 'ruta_id', type: 'integer'),
        new OA\Property(property: 'nombre', type: 'string'),
        new OA\Property(property: 'codigo', type: 'string', nullable: true),
        new OA\Property(property: 'orden', type: 'integer'),
        new OA\Property(property: 'ciudad', type: 'string', nullable: true),
        new OA\Property(property: 'direccion', type: 'string', nullable: true),
        new OA\Property(property: 'latitud', type: 'number', format: 'float', nullable: true),
        new OA\Property(property: 'longitud', type: 'number', format: 'float', nullable: true),
        new OA\Property(property: 'distancia_km_origen', type: 'number', format: 'float'),
        new OA\Property(property: 'minutos_estimados_origen', type: 'integer'),
        new OA\Property(property: 'es_terminal', type: 'boolean'),
        new OA\Property(property: 'permite_abordaje', type: 'boolean'),
        new OA\Property(property: 'permite_bajada', type: 'boolean'),
        new OA\Property(property: 'activo', type: 'boolean'),
        new OA\Property(property: 'eliminado', type: 'boolean'),
        new OA\Property(property: 'creado_en', type: 'string', format: 'date-time', readOnly: true),
        new OA\Property(property: 'actualizado_en', type: 'string', format: 'date-time', readOnly: true),
    ]
)]
class RutaParadaSchema
{
}
