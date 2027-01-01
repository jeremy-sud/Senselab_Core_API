<?php

declare(strict_types=1);

namespace App\Http\Schemas;

use OpenApi\Attributes as OA;

#[OA\Schema(
    schema: 'CajaChica',
    description: 'Esquema OpenAPI del modelo CajaChica (tabla `caja_chica`).',
    required: ['empresa_id', 'nombre', 'monto_inicial', 'saldo_actual', 'fecha_apertura'],
    properties: [
        new OA\Property(property: 'id', type: 'integer', readOnly: true),
        new OA\Property(property: 'empresa_id', type: 'integer'),
        new OA\Property(property: 'nombre', type: 'string'),
        new OA\Property(property: 'monto_inicial', type: 'number', format: 'float'),
        new OA\Property(property: 'saldo_actual', type: 'number', format: 'float'),
        new OA\Property(property: 'responsable_id', type: 'integer', nullable: true),
        new OA\Property(property: 'fecha_apertura', type: 'string', format: 'date'),
        new OA\Property(property: 'fecha_cierre', type: 'string', format: 'date', nullable: true),
        new OA\Property(property: 'estado', type: 'string'),
        new OA\Property(property: 'observaciones', type: 'string', nullable: true),
        new OA\Property(property: 'activo', type: 'boolean'),
        new OA\Property(property: 'eliminado', type: 'boolean'),
        new OA\Property(property: 'creado_en', type: 'string', format: 'date-time', readOnly: true),
        new OA\Property(property: 'actualizado_en', type: 'string', format: 'date-time', readOnly: true),
    ]
)]
class CajaChicaSchema
{
}
