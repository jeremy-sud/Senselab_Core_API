<?php

declare(strict_types=1);

namespace App\Services;

use App\Exceptions\DomainException;
use App\Models\Subscription;
use App\Models\TenantUsage;
use App\Models\Usuario;
use App\Models\Venta;
use Carbon\Carbon;
use Illuminate\Support\Facades\Log;

/**
 * Capa de servicio para suscripciones SaaS, límites de cuotas y pasarela Stripe (Regla 2).
 */
class TenantSubscriptionService
{
    public function getStripeClient(): ?\Stripe\StripeClient
    {
        $secret = config('services.stripe.secret');
        if (!is_string($secret) || trim($secret) === '') {
            return null;
        }

        return new \Stripe\StripeClient($secret);
    }

    public function buildTenantId(int $empresaId): string
    {
        return 'sl_tenant_' . str_pad((string) $empresaId, 6, '0', STR_PAD_LEFT);
    }

    /**
     * Construye el perfil del tenant y sus cuotas reales en modo estrictamente solo-lectura (0 writes).
     *
     * @return array<string, mixed>
     */
    public function getProfile(Usuario $user): array
    {
        $empresaId = (int) $user->empresa_id;
        $tenantId = $this->buildTenantId($empresaId);

        $subscription = Subscription::where('empresa_id', $empresaId)
            ->where('tenant_id', $tenantId)
            ->first();

        $isGlobalAdmin = $user->hasRole('Super Administrador');
        $plan = $subscription !== null ? (string) $subscription->plan : ($isGlobalAdmin ? 'business' : 'starter');
        $status = $subscription !== null ? (string) $subscription->status : 'active';
        $maxUsersConfigured = $subscription !== null ? (int) $subscription->max_users : ($plan === 'business' ? 999999 : 1);
        $maxInvoicesConfigured = $subscription !== null ? (int) $subscription->max_invoices_month : ($plan === 'business' ? 999999 : 50);
        $maxAiConfigured = $subscription !== null ? (int) $subscription->max_ai_queries_month : ($plan === 'business' ? 999999 : 10);

        $usage = TenantUsage::where('tenant_id', $tenantId)->first();

        $actualUsers = Usuario::where('empresa_id', $empresaId)
            ->where('activo', true)
            ->where('eliminado', false)
            ->count();

        $actualInvoices = Venta::where('empresa_id', $empresaId)
            ->where('creado_en', '>=', now()->startOfMonth())
            ->count();

        $aiQueriesUsed = $usage !== null ? (int) $usage->ai_queries_count_current_month : 0;

        $isUnlimited = ($plan === 'business' || $plan === 'enterprise');
        switch ($plan) {
            case 'free':
                $planPrice = 0;
                break;
            case 'starter':
                $planPrice = 29;
                break;
            case 'pro':
                $planPrice = 79;
                break;
            case 'business':
                $planPrice = 149;
                break;
            case 'enterprise':
                $planPrice = 950;
                break;
            default:
                $planPrice = 29;
                break;
        }

        $billingPeriod = $this->resolveBillingPeriod($subscription);
        $linkedPlatforms = $this->resolveLinkedPlatforms();

        return [
            'status' => 'success',
            'user' => [
                'id' => (string) $user->id,
                'name' => $user->nombre . ' ' . $user->apellidos,
                'email' => $user->email,
                'company_name' => $user->empresa ? $user->empresa->nombre : 'Senselab Partners S.A.',
                'empresa_id' => $empresaId,
                'tenant_id' => $tenantId,
                'twofa_enabled' => (bool) $user->mfa_enabled,
                'linked_platforms' => $linkedPlatforms,
                'subscription' => [
                    'plan' => $plan,
                    'status' => $status,
                    'price' => $planPrice,
                    'billing_period' => $billingPeriod,
                    'usage' => [
                        'active_users' => [
                            'used' => $actualUsers,
                            'max' => $isUnlimited ? 'unlimited' : $maxUsersConfigured,
                        ],
                        'invoices_month' => [
                            'used' => $actualInvoices,
                            'max' => $isUnlimited ? 'unlimited' : $maxInvoicesConfigured,
                        ],
                        'ai_queries_month' => [
                            'used' => $aiQueriesUsed,
                            'max' => $isUnlimited ? 'unlimited' : $maxAiConfigured,
                        ],
                    ],
                ],
            ],
        ];
    }

