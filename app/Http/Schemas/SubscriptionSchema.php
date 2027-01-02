<?php

declare(strict_types=1);

namespace App\Http\Schemas;

use OpenApi\Attributes as OA;

#[OA\Schema(
    schema: 'Subscription',
    description: 'Esquema OpenAPI del modelo Subscription (tabla `subscriptions`).',
    required: ['tenant_id'],
    properties: [
        new OA\Property(property: 'id', type: 'integer', readOnly: true),
        new OA\Property(property: 'tenant_id', type: 'string'),
        new OA\Property(property: 'empresa_id', type: 'integer', nullable: true),
        new OA\Property(property: 'usuario_id', type: 'integer', nullable: true),
        new OA\Property(property: 'plan', type: 'string'),
        new OA\Property(property: 'status', type: 'string'),
        new OA\Property(property: 'max_users', type: 'integer'),
        new OA\Property(property: 'max_invoices_month', type: 'integer'),
        new OA\Property(property: 'max_ai_queries_month', type: 'integer'),
        new OA\Property(property: 'current_period_end', type: 'string', format: 'date-time', nullable: true),
        new OA\Property(property: 'creado_en', type: 'string', format: 'date-time', readOnly: true),
        new OA\Property(property: 'actualizado_en', type: 'string', format: 'date-time', readOnly: true),
        new OA\Property(property: 'stripe_customer_id', type: 'string', nullable: true),
        new OA\Property(property: 'stripe_subscription_id', type: 'string', nullable: true),
        new OA\Property(property: 'stripe_price_id', type: 'string', nullable: true),
    ]
)]
class SubscriptionSchema
{
}
