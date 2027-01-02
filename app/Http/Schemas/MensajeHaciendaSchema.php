<?php

declare(strict_types=1);

namespace App\Http\Schemas;

use OpenApi\Attributes as OA;

#[OA\Schema(
    schema: 'MensajeHacienda',
    description: 'Esquema OpenAPI del modelo MensajeHacienda (tabla `mensajes_hacienda`).',
    required: ['empresa_id', 'clave_numerica', 'tipo_mensaje', 'fecha_emision'],
    properties: [
        new OA\Property(property: 'id', type: 'integer', readOnly: true),
        new OA\Property(property: 'empresa_id', type: 'integer'),
        new OA\Property(property: 'comprobante_id', type: 'integer', nullable: true),
        new OA\Property(property: 'clave_numerica', type: 'string'),
        new OA\Property(property: 'tipo_mensaje', type: 'string'),
        new OA\Property(property: 'codigo_respuesta', type: 'string', nullable: true),
        new OA\Property(property: 'detalle_mensaje', type: 'string', nullable: true),
        new OA\Property(property: 'xml_respuesta', type: 'string', nullable: true),
        new OA\Property(property: 'fecha_emision', type: 'string', format: 'date-time'),
        new OA\Property(property: 'fecha_procesamiento', type: 'string', format: 'date-time', nullable: true),
        new OA\Property(property: 'estado', type: 'string'),
        new OA\Property(property: 'intentos_envio', type: 'integer'),
        new OA\Property(property: 'ultimo_error', type: 'string', nullable: true),
        new OA\Property(property: 'eliminado', type: 'boolean'),
        new OA\Property(property: 'created_at', type: 'string', format: 'date-time', nullable: true, readOnly: true),
        new OA\Property(property: 'updated_at', type: 'string', format: 'date-time', nullable: true, readOnly: true),
    ]
)]
class MensajeHaciendaSchema
{
}