    /**
     * Obtiene las tarjetas registradas en Stripe para el tenant.
     *
     * @return array<int, array<string, mixed>>
     */
    public function getPaymentMethods(Usuario $user): array
    {
        $tenantId = $this->buildTenantId((int) $user->empresa_id);
        $subscription = Subscription::where('tenant_id', $tenantId)->first();

        $stripe = $this->getStripeClient();
        if (!$stripe || !$subscription || empty($subscription->stripe_customer_id)) {
            return [];
        }

        $customer = $stripe->customers->retrieve($subscription->stripe_customer_id, [
            'expand' => ['invoice_settings.default_payment_method'],
        ]);
        $defaultPm = $customer->invoice_settings?->default_payment_method;
        $defaultPmId = is_object($defaultPm) && isset($defaultPm->id)
            ? (string) $defaultPm->id
            : (is_string($defaultPm) ? $defaultPm : null);

        $pms = $stripe->paymentMethods->all([
            'customer' => $subscription->stripe_customer_id,
            'type' => 'card',
        ]);

        return collect($pms->data)->map(static function ($pm) use ($defaultPmId): array {
            $card = $pm->card;

            return [
                'id' => $pm->id,
                'brand' => $card?->brand,
                'last4' => $card?->last4,
                'exp_month' => $card?->exp_month,
                'exp_year' => $card?->exp_year,
                'is_default' => $pm->id === $defaultPmId,
            ];
        })->values()->all();
    }

