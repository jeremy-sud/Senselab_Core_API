<?php

declare(strict_types=1);

namespace Tests\Feature\Billing;

use App\Models\Empresa;
use App\Models\Subscription;
use App\Models\Usuario;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Cobertura integral del webhook firmado de Stripe y gestión de métodos de pago SaaS (FASE 55 — QA-03).
 */
#[Group('billing')]
#[Group('security')]
class StripeWebhookAndBillingTest extends TestCase
{
    use RefreshDatabase;

    private Empresa $empresa;
    private Usuario $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedRoles();
        $this->seedPermisos();

        $this->empresa = $this->createEmpresa(['nombre' => 'Billing Corp S.A.']);
        $this->admin = $this->createAdminUsuario(['empresa_id' => $this->empresa->id]);
    }

    #[Test]
    public function stripe_webhook_retorna_503_si_pasarela_no_esta_configurada(): void
    {
        config()->set('services.stripe.secret', '');

        $this->postJson('/api/v5/billing/stripe-webhook', ['type' => 'ping'])
            ->assertStatus(503)
            ->assertJsonPath('success', false);
    }

    #[Test]
    public function stripe_webhook_rechaza_firma_hmac_invalida_con_400(): void
    {
        config()->set('services.stripe.secret', 'sk_test_fake_key_for_unit_validation');
        config()->set('services.stripe.webhook_secret', 'whsec_test_secret_senselab_v510');

        $payload = json_encode([
            'id' => 'evt_forged_1',
            'type' => 'customer.subscription.deleted',
            'data' => ['object' => ['id' => 'sub_forged_123']],
        ], JSON_THROW_ON_ERROR);

        $response = $this->call(
            'POST',
            '/api/v5/billing/stripe-webhook',
            [],
            [],
            [],
            [
                'CONTENT_TYPE' => 'application/json',
                'HTTP_STRIPE_SIGNATURE' => 't=' . time() . ',v1=deadbeef00000000000000000000000000000000000000000000000000000000',
            ],
            $payload
        );

        $response->assertStatus(400)
            ->assertJsonPath('error', 'Webhook signature verification failed.');
    }

    #[Test]
    public function stripe_webhook_con_firma_valida_degrada_suscripcion_cancelada(): void
    {
        $webhookSecret = 'whsec_test_secret_senselab_v510';
        config()->set('services.stripe.secret', 'sk_test_fake_key_for_unit_validation');
        config()->set('services.stripe.webhook_secret', $webhookSecret);

        $subscription = Subscription::createForTenant($this->empresa->id, [
            'tenant_id' => 'sl_tenant_' . str_pad((string) $this->empresa->id, 6, '0', STR_PAD_LEFT),
            'stripe_customer_id' => 'cus_test_001',
            'stripe_subscription_id' => 'sub_live_cancel_001',
            'plan' => 'business',
            'status' => 'active',
            'max_users' => 999999,
            'max_invoices_month' => 999999,
            'max_ai_queries_month' => 999999,
        ]);

        $payload = json_encode([
            'id' => 'evt_sub_deleted_001',
            'object' => 'event',
            'type' => 'customer.subscription.deleted',
            'data' => [
                'object' => [
                    'id' => 'sub_live_cancel_001',
                    'object' => 'subscription',
                ],
            ],
        ], JSON_THROW_ON_ERROR);

        $timestamp = time();
        $signature = hash_hmac('sha256', "{$timestamp}.{$payload}", $webhookSecret);

        $response = $this->call(
            'POST',
            '/api/v5/billing/stripe-webhook',
            [],
            [],
            [],
            [
                'CONTENT_TYPE' => 'application/json',
                'HTTP_STRIPE_SIGNATURE' => "t={$timestamp},v1={$signature}",
            ],
            $payload
        );

        $response->assertStatus(200)
            ->assertJsonPath('status', 'success');

        $subscription->refresh();
        $this->assertSame('inactive', $subscription->status);
        $this->assertSame('starter', $subscription->plan);
        $this->assertSame(1, (int) $subscription->max_users);
        $this->assertSame(50, (int) $subscription->max_invoices_month);
    }

    #[Test]
    public function save_payment_method_valida_payload_y_maneja_stripe_no_configurado(): void
    {
        config()->set('services.stripe.secret', '');

        // Sin payment_method_id → 422
        $this->authenticatedJson('POST', '/api/v5/tenant/payment-methods', [], $this->admin)
            ->assertStatus(422)
            ->assertJsonValidationErrors(['payment_method_id']);

        // Con payment_method_id válido pero Stripe sin configurar → 503
        $this->authenticatedJson('POST', '/api/v5/tenant/payment-methods', [
            'payment_method_id' => 'pm_card_visa',
        ], $this->admin)->assertStatus(503);

        // GET /api/v5/tenant/billing retorna perfil y suscripción real del tenant
        $this->authenticatedJson('GET', '/api/v5/tenant/billing', [], $this->admin)
            ->assertStatus(200)
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('user.empresa_id', $this->empresa->id);
    }
}
