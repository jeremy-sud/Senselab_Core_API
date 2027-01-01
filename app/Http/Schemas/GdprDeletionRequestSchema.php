<?php

declare(strict_types=1);

namespace App\Http\Schemas;

use OpenApi\Attributes as OA;

#[OA\Schema(
    schema: 'GdprDeletionRequest',
    description: 'Esquema OpenAPI del modelo GdprDeletionRequest (tabla `gdpr_deletion_requests`).',
    required: ['status'],
    properties: [
        new OA\Property(property: 'user_id', type: 'integer', nullable: true),
        new OA\Property(property: 'email', type: 'string', nullable: true),
        new OA\Property(property: 'request_type', type: 'string', nullable: true),
        new OA\Property(property: 'status', type: 'string'),
        new OA\Property(property: 'approved_at', type: 'string', format: 'date-time', nullable: true),
        new OA\Property(property: 'completed_at', type: 'string', format: 'date-time', nullable: true),
        new OA\Property(property: 'approved_by', type: 'integer', nullable: true),
        new OA\Property(property: 'reason', type: 'string', nullable: true),
        new OA\Property(property: 'scope', type: 'array', items: new OA\Items(), nullable: true),
        new OA\Property(property: 'data_summary', type: 'array', items: new OA\Items(), nullable: true),
        new OA\Property(property: 'ip_address', type: 'string', nullable: true),
        new OA\Property(property: 'action_log', type: 'array', items: new OA\Items(), nullable: true),
        new OA\Property(property: 'rejection_reason', type: 'string', nullable: true),
        new OA\Property(property: 'gdpr_request_id', type: 'string', nullable: true),
        new OA\Property(property: 'verified_identity', type: 'boolean'),
        new OA\Property(property: 'identity_verified_at', type: 'string', format: 'date-time', nullable: true),
        new OA\Property(property: 'verification_method', type: 'string', nullable: true),
        new OA\Property(property: 'delete_after', type: 'string', format: 'date-time', nullable: true),
        new OA\Property(property: 'retry_count', type: 'integer'),
        new OA\Property(property: 'last_error', type: 'string', nullable: true),
        new OA\Property(property: 'created_at', type: 'string', format: 'date-time', nullable: true, readOnly: true),
        new OA\Property(property: 'updated_at', type: 'string', format: 'date-time', nullable: true, readOnly: true),
        new OA\Property(property: 'empresa_id', type: 'integer', nullable: true),
    ]
)]
class GdprDeletionRequestSchema
{
}
