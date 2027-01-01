<?php

declare(strict_types=1);

namespace App\Http\Schemas;

use OpenApi\Attributes as OA;

#[OA\Schema(
    schema: 'ReporteProgramado',
    description: 'Esquema OpenAPI del modelo ReporteProgramado (tabla `reportes_programados`).',
    required: ['empresa_id', 'usuario_id', 'nombre', 'tipo_reporte', 'frecuencia', 'destinatarios'],
    properties: [
        new OA\Property(property: 'id', type: 'integer', readOnly: true),
        new OA\Property(property: 'empresa_id', type: 'integer'),
        new OA\Property(property: 'usuario_id', type: 'integer'),
        new OA\Property(property: 'nombre', type: 'string'),
        new OA\Property(property: 'tipo_reporte', type: 'string'),
        new OA\Property(property: 'frecuencia', type: 'string'),
        new OA\Property(property: 'formato', type: 'string'),
        new OA\Property(property: 'filtros', type: 'array', items: new OA\Items(), nullable: true),
        new OA\Property(property: 'destinatarios', type: 'array', items: new OA\Items()),
        new OA\Property(property: 'dia_semana', type: 'string', nullable: true),
        new OA\Property(property: 'dia_mes', type: 'integer', nullable: true),
        new OA\Property(property: 'hora_envio', type: 'string'),
        new OA\Property(property: 'ultima_ejecucion', type: 'string', format: 'date-time', nullable: true),
        new OA\Property(property: 'proxima_ejecucion', type: 'string', format: 'date-time', nullable: true),
        new OA\Property(property: 'activo', type: 'boolean'),
        new OA\Property(property: 'eliminado', type: 'boolean'),
        new OA\Property(property: 'creado_en', type: 'string', format: 'date-time', nullable: true, readOnly: true),
        new OA\Property(property: 'actualizado_en', type: 'string', format: 'date-time', nullable: true, readOnly: true),
    ]
)]
class ReporteProgramadoSchema
{
}
