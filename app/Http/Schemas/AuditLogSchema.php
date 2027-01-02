<?php

declare(strict_types=1);

namespace App\Http\Schemas;

use OpenApi\Attributes as OA;

#[OA\Schema(
    schema: 'AuditLog',
    description: 'Esquema OpenAPI del modelo AuditLog (tabla `audit_logs`).',
    required: ['auditable_type', 'auditable_id', 'action'],
    properties: [
        new OA\Property(property: 'id', type: 'integer', readOnly: true),
        new OA\Property(property: 'user_id', type: 'integer', nullable: true),
        new OA\Property(property: 'user_email', type: 'string', nullable: true),
        new OA\Property(property: 'user_name', type: 'string', nullable: true),
        new OA\Property(property: 'auditable_type', type: 'string'),
        new OA\Property(property: 'auditable_id', type: 'integer'),
        new OA\Property(property: 'action', type: 'string'),
        new OA\Property(property: 'old_values', type: 'array', items: new OA\Items(), nullable: true),
        new OA\Property(property: 'new_values', type: 'array', items: new OA\Items(), nullable: true),
        new OA\Property(property: 'ip_address', type: 'string', nullable: true),
        new OA\Property(property: 'user_agent', type: 'string', nullable: true),
        new OA\Property(property: 'request_method', type: 'string', nullable: true),
        new OA\Property(property: 'request_path', type: 'string', nullable: true),
        new OA\Property(property: 'involves_sensitive_data', type: 'boolean'),
        new OA\Property(property: 'sensitive_fields_mask', type: 'array', items: new OA\Items(), nullable: true),
        new OA\Property(property: 'retention_expires_at', type: 'string', format: 'date-time', nullable: true),
        new OA\Property(property: 'is_archived', type: 'boolean'),
        new OA\Property(property: 'archived_at', type: 'string', format: 'date-time', nullable: true),
        new OA\Property(property: 'change_reason', type: 'string', nullable: true),
        new OA\Property(property: 'metadata', type: 'array', items: new OA\Items(), nullable: true),
        new OA\Property(property: 'created_at', type: 'string', format: 'date-time', nullable: true, readOnly: true),
        new OA\Property(property: 'updated_at', type: 'string', format: 'date-time', nullable: true, readOnly: true),
        new OA\Property(property: 'empresa_id', type: 'integer', nullable: true),
        new OA\Property(property: 'tenant_seq', type: 'integer', nullable: true, readOnly: true),
        new OA\Property(property: 'previous_hash', type: 'string', nullable: true, readOnly: true),
        new OA\Property(property: 'entry_hash', type: 'string', nullable: true, readOnly: true),
        new OA\Property(property: 'hash_algorithm', type: 'string', example: 'hmac-sha256', readOnly: true),
    ]
)]
class AuditLogSchema
{
}
