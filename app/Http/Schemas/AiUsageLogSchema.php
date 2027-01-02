<?php

declare(strict_types=1);

namespace App\Http\Schemas;

use OpenApi\Attributes as OA;

#[OA\Schema(
    schema: 'AiUsageLog',
    description: 'Registro FinOps durable de consumo de IA por inquilino (tabla `ai_usage_logs`).',
    required: ['provider', 'module', 'model'],
    properties: [
        new OA\Property(property: 'id', type: 'integer', readOnly: true),
        new OA\Property(property: 'empresa_id', type: 'integer', readOnly: true),
        new OA\Property(property: 'usuario_id', type: 'integer', nullable: true),
        new OA\Property(property: 'provider', type: 'string', example: 'gemini'),
        new OA\Property(property: 'module', type: 'string', example: 'chatbot'),
        new OA\Property(property: 'model', type: 'string', example: 'gemini-2.5-flash'),
        new OA\Property(property: 'prompt_tokens', type: 'integer', example: 320),
        new OA\Property(property: 'completion_tokens', type: 'integer', example: 140),
        new OA\Property(property: 'total_tokens', type: 'integer', example: 460),
        new OA\Property(property: 'latency_ms', type: 'integer', example: 412),
        new OA\Property(property: 'estimated_cost_usd', type: 'string', example: '0.000380'),
        new OA\Property(property: 'cache_hit', type: 'boolean', example: false),
        new OA\Property(property: 'status', type: 'string', example: 'success'),
        new OA\Property(property: 'error_code', type: 'string', nullable: true),
        new OA\Property(property: 'metadata', type: 'object', nullable: true),
        new OA\Property(property: 'created_at', type: 'string', format: 'date-time', nullable: true, readOnly: true),
    ]
)]
class AiUsageLogSchema
{
}
