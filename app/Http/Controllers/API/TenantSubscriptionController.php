<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\Controller;
use App\Http\Requests\SaveTenantPaymentMethodRequest;
use App\Http\Requests\UpgradeTenantSubscriptionRequest;
use App\Models\Subscription;
use App\Models\TenantUsage;
use App\Models\Usuario;
use App\Models\Venta;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use OpenApi\Attributes as OA;

class TenantSubscriptionController extends Controller
{
    /**
     * Obtener el cliente de Stripe configurado.
     */
    protected function getStripeClient(): ?\Stripe\StripeClient
    {
        $secret = config('services.stripe.secret');
        if (!is_string($secret) || trim($secret) === '') {
            return null;
        }

        return new \Stripe\StripeClient($secret);
    }

    /**
     * Obtener el perfil del usuario autenticado con sus límites y uso de cuotas.
     */
    #[OA\Get(
        path: '/api/v5/user/profile',
        operationId: 'getTenantProfile',
        summary: 'Obtener perfil y límites del plan ERP',
        description: 'Retorna la información del usuario junto con su suscripción activa, límites del plan y consumos del mes actual.',
        security: [['sanctum' => []]],
        tags: ['Suscripciones'],
        responses: [
            new OA\Response(
                response: 200,
                description: 'Perfil y límites obtenidos exitosamente',
                content: new OA\JsonContent(
                    properties: [
                        new OA\Property(property: 'status', type: 'string', example: 'success'),
                        new OA\Property(
                            property: 'user',
                            properties: [
                                new OA\Property(property: 'id', type: 'string', example: '1'),
                                new OA\Property(property: 'name', type: 'string', example: 'Jeremy Arias Solano'),
                                new OA\Property(property: 'email', type: 'string', example: 'admin@scisenselab.com'),
                                new OA\Property(property: 'company_name', type: 'string', example: 'Senselab Partners S.A.'),
                                new OA\Property(property: 'twofa_enabled', type: 'boolean', example: true),
                                new OA\Property(
                                    property: 'linked_platforms',
                                    properties: [
                                        new OA\Property(property: 'google', type: 'boolean', example: true),
                                        new OA\Property(property: 'apple', type: 'boolean', example: false),
                                        new OA\Property(property: 'github', type: 'boolean', example: true),
                                        new OA\Property(property: 'microsoft', type: 'boolean', example: false)
                                    ]
                                ),
                                new OA\Property(
                                    property: 'subscription',
                                    properties: [
                                        new OA\Property(property: 'plan', type: 'string', example: 'business'),
                                        new OA\Property(property: 'status', type: 'string', example: 'active'),
                                        new OA\Property(property: 'price', type: 'number', example: 149),
                                        new OA\Property(property: 'billing_period', type: 'string', example: 'annual'),
                                        new OA\Property(
                                            property: 'usage',
                                            properties: [
                                                new OA\Property(
                                                    property: 'active_users',
                                                    properties: [
                                                        new OA\Property(property: 'used', type: 'integer', example: 1),
                                                        new OA\Property(property: 'max', type: 'mixed', example: 'unlimited')
                                                    ]
                                                ),
                                                new OA\Property(
                                                    property: 'invoices_month',
                                                    properties: [
                                                        new OA\Property(property: 'used', type: 'integer', example: 74),
                                                        new OA\Property(property: 'max', type: 'mixed', example: 'unlimited')
                                                    ]
                                                ),
                                                new OA\Property(
                                                    property: 'ai_queries_month',
                                                    properties: [
                                                        new OA\Property(property: 'used', type: 'integer', example: 42),
                                                        new OA\Property(property: 'max', type: 'mixed', example: 'unlimited')
                                                    ]
                                                )
                                            ]
                                        )
                                    ]
                                )
                            ]
                        )
                    ]
                )
            ),
            new OA\Response(
                response: 401,
                description: 'No autenticado'
            )
        ]
    )]
    public function getProfile(Request $request): JsonResponse
    {
        /** @var \App\Models\Usuario $user */
        $user = Auth::user();
        
        // Derivar siempre el tenant_id exclusivamente desde la empresa del usuario autenticado
        // (nunca aceptar X-Senselab-Tenant-Id para evitar IDOR cross-tenant en facturación)
        $tenantId = 'sl_tenant_' . str_pad((string) $user->empresa_id, 6, '0', STR_PAD_LEFT);

        // FASE 52 (API-01): GET /api/v5/user/profile es estrictamente de SOLO LECTURA (0 escrituras en BD)
        $subscription = Subscription::where('empresa_id', $user->empresa_id)
            ->where('tenant_id', $tenantId)
            ->first();

        $isGlobalAdmin = $user->hasRole('Super Administrador');
        $plan = $subscription !== null ? (string) $subscription->plan : ($isGlobalAdmin ? 'business' : 'starter');
        $status = $subscription !== null ? (string) $subscription->status : 'active';
        $maxUsersConfigured = $subscription !== null ? (int) $subscription->max_users : ($plan === 'business' ? 999999 : 1);
        $maxInvoicesConfigured = $subscription !== null ? (int) $subscription->max_invoices_month : ($plan === 'business' ? 999999 : 50);
        $maxAiConfigured = $subscription !== null ? (int) $subscription->max_ai_queries_month : ($plan === 'business' ? 999999 : 10);

        $usage = TenantUsage::where('tenant_id', $tenantId)->first();

        // Calcular consumos reales del mes en curso (solo consultas SELECT)
        $actualUsers = Usuario::where('empresa_id', $user->empresa_id)
            ->where('activo', true)
            ->where('eliminado', false)
            ->count();

        $actualInvoices = Venta::where('empresa_id', $user->empresa_id)
            ->where('creado_en', '>=', now()->startOfMonth())
            ->count();

        $aiQueriesUsed = $usage !== null ? (int) $usage->ai_queries_count_current_month : 0;

        // Determinar límites del plan para retornar
        $isUnlimited = ($plan === 'business' || $plan === 'enterprise');

        $maxUsers = $isUnlimited ? 'unlimited' : $maxUsersConfigured;
        $maxInvoices = $isUnlimited ? 'unlimited' : $maxInvoicesConfigured;
        $maxAi = $isUnlimited ? 'unlimited' : $maxAiConfigured;

        $planPrice = match ($plan) {
            'free' => 0,
            'starter' => 29,
            'pro' => 79,
            'business' => 149,
            'enterprise' => 950,
            default => 29,
        };

        // Formatear respuesta idéntica a las interfaces useTenantLimits.ts
        return response()->json([
            'status' => 'success',
            'user' => [
                'id' => (string) $user->id,
                'name' => $user->nombre . ' ' . $user->apellidos,
                'email' => $user->email,
                'company_name' => $user->empresa ? $user->empresa->nombre : 'Senselab Partners S.A.',
                'empresa_id' => $user->empresa_id,
                'tenant_id' => $tenantId,
                'twofa_enabled' => (bool) $user->mfa_enabled,
                'linked_platforms' => [
                    'google' => true,
                    'apple' => false,
                    'github' => $plan === 'business',
                    'microsoft' => false,
                ],
                'subscription' => [
                    'plan' => $plan,
                    'status' => $status,
                    'price' => $planPrice,
                    'billing_period' => 'annual',
                    'usage' => [
                        'active_users' => [
                            'used' => $actualUsers,
                            'max' => $maxUsers,
                        ],
                        'invoices_month' => [
                            'used' => $actualInvoices,
                            'max' => $maxInvoices,
                        ],
                        'ai_queries_month' => [
                            'used' => $aiQueriesUsed,
                            'max' => $maxAi,
                        ],
                    ],
                ],
            ],
        ]);
    }

    /**
     * Obtener los métodos de pago registrados en Stripe.
     */
    #[OA\Get(
        path: '/api/v5/tenant/payment-methods',
        operationId: 'listTenantPaymentMethods',
        summary: 'Listar métodos de pago registrados en Stripe',
        security: [['sanctum' => []]],
        tags: ['Suscripciones'],
        responses: [
            new OA\Response(response: 200, description: 'Listado de métodos de pago'),
            new OA\Response(response: 401, description: 'No autenticado'),
        ]
    )]
    public function getPaymentMethods(Request $request): JsonResponse
    {
        /** @var \App\Models\Usuario $user */
        $user = Auth::user();
        $tenantId = 'sl_tenant_' . str_pad((string)$user->empresa_id, 6, '0', STR_PAD_LEFT);
        $subscription = Subscription::where('tenant_id', $tenantId)->first();

        // Si Stripe no está configurado o el cliente aún no tiene stripe_customer_id, retornar lista vacía real
        $stripe = $this->getStripeClient();
        if (!$stripe || !$subscription || empty($subscription->stripe_customer_id)) {
            return response()->json([]);
        }

        try {
            $customer = $stripe->customers->retrieve($subscription->stripe_customer_id, [
                'expand' => ['invoice_settings.default_payment_method']
            ]);
            $defaultPm = $customer->invoice_settings?->default_payment_method;
            $defaultPmId = is_object($defaultPm) && isset($defaultPm->id) ? (string) $defaultPm->id : (is_string($defaultPm) ? $defaultPm : null);

            $pms = $stripe->paymentMethods->all([
                'customer' => $subscription->stripe_customer_id,
                'type' => 'card'
            ]);

            $formatted = collect($pms->data)->map(function ($pm) use ($defaultPmId) {
                $card = $pm->card;

                return [
                    'id' => $pm->id,
                    'brand' => $card?->brand,
                    'last4' => $card?->last4,
                    'exp_month' => $card?->exp_month,
                    'exp_year' => $card?->exp_year,
                    'is_default' => $pm->id === $defaultPmId
                ];
            });

            return response()->json($formatted);
        } catch (\Exception $e) {
            if ($e instanceof \App\Exceptions\DomainException || $e instanceof \Illuminate\Validation\ValidationException || $e instanceof \Illuminate\Auth\Access\AuthorizationException || $e instanceof \Illuminate\Auth\AuthenticationException || $e instanceof \Illuminate\Database\Eloquent\ModelNotFoundException || $e instanceof \Symfony\Component\HttpKernel\Exception\HttpExceptionInterface) {
                throw $e;
            }
            Log::error('[Stripe PaymentMethods] Failed to retrieve cards: ' . $e->getMessage());
            return response()->json([
                'error' => 'No se pudieron recuperar las tarjetas desde Stripe.'
            ], 500);
        }
    }

    /**
     * Asociar un PaymentMethod (tarjeta tokenizada) al cliente en Stripe.
     */
    #[OA\Post(
        path: '/api/v5/tenant/payment-methods',
        operationId: 'saveTenantPaymentMethod',
        summary: 'Asociar método de pago Stripe al tenant',
        description: 'Asocia un PaymentMethod tokenizado de Stripe como método predeterminado del cliente.',
        security: [['sanctum' => []]],
        tags: ['Suscripciones'],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                properties: [
                    new OA\Property(property: 'payment_method_id', type: 'string', example: 'pm_1Q2w3e4r5t6y'),
                ]
            )
        ),
        responses: [
            new OA\Response(response: 200, description: 'Método de pago registrado exitosamente'),
            new OA\Response(response: 422, description: 'Datos inválidos o error de Stripe'),
            new OA\Response(response: 503, description: 'Pasarela Stripe no configurada'),
        ]
    )]
    public function savePaymentMethod(SaveTenantPaymentMethodRequest $request): JsonResponse
    {
        /** @var \App\Models\Usuario $user */
        $user = Auth::user();
        $tenantId = 'sl_tenant_' . str_pad((string)$user->empresa_id, 6, '0', STR_PAD_LEFT);

        $subscription = Subscription::firstOrCreate(
            ['tenant_id' => $tenantId],
            [
                'empresa_id' => $user->empresa_id,
                'usuario_id' => $user->id,
                'plan' => 'starter',
                'status' => 'active',
                'max_users' => 1,
                'max_invoices_month' => 50,
                'max_ai_queries_month' => 10,
                'current_period_end' => now()->addYear()
            ]
        );

        $stripe = $this->getStripeClient();
        if (!$stripe) {
            return response()->json([
                'success' => false,
                'message' => 'Pasarela de pagos Stripe no configurada en este entorno.',
            ], 503);
        }

        try {
            $stripeCustomerId = $subscription->stripe_customer_id;
            
            // 1. Crear el Customer en Stripe si no existe
            if (empty($stripeCustomerId)) {
                $customer = $stripe->customers->create([
                    'email' => $user->email,
                    'name' => $user->nombre . ' ' . $user->apellidos,
                    'metadata' => [
                        'tenant_id' => $tenantId,
                        'company_name' => $user->empresa ? $user->empresa->nombre : 'Senselab B2B Tenant'
                    ]
                ]);
                $stripeCustomerId = $customer->id;
                $subscription->update(['stripe_customer_id' => $stripeCustomerId]);
            }

            // 2. Asociar la tarjeta (PaymentMethod) al Customer
            $paymentMethodId = $request->input('payment_method_id');
            $stripe->paymentMethods->attach($paymentMethodId, [
                'customer' => $stripeCustomerId
            ]);

            // 3. Establecer como método de pago predeterminado
            $stripe->customers->update($stripeCustomerId, [
                'invoice_settings' => [
                    'default_payment_method' => $paymentMethodId
                ]
            ]);

            return response()->json([
                'success' => true,
                'message' => 'Método de pago registrado exitosamente en Stripe.'
            ]);
        } catch (\Exception $e) {
            if ($e instanceof \App\Exceptions\DomainException || $e instanceof \Illuminate\Validation\ValidationException || $e instanceof \Illuminate\Auth\Access\AuthorizationException || $e instanceof \Illuminate\Auth\AuthenticationException || $e instanceof \Illuminate\Database\Eloquent\ModelNotFoundException || $e instanceof \Symfony\Component\HttpKernel\Exception\HttpExceptionInterface) {
                throw $e;
            }
            Log::error('[Stripe PaymentMethod Attachment] Failed: ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'message' => 'Error al registrar la tarjeta: ' . $e->getMessage()
            ], 422);
        }
    }

    /**
     * Crear o actualizar la suscripción del inquilino en Stripe.
     */
    #[OA\Post(
        path: '/api/v5/billing/subscription/upgrade',
        operationId: 'upgradeTenantSubscription',
        summary: 'Actualizar plan de suscripción del tenant',
        description: 'Cambia el plan SaaS del tenant y recalcula sus cuotas de usuarios, facturas mensuales y consultas IA.',
        security: [['sanctum' => []]],
        tags: ['Suscripciones'],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['plan'],
                properties: [
                    new OA\Property(property: 'plan', type: 'string', enum: ['free', 'starter', 'pro', 'business', 'enterprise'], example: 'business'),
                ]
            )
        ),
        responses: [
            new OA\Response(response: 200, description: 'Suscripción actualizada'),
            new OA\Response(response: 402, description: 'Método de pago requerido'),
            new OA\Response(response: 422, description: 'Plan inválido o error de pasarela'),
            new OA\Response(response: 503, description: 'Pasarela Stripe no configurada en este entorno'),
        ]
    )]
    public function upgradeSubscription(UpgradeTenantSubscriptionRequest $request): JsonResponse
    {
        /** @var \App\Models\Usuario $user */
        $user = Auth::user();
        $tenantId = 'sl_tenant_' . str_pad((string) $user->empresa_id, 6, '0', STR_PAD_LEFT);
        $plan = (string) $request->validated('plan');

        // Configurar los límites correspondientes al plan seleccionado
        $maxUsers = match ($plan) {
            'free', 'starter' => 1,
            'pro' => 3,
            'business', 'enterprise' => 999999,
            default => 1,
        };

        $maxInvoices = match ($plan) {
            'free' => 10,
            'starter' => 50,
            'pro' => 250,
            'business', 'enterprise' => 999999,
            default => 50,
        };

        $maxAi = match ($plan) {
            'free' => 5,
            'starter' => 10,
            'pro' => 100,
            'business', 'enterprise' => 999999,
            default => 10,
        };

        $stripe = $this->getStripeClient();
        if (!$stripe) {
            if (!app()->environment(['local', 'testing'])) {
                Log::error('[Stripe Upgrade] Intento de upgrade sin Stripe configurado fuera de local/testing.', [
                    'env' => app()->environment(),
                    'empresa_id' => $user->empresa_id,
                    'plan' => $plan,
                ]);

                return response()->json([
                    'success' => false,
                    'message' => 'Pasarela de pagos Stripe no configurada en este entorno.',
                ], 503);
            }

            // Modo sandbox estrictamente restringido a local/testing cuando Stripe no está configurado
            $subscription = Subscription::updateOrCreate(
                ['tenant_id' => $tenantId],
                [
                    'empresa_id' => $user->empresa_id,
                    'usuario_id' => $user->id,
                    'plan' => $plan,
                    'status' => 'active',
                    'max_users' => $maxUsers,
                    'max_invoices_month' => $maxInvoices,
                    'max_ai_queries_month' => $maxAi,
                    'current_period_end' => now()->addYear(),
                ]
            );

            return response()->json([
                'success' => true,
                'message' => "Suscripción actualizada exitosamente al plan {$plan}.",
                'subscription' => $subscription,
            ]);
        }

        try {
            $subscription = Subscription::where('tenant_id', $tenantId)->first();
            if (!$subscription || empty($subscription->stripe_customer_id)) {
                return response()->json([
                    'success' => false,
                    'message' => 'Debe registrar un método de pago antes de adquirir un plan.'
                ], 402);
            }

            // Obtener el ID del precio en Stripe
            $priceId = config("services.stripe.prices.{$plan}");
            if (empty($priceId)) {
                return response()->json([
                    'success' => false,
                    'message' => 'Configuración de precio de Stripe faltante para el plan seleccionado.'
                ], 422);
            }

            $stripeSubscriptionId = $subscription->stripe_subscription_id;

            if (empty($stripeSubscriptionId)) {
                // 1. Crear nueva suscripción en Stripe
                $stripeSub = $stripe->subscriptions->create([
                    'customer' => $subscription->stripe_customer_id,
                    'items' => [['price' => $priceId]],
                    'payment_behavior' => 'default_incomplete',
                    'payment_settings' => ['save_default_payment_method' => 'on_subscription'],
                    'expand' => ['latest_invoice.payment_intent']
                ]);
            } else {
                // 2. Actualizar suscripción existente
                $stripeSub = $stripe->subscriptions->retrieve($stripeSubscriptionId);
                $stripeSub = $stripe->subscriptions->update($stripeSubscriptionId, [
                    'items' => [
                        [
                            'id' => $stripeSub->items->data[0]->id,
                            'price' => $priceId
                        ]
                    ],
                    'proration_behavior' => 'create_prorations',
                    'payment_behavior' => 'pending_if_incomplete',
                    'expand' => ['latest_invoice.payment_intent']
                ]);
            }

            // 3. Verificar si el pago requiere autenticación adicional (3D Secure / SCA)
            $latestInvoice = $stripeSub->latest_invoice;
            $paymentIntent = $latestInvoice ? $latestInvoice->payment_intent : null;

            if ($paymentIntent && $paymentIntent->status === 'requires_action') {
                $subscription->update([
                    'stripe_subscription_id' => $stripeSub->id,
                    'stripe_price_id' => $priceId,
                    'status' => 'inactive'
                ]);

                return response()->json([
                    'requires_action' => true,
                    'payment_intent_client_secret' => $paymentIntent->client_secret,
                    'message' => 'Autenticación 3D Secure requerida por el banco emisor.'
                ]);
            }

            // 4. Actualizar estado local estrictamente acorde al estado real devuelto por Stripe
            $isActiveStripeSub = in_array($stripeSub->status, ['active', 'trialing'], true);
            $subscription->update([
                'stripe_subscription_id' => $stripeSub->id,
                'stripe_price_id' => $priceId,
                'plan' => $isActiveStripeSub ? $plan : $subscription->plan,
                'status' => $isActiveStripeSub ? 'active' : 'inactive',
                'max_users' => $isActiveStripeSub ? $maxUsers : $subscription->max_users,
                'max_invoices_month' => $isActiveStripeSub ? $maxInvoices : $subscription->max_invoices_month,
                'max_ai_queries_month' => $isActiveStripeSub ? $maxAi : $subscription->max_ai_queries_month,
                'current_period_end' => \Carbon\Carbon::createFromTimestamp($stripeSub->current_period_end),
            ]);

            return response()->json([
                'success' => true,
                'message' => $isActiveStripeSub
                    ? "Suscripción actualizada exitosamente al plan {$plan}."
                    : 'Suscripción registrada y pendiente de confirmación de pago en Stripe.',
                'subscription' => $subscription,
            ]);
        } catch (\Exception $e) {
            if ($e instanceof \App\Exceptions\DomainException || $e instanceof \Illuminate\Validation\ValidationException || $e instanceof \Illuminate\Auth\Access\AuthorizationException || $e instanceof \Illuminate\Auth\AuthenticationException || $e instanceof \Illuminate\Database\Eloquent\ModelNotFoundException || $e instanceof \Symfony\Component\HttpKernel\Exception\HttpExceptionInterface) {
                throw $e;
            }
            Log::error('[Stripe Upgrade] Subscription update failed: ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'message' => 'Error al procesar la suscripción: ' . $e->getMessage()
            ], 422);
        }
    }

    /**
     * Procesar Webhooks de Stripe de manera asíncrona.
     */
    #[OA\Post(
        path: '/api/v5/billing/stripe-webhook',
        operationId: 'handleStripeWebhook',
        summary: 'Receptor firmado de webhooks Stripe',
        tags: ['Suscripciones'],
        responses: [
            new OA\Response(response: 200, description: 'Webhook procesado'),
            new OA\Response(response: 400, description: 'Firma Stripe-Signature inválida'),
            new OA\Response(response: 503, description: 'Stripe o webhook secret no configurado'),
        ]
    )]
    public function handleStripeWebhook(Request $request): JsonResponse
    {
        $payload = $request->getContent();
        $sigHeader = $request->header('Stripe-Signature');
        $endpointSecret = config('services.stripe.webhook_secret');
        
        $stripe = $this->getStripeClient();
        if (!$stripe) {
            return response()->json([
                'success' => false,
                'message' => 'Pasarela de pagos Stripe no configurada en este entorno.',
            ], 503);
        }

        try {
            if (!empty($endpointSecret)) {
                $event = \Stripe\Webhook::constructEvent($payload, (string) $sigHeader, (string) $endpointSecret);
            } elseif (!app()->environment(['local', 'testing'])) {
                Log::error('[Stripe Webhook] STRIPE_WEBHOOK_SECRET no configurado fuera de local/testing.');
                return response()->json([
                    'success' => false,
                    'message' => 'Firma criptográfica de webhook obligatoria en este entorno.',
                ], 500);
            } else {
                $data = json_decode($payload, true);
                $event = \Stripe\Event::constructFrom(is_array($data) ? $data : []);
            }
        } catch (\Exception $e) {
            if ($e instanceof \App\Exceptions\DomainException || $e instanceof \Illuminate\Validation\ValidationException || $e instanceof \Illuminate\Auth\Access\AuthorizationException || $e instanceof \Illuminate\Auth\AuthenticationException || $e instanceof \Illuminate\Database\Eloquent\ModelNotFoundException || $e instanceof \Symfony\Component\HttpKernel\Exception\HttpExceptionInterface) {
                throw $e;
            }
            return response()->json(['error' => 'Webhook signature verification failed.'], 400);
        }

        Log::info('[Stripe Webhook] Received event: ' . $event->type);

        switch ($event->type) {
            case 'invoice.payment_succeeded':
                $invoice = $event->data->object;
                if (!empty($invoice->subscription)) {
                    $subscription = Subscription::withoutGlobalScopes()
                        ->where('stripe_subscription_id', $invoice->subscription)
                        ->first();
                    if ($subscription) {
                        $stripeSub = $stripe->subscriptions->retrieve($invoice->subscription);
                        $subscription->update([
                            'status' => 'active',
                            'current_period_end' => \Carbon\Carbon::createFromTimestamp($stripeSub->current_period_end)
                        ]);
                        Log::info('[Stripe Webhook] Suscripción renovada exitosamente para tenant: ' . $subscription->tenant_id);
                    }
                }
                break;

            case 'customer.subscription.deleted':
                $stripeSub = $event->data->object;
                $subscription = Subscription::withoutGlobalScopes()
                    ->where('stripe_subscription_id', $stripeSub->id)
                    ->first();
                if ($subscription) {
                    $subscription->update([
                        'status' => 'inactive',
                        'plan' => 'starter', // Resetear al plan básico
                        'max_users' => 1,
                        'max_invoices_month' => 50,
                        'max_ai_queries_month' => 10
                    ]);
                    Log::warning('[Stripe Webhook] Suscripción cancelada de Stripe para tenant: ' . $subscription->tenant_id);
                }
                break;
        }

        return response()->json(['status' => 'success']);
    }
}
