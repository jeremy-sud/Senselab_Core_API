<?php

declare(strict_types=1);

namespace App\Http\Schemas;

use OpenApi\Attributes as OA;

#[OA\Schema(
    schema: 'CuentaBancaria',
    description: 'Esquema OpenAPI del modelo CuentaBancaria (tabla `cuentas_bancarias`).',
    required: ['empresa_id', 'banco', 'tipo_cuenta'],
    properties: [
        new OA\Property(property: 'id', type: 'integer', readOnly: true),
        new OA\Property(property: 'empresa_id', type: 'integer'),
        new OA\Property(property: 'banco', type: 'string'),
        new OA\Property(property: 'tipo_cuenta', type: 'string'),
        new OA\Property(property: 'moneda', type: 'string'),
        new OA\Property(property: 'saldo_actual', type: 'number', format: 'float'),
        new OA\Property(property: 'cuenta_contable_id', type: 'integer', nullable: true),
        new OA\Property(property: 'sucursal_banco', type: 'string', nullable: true),
        new OA\Property(property: 'contacto_ejecutivo', type: 'string', nullable: true),
        new OA\Property(property: 'telefono_ejecutivo', type: 'string', nullable: true),
        new OA\Property(property: 'activa', type: 'boolean'),
        new OA\Property(property: 'es_principal', type: 'boolean'),
        new OA\Property(property: 'notas', type: 'string', nullable: true),
        new OA\Property(property: 'eliminado', type: 'boolean'),
        new OA\Property(property: 'creado_en', type: 'string', format: 'date-time', nullable: true, readOnly: true),
        new OA\Property(property: 'actualizado_en', type: 'string', format: 'date-time', nullable: true, readOnly: true),
    ]
)]
class CuentaBancariaSchema
{
}
