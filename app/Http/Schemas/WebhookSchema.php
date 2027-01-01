<?php

declare(strict_types=1);

namespace App\Http\Schemas;

use OpenApi\Attributes as OA;

#[OA\Schema(
    schema: 'Webhook',
    description: 'Esquema OpenAPI del modelo Webhook (tabla `webhooks`).',
    required: ['empresa_id', 'nombre', 'url', 'eventos'],
    properties: [
        new OA\Property(property: 'id', type: 'integer', readOnly: true),
        new OA\Property(property: 'empresa_id', type: 'integer'),
        new OA\Property(property: 'nombre', type: 'string'),
        new OA\Property(property: 'url', type: 'string'),
        new OA\Property(property: 'eventos', type: 'array', items: new OA\Items()),
        new OA\Property(property: 'descripcion', type: 'string', nullable: true),
        new OA\Property(property: 'timeout_segundos', type: 'integer'),
        new OA\Property(property: 'max_reintentos', type: 'integer'),
        new OA\Property(property: 'activo', type: 'boolean'),
        new OA\Property(property: 'eliminado', type: 'boolean'),
        new OA\Property(property: 'creado_en', type: 'string', format: 'date-time', readOnly: true),
        new OA\Property(property: 'actualizado_en', type: 'string', format: 'date-time', readOnly: true),
        new OA\Property(property: 'consecutive_failures', type: 'integer'),
        new OA\Property(property: 'auto_paused_at', type: 'string', format: 'date-time', nullable: true),
        new OA\Property(property: 'last_failure_at', type: 'string', format: 'date-time', nullable: true),
        new OA\Property(property: 'last_failure_reason', type: 'string', nullable: true),
    ]
)]
class WebhookSchema
{
}
