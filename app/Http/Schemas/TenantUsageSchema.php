<?php

declare(strict_types=1);

namespace App\Http\Schemas;

use OpenApi\Attributes as OA;

#[OA\Schema(
    schema: 'TenantUsage',
    description: 'Esquema OpenAPI del modelo TenantUsage (tabla `tenant_usages`).',
    required: ['tenant_id'],
    properties: [
        new OA\Property(property: 'id', type: 'integer', readOnly: true),
        new OA\Property(property: 'tenant_id', type: 'string'),
        new OA\Property(property: 'active_users_count', type: 'integer'),
        new OA\Property(property: 'invoices_count_current_month', type: 'integer'),
        new OA\Property(property: 'ai_queries_count_current_month', type: 'integer'),
        new OA\Property(property: 'creado_en', type: 'string', format: 'date-time', readOnly: true),
        new OA\Property(property: 'actualizado_en', type: 'string', format: 'date-time', readOnly: true),
    ]
)]
class TenantUsageSchema
{
}
