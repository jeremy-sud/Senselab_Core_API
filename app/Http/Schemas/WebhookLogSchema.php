<?php

declare(strict_types=1);

namespace App\Http\Schemas;

use OpenApi\Attributes as OA;

#[OA\Schema(
    schema: 'WebhookLog',
    description: 'Esquema OpenAPI del modelo WebhookLog (tabla `webhook_logs`).',
    required: ['webhook_id', 'empresa_id', 'evento'],
    properties: [
        new OA\Property(property: 'id', type: 'integer', readOnly: true),
        new OA\Property(property: 'webhook_id', type: 'integer'),
        new OA\Property(property: 'empresa_id', type: 'integer'),
        new OA\Property(property: 'evento', type: 'string'),
        new OA\Property(property: 'estado', type: 'string'),
        new OA\Property(property: 'codigo_respuesta', type: 'integer', nullable: true),
        new OA\Property(property: 'latencia_ms', type: 'integer', nullable: true),
        new OA\Property(property: 'payload_size', type: 'integer', nullable: true),
        new OA\Property(property: 'payload', type: 'array', items: new OA\Items(), nullable: true),
        new OA\Property(property: 'respuesta', type: 'string', nullable: true),
        new OA\Property(property: 'error', type: 'string', nullable: true),
        new OA\Property(property: 'intento', type: 'integer'),
        new OA\Property(property: 'proximo_reintento_en', type: 'string', format: 'date-time', nullable: true),
        new OA\Property(property: 'creado_en', type: 'string', format: 'date-time', readOnly: true),
    ]
)]
class WebhookLogSchema
{
}
