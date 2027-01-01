<?php

declare(strict_types=1);

namespace App\Http\Schemas;

use OpenApi\Attributes as OA;

#[OA\Schema(
    schema: 'TenantDomain',
    description: 'Esquema OpenAPI del modelo TenantDomain (tabla `tenant_domains`).',
    required: ['empresa_id', 'domain'],
    properties: [
        new OA\Property(property: 'id', type: 'integer', readOnly: true),
        new OA\Property(property: 'empresa_id', type: 'integer'),
        new OA\Property(property: 'domain', type: 'string'),
        new OA\Property(property: 'status', type: 'string'),
        new OA\Property(property: 'ssl_enabled', type: 'boolean'),
        new OA\Property(property: 'type', type: 'string'),
        new OA\Property(property: 'cname_target', type: 'string', nullable: true),
        new OA\Property(property: 'verified_at', type: 'string', format: 'date-time', nullable: true),
        new OA\Property(property: 'created_at', type: 'string', format: 'date-time', nullable: true, readOnly: true),
        new OA\Property(property: 'updated_at', type: 'string', format: 'date-time', nullable: true, readOnly: true),
    ]
)]
class TenantDomainSchema
{
}