    /**
     * Asocia un PaymentMethod de Stripe al cliente del tenant.
     *
     * @return array{status: int, payload: array<string, mixed>}
     */
    public function savePaymentMethod(Usuario $user, string $paymentMethodId): array
    {
        $tenantId = $this->buildTenantId((int) $user->empresa_id);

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
                'current_period_end' => now()->addYear(),
            ]
        );

        $stripe = $this->getStripeClient();
        if (!$stripe) {
            return [
                'status' => 503,
                'payload' => [
                    'success' => false,
                    'message' => 'Pasarela de pagos Stripe no configurada en este entorno.',
                ],
            ];
        }

        $stripeCustomerId = $subscription->stripe_customer_id;

        if (empty($stripeCustomerId)) {
            $customer = $stripe->customers->create([
                'email' => $user->email,
                'name' => $user->nombre . ' ' . $user->apellidos,
                'metadata' => [
                    'tenant_id' => $tenantId,
                    'company_name' => $user->empresa ? $user->empresa->nombre : 'Senselab B2B Tenant',
                ],
            ]);
            $stripeCustomerId = $customer->id;
            $subscription->update(['stripe_customer_id' => $stripeCustomerId]);
        }

        $stripe->paymentMethods->attach($paymentMethodId, [
            'customer' => $stripeCustomerId,
        ]);

        $stripe->customers->update($stripeCustomerId, [
            'invoice_settings' => [
                'default_payment_method' => $paymentMethodId,
            ],
        ]);

        return [
            'status' => 200,
            'payload' => [
                'success' => true,
                'message' => 'Método de pago registrado exitosamente en Stripe.',
            ],
        ];
    }

    /**
     * Actualiza el plan de suscripción del tenant (local sandbox o Stripe).
     *
     * @return array{status: int, payload: array<string, mixed>}
     */
    public function upgradeSubscription(Usuario $user, string $plan): array
    {
        $tenantId = $this->buildTenantId((int) $user->empresa_id);
        [$maxUsers, $maxInvoices, $maxAi] = $this->resolvePlanLimits($plan);

        $stripe = $this->getStripeClient();
        if (!$stripe) {
            if (!app()->environment(['local', 'testing'])) {
                Log::error('[Stripe Upgrade] Intento de upgrade sin Stripe configurado fuera de local/testing.', [
                    'env' => app()->environment(),
                    'empresa_id' => $user->empresa_id,
                    'plan' => $plan,
                ]);

                return [
                    'status' => 503,
                    'payload' => [
                        'success' => false,
                        'message' => 'Pasarela de pagos Stripe no configurada en este entorno.',
                    ],
                ];
            }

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

            return [
                'status' => 200,
                'payload' => [
                    'success' => true,
                    'message' => "Suscripción actualizada exitosamente al plan {$plan}.",
                    'subscription' => $subscription,
                ],
            ];
        }

        $subscription = Subscription::where('tenant_id', $tenantId)->first();
        if (!$subscription || empty($subscription->stripe_customer_id)) {
            return [
                'status' => 402,
                'payload' => [
                    'success' => false,
                    'message' => 'Debe registrar un método de pago antes de adquirir un plan.',
                ],
            ];
        }

        $priceId = config("services.stripe.prices.{$plan}");
        if (empty($priceId)) {
            return [
                'status' => 422,
                'payload' => [
                    'success' => false,
                    'message' => 'Configuración de precio de Stripe faltante para el plan seleccionado.',
                ],
            ];
        }

        $stripeSubscriptionId = $subscription->stripe_subscription_id;

        if (empty($stripeSubscriptionId)) {
            $stripeSub = $stripe->subscriptions->create([
                'customer' => $subscription->stripe_customer_id,
                'items' => [['price' => $priceId]],
                'payment_behavior' => 'default_incomplete',
                'payment_settings' => ['save_default_payment_method' => 'on_subscription'],
                'expand' => ['latest_invoice.payment_intent'],
            ]);
        } else {
            $stripeSub = $stripe->subscriptions->retrieve($stripeSubscriptionId);
            $stripeSub = $stripe->subscriptions->update($stripeSubscriptionId, [
                'items' => [
                    [
                        'id' => $stripeSub->items->data[0]->id,
                        'price' => $priceId,
                    ],
                ],
                'proration_behavior' => 'create_prorations',
                'payment_behavior' => 'pending_if_incomplete',
                'expand' => ['latest_invoice.payment_intent'],
            ]);
        }

        $latestInvoice = $stripeSub->latest_invoice;
        $paymentIntent = is_object($latestInvoice) ? ($latestInvoice->payment_intent ?? null) : null;

        if (is_object($paymentIntent) && ($paymentIntent->status ?? null) === 'requires_action') {
            $subscription->update([
                'stripe_subscription_id' => $stripeSub->id,
                'stripe_price_id' => $priceId,
                'status' => 'inactive',
            ]);

            return [
                'status' => 200,
                'payload' => [
                    'requires_action' => true,
                    'payment_intent_client_secret' => data_get($paymentIntent, 'client_secret'),
                    'message' => 'Autenticación 3D Secure requerida por el banco emisor.',
                ],
            ];
        }

        $isActiveStripeSub = in_array($stripeSub->status, ['active', 'trialing'], true);
        $subscription->update([
            'stripe_subscription_id' => $stripeSub->id,
            'stripe_price_id' => $priceId,
            'plan' => $isActiveStripeSub ? $plan : $subscription->plan,
            'status' => $isActiveStripeSub ? 'active' : 'inactive',
            'max_users' => $isActiveStripeSub ? $maxUsers : $subscription->max_users,
            'max_invoices_month' => $isActiveStripeSub ? $maxInvoices : $subscription->max_invoices_month,
            'max_ai_queries_month' => $isActiveStripeSub ? $maxAi : $subscription->max_ai_queries_month,
            'current_period_end' => Carbon::createFromTimestamp((int) data_get($stripeSub, 'current_period_end', 0)),
        ]);

        return [
            'status' => 200,
            'payload' => [
                'success' => true,
                'message' => $isActiveStripeSub
                    ? "Suscripción actualizada exitosamente al plan {$plan}."
                    : 'Suscripción registrada y pendiente de confirmación de pago en Stripe.',
                'subscription' => $subscription,
            ],
        ];
    }

    /**
     * Procesa eventos webhook firmados de Stripe.
     *
     * @return array{status: int, payload: array<string, mixed>}
     */
    public function handleStripeWebhook(string $payload, ?string $sigHeader): array
    {
        $endpointSecret = config('services.stripe.webhook_secret');
        $stripe = $this->getStripeClient();

        if (!$stripe) {
            return [
                'status' => 503,
                'payload' => [
                    'success' => false,
                    'message' => 'Pasarela de pagos Stripe no configurada en este entorno.',
                ],
            ];
        }

        try {
            if (!empty($endpointSecret)) {
                $event = \Stripe\Webhook::constructEvent($payload, (string) $sigHeader, (string) $endpointSecret);
            } elseif (!app()->environment(['local', 'testing'])) {
                Log::error('[Stripe Webhook] STRIPE_WEBHOOK_SECRET no configurado fuera de local/testing.');
                return [
                    'status' => 500,
                    'payload' => [
                        'success' => false,
                        'message' => 'Firma criptográfica de webhook obligatoria en este entorno.',
                    ],
                ];
            } else {
                $data = json_decode($payload, true);
                $event = \Stripe\Event::constructFrom(is_array($data) ? $data : []);
            }
        } catch (\Exception $e) {
            if ($e instanceof DomainException) {
                throw $e;
            }
            return [
                'status' => 400,
                'payload' => ['error' => 'Webhook signature verification failed.'],
            ];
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
                            'current_period_end' => Carbon::createFromTimestamp((int) data_get($stripeSub, 'current_period_end', 0)),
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
                        'plan' => 'starter',
                        'max_users' => 1,
                        'max_invoices_month' => 50,
                        'max_ai_queries_month' => 10,
                    ]);
                    Log::warning('[Stripe Webhook] Suscripción cancelada de Stripe para tenant: ' . $subscription->tenant_id);
                }
                break;
        }

        return [
            'status' => 200,
            'payload' => ['status' => 'success'],
        ];
    }

    /**
     * @return array{0: int, 1: int, 2: int}
     */
    private function resolvePlanLimits(string $plan): array
    {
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

        return [$maxUsers, $maxInvoices, $maxAi];
    }

    /**
     * Deriva el período de facturación real desde la suscripción activa (FASE 66.3 — Regla 4).
     */
    private function resolveBillingPeriod(?Subscription $subscription): string
    {
        if ($subscription === null) {
            return 'monthly';
        }

        $priceId = strtolower((string) ($subscription->stripe_price_id ?? ''));
        if ($priceId !== '' && (str_contains($priceId, 'year') || str_contains($priceId, 'annual'))) {
            return 'annual';
        }

        $periodEnd = $subscription->current_period_end;
        $createdAt = $subscription->getAttribute('creado_en');
        if ($periodEnd !== null && $createdAt instanceof \Carbon\CarbonInterface) {
            if ($createdAt->diffInDays($periodEnd, false) >= 300) {
                return 'annual';
            }
        }

        return 'monthly';
    }

    /**
     * Determina las plataformas OAuth realmente configuradas en el runtime (FASE 66.3 — Regla 4).
     *
     * @return array{google: bool, apple: bool, github: bool, microsoft: bool}
     */
    private function resolveLinkedPlatforms(): array
    {
        return [
            'google' => trim((string) config('services.google.client_id', '')) !== '',
            'apple' => trim((string) config('services.apple.client_id', '')) !== '',
            'github' => trim((string) config('services.github.client_id', '')) !== '',
            'microsoft' => trim((string) config('services.microsoft.client_id', '')) !== '',
        ];
    }
}
