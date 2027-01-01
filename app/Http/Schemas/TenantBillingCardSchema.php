<?php

declare(strict_types=1);

namespace App\Http\Schemas;

use OpenApi\Attributes as OA;

#[OA\Schema(
    schema: 'TenantBillingCard',
    description: 'Esquema OpenAPI del modelo TenantBillingCard (tabla `tenant_billing_cards`).',
    required: ['empresa_id', 'brand', 'last4', 'exp_month', 'exp_year', 'holder'],
    properties: [
        new OA\Property(property: 'id', type: 'integer', readOnly: true),
        new OA\Property(property: 'empresa_id', type: 'integer'),
        new OA\Property(property: 'brand', type: 'string'),
        new OA\Property(property: 'last4', type: 'string'),
        new OA\Property(property: 'exp_month', type: 'string'),
        new OA\Property(property: 'exp_year', type: 'string'),
        new OA\Property(property: 'holder', type: 'string'),
        new OA\Property(property: 'stripe_payment_method_id', type: 'string', nullable: true),
        new OA\Property(property: 'created_at', type: 'string', format: 'date-time', nullable: true, readOnly: true),
        new OA\Property(property: 'updated_at', type: 'string', format: 'date-time', nullable: true, readOnly: true),
    ]
)]
class TenantBillingCardSchema
{
}
