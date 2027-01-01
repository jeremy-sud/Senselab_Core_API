<?php

declare(strict_types=1);

namespace App\Http\Schemas;

use OpenApi\Attributes as OA;

#[OA\Schema(
    schema: 'ConciliacionBancaria',
    description: 'Esquema OpenAPI del modelo ConciliacionBancaria (tabla `conciliaciones_bancarias`).',
    required: ['empresa_id', 'cuenta_bancaria_id', 'periodo_inicio', 'periodo_fin'],
    properties: [
        new OA\Property(property: 'id', type: 'integer', readOnly: true),
        new OA\Property(property: 'empresa_id', type: 'integer'),
        new OA\Property(property: 'cuenta_bancaria_id', type: 'integer'),
        new OA\Property(property: 'usuario_id', type: 'integer', nullable: true),
        new OA\Property(property: 'banco', type: 'string'),
        new OA\Property(property: 'periodo_inicio', type: 'string', format: 'date'),
        new OA\Property(property: 'periodo_fin', type: 'string', format: 'date'),
        new OA\Property(property: 'saldo_banco', type: 'number', format: 'float'),
        new OA\Property(property: 'saldo_libros', type: 'number', format: 'float'),
        new OA\Property(property: 'diferencia', type: 'number', format: 'float'),
        new OA\Property(property: 'total_extracto', type: 'integer'),
        new OA\Property(property: 'total_conciliados', type: 'integer'),
        new OA\Property(property: 'total_pendientes', type: 'integer'),
        new OA\Property(property: 'estado', type: 'string'),
        new OA\Property(property: 'resumen_matching', type: 'array', items: new OA\Items(), nullable: true),
        new OA\Property(property: 'created_at', type: 'string', format: 'date-time', nullable: true, readOnly: true),
        new OA\Property(property: 'updated_at', type: 'string', format: 'date-time', nullable: true, readOnly: true),
    ]
)]
class ConciliacionBancariaSchema
{
}
