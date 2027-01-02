<?php

declare(strict_types=1);

namespace App\Http\Schemas;

use OpenApi\Attributes as OA;

#[OA\Schema(
    schema: 'DeclaracionTributaria',
    description: 'Esquema OpenAPI del modelo DeclaracionTributaria (tabla `declaraciones_tributarias`).',
    required: ['empresa_id', 'tipo_declaracion', 'periodo_fiscal', 'fecha_inicio_periodo', 'fecha_fin_periodo'],
    properties: [
        new OA\Property(property: 'id', type: 'integer', readOnly: true),
        new OA\Property(property: 'empresa_id', type: 'integer'),
        new OA\Property(property: 'tipo_declaracion', type: 'string'),
        new OA\Property(property: 'periodo_fiscal', type: 'string'),
        new OA\Property(property: 'fecha_inicio_periodo', type: 'string', format: 'date'),
        new OA\Property(property: 'fecha_fin_periodo', type: 'string', format: 'date'),
        new OA\Property(property: 'fecha_presentacion', type: 'string', format: 'date', nullable: true),
        new OA\Property(property: 'monto_base_imponible', type: 'number', format: 'float'),
        new OA\Property(property: 'monto_impuesto', type: 'number', format: 'float'),
        new OA\Property(property: 'monto_creditos', type: 'number', format: 'float'),
        new OA\Property(property: 'monto_debitos', type: 'number', format: 'float'),
        new OA\Property(property: 'monto_a_pagar', type: 'number', format: 'float'),
        new OA\Property(property: 'monto_a_favor', type: 'number', format: 'float'),
        new OA\Property(property: 'numero_confirmacion', type: 'string', nullable: true),
        new OA\Property(property: 'archivo_xml', type: 'string', nullable: true),
        new OA\Property(property: 'archivo_pdf', type: 'string', nullable: true),
        new OA\Property(property: 'estado', type: 'string'),
        new OA\Property(property: 'notas', type: 'string', nullable: true),
        new OA\Property(property: 'eliminado', type: 'boolean'),
        new OA\Property(property: 'created_at', type: 'string', format: 'date-time', nullable: true, readOnly: true),
        new OA\Property(property: 'updated_at', type: 'string', format: 'date-time', nullable: true, readOnly: true),
    ]
)]
class DeclaracionTributariaSchema
{
}
