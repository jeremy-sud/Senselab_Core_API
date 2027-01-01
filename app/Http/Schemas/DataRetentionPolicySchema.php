<?php

declare(strict_types=1);

namespace App\Http\Schemas;

use OpenApi\Attributes as OA;

#[OA\Schema(
    schema: 'DataRetentionPolicy',
    description: 'Esquema OpenAPI del modelo DataRetentionPolicy (tabla `data_retention_policies`).',
    required: ['name', 'table_name', 'action_on_expiry'],
    properties: [
        new OA\Property(property: 'id', type: 'integer', readOnly: true),
        new OA\Property(property: 'name', type: 'string'),
        new OA\Property(property: 'description', type: 'string', nullable: true),
        new OA\Property(property: 'table_name', type: 'string'),
        new OA\Property(property: 'columns', type: 'array', items: new OA\Items(), nullable: true),
        new OA\Property(property: 'conditions', type: 'array', items: new OA\Items(), nullable: true),
        new OA\Property(property: 'retention_days', type: 'integer'),
        new OA\Property(property: 'retention_period', type: 'string', nullable: true),
        new OA\Property(property: 'action_on_expiry', type: 'string'),
        new OA\Property(property: 'archive_location', type: 'string', nullable: true),
        new OA\Property(property: 'anonymize_columns', type: 'array', items: new OA\Items(), nullable: true),
        new OA\Property(property: 'anonymize_strategy', type: 'string', nullable: true),
        new OA\Property(property: 'enabled', type: 'boolean'),
        new OA\Property(property: 'auto_execute', type: 'boolean'),
        new OA\Property(property: 'cron_expression', type: 'string'),
        new OA\Property(property: 'last_execution_at', type: 'string', format: 'date-time', nullable: true),
        new OA\Property(property: 'rows_affected', type: 'integer', nullable: true),
        new OA\Property(property: 'last_error', type: 'string', nullable: true),
        new OA\Property(property: 'metadata', type: 'array', items: new OA\Items(), nullable: true),
        new OA\Property(property: 'created_by', type: 'integer', nullable: true),
        new OA\Property(property: 'created_at', type: 'string', format: 'date-time', nullable: true, readOnly: true),
        new OA\Property(property: 'updated_at', type: 'string', format: 'date-time', nullable: true, readOnly: true),
        new OA\Property(property: 'empresa_id', type: 'integer', nullable: true),
    ]
)]
class DataRetentionPolicySchema
{
}
