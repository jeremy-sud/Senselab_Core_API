<?php

declare(strict_types=1);

namespace App\Http\Schemas;

use OpenApi\Attributes as OA;

#[OA\Schema(
    schema: 'RutaTarifaTramo',
    description: 'Esquema OpenAPI del modelo RutaTarifaTramo (tabla `ruta_tarifas_tramos`).',
    required: ['empresa_id', 'ruta_id', 'parada_origen_id', 'parada_destino_id', 'precio_general'],
    properties: [
        new OA\Property(property: 'id', type: 'integer', readOnly: true),
        new OA\Property(property: 'empresa_id', type: 'integer'),
        new OA\Property(property: 'ruta_id', type: 'integer'),
        new OA\Property(property: 'parada_origen_id', type: 'integer'),
        new OA\Property(property: 'parada_destino_id', type: 'integer'),
        new OA\Property(property: 'precio_general', type: 'number', format: 'float'),
        new OA\Property(property: 'precio_adulto_mayor', type: 'number', format: 'float'),
        new OA\Property(property: 'precio_estudiante', type: 'number', format: 'float', nullable: true),
        new OA\Property(property: 'precio_menor', type: 'number', format: 'float', nullable: true),
        new OA\Property(property: 'codigo_resolucion_aresep', type: 'string', nullable: true),
        new OA\Property(property: 'activo', type: 'boolean'),
        new OA\Property(property: 'eliminado', type: 'boolean'),
        new OA\Property(property: 'creado_en', type: 'string', format: 'date-time', readOnly: true),
        new OA\Property(property: 'actualizado_en', type: 'string', format: 'date-time', readOnly: true),
    ]
)]
class RutaTarifaTramoSchema
{
}
