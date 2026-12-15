<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Rol;
use App\Models\SesionUsuario;
use App\Models\Subscription;
use App\Models\TenantDomain;
use App\Models\Usuario;
use App\Models\Webhook;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class CoreHardeningAndPortalTest extends TestCase
{
    use RefreshDatabase;

    private function createAdminWithPermissions(): Usuario
    {
        $this->seedRoles();
        $this->seedPermisos();
        $role = Rol::where('nombre', 'Administrador')->first();
        if ($role) {
            $this->assignAllPermissionsToRole($role);
        }

        return $this->createUsuario([], ['Administrador']);
    }

    #[Test]
    public function metrics_endpoint_rejects_external_public_ip_without_token(): void
    {
        config()->set('trustedproxy.metrics_bearer_token', 'secret-prom-token');
        config()->set('trustedproxy.metrics_allowed_ips', ['127.0.0.1', '::1']);

        $response = $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.90'])
            ->getJson('/api/metrics');

        $response->assertStatus(403);
    }

    #[Test]
    public function metrics_endpoint_allows_valid_bearer_token_from_external_ip(): void
    {
        config()->set('trustedproxy.metrics_bearer_token', 'secret-prom-token');
        config()->set('trustedproxy.metrics_allowed_ips', ['127.0.0.1']);

        $response = $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.90'])
            ->withHeader('Authorization', 'Bearer secret-prom-token')
            ->getJson('/api/metrics/health');

        $response->assertStatus(200)
            ->assertJsonPath('healthy', true);
    }

    #[Test]
    public function tenant_plan_limits_cannot_be_bypassed_with_forged_tenant_header(): void
    {
        $this->seedRoles();
        $this->seedPermisos();

        // Empresa ID 1 (Enterprise)
        $empresa1 = $this->createEmpresa(['nombre' => 'Central HQ', 'email' => 'hq@scisenselab.com']);
        Subscription::createWithTenant([
            'tenant_id' => 'sl_tenant_' . str_pad((string) $empresa1->id, 6, '0', STR_PAD_LEFT),
            'empresa_id' => $empresa1->id,
            'plan' => 'enterprise',
            'status' => 'active',
            'max_users' => 999999,
            'max_invoices_month' => 999999,
            'max_ai_queries_month' => 999999,
            'current_period_end' => now()->addYear(),
        ]);

        // Empresa 2 (Starter con límite 1 usuario activo)
        $empresa2 = $this->createEmpresa(['nombre' => 'Cliente Starter S.A.', 'email' => 'starter@cliente.com']);
        $role = Rol::where('nombre', 'Administrador')->first();
        if ($role) {
            $this->assignAllPermissionsToRole($role);
        }
        $usuarioStarter = $this->createUsuario(['empresa_id' => $empresa2->id], ['Administrador']);

        $response = $this->withHeader('X-Senselab-Tenant-Id', 'sl_tenant_' . str_pad((string) $empresa1->id, 6, '0', STR_PAD_LEFT))
            ->authenticatedJson('POST', '/api/usuarios', [
                'nombre' => 'Usuario',
                'apellidos' => 'Extra',
                'email' => 'extra-bypass@cliente.com',
                'password' => 'Password123!',
                'password_confirmation' => 'Password123!',
                'empresa_id' => $empresa2->id,
                'activo' => true,
            ], $usuarioStarter);

        $response->assertStatus(402)
            ->assertJsonPath('error_code', 'PLAN_LIMIT_USERS_EXCEEDED');
    }

    #[Test]
    public function api_key_middleware_authenticates_valid_key_and_rejects_revoked_key(): void
    {
        $admin = $this->createAdminWithPermissions();

        $createResponse = $this->authenticatedJson('POST', '/api/v5/tenant/api-keys', [
            'name' => 'Integración ERP B2B',
            'environment' => 'live',
        ], $admin);

        $createResponse->assertStatus(201);
        $rawToken = (string) $createResponse->json('token');
        $keyId = (string) $createResponse->json('id');

        // Sin llave → 401
        $this->getJson('/api/v5/api-keys/verify')->assertStatus(401);

        // Con X-API-Key válida → 200 y tenant aislado
        $verifyResponse = $this->withHeader('X-API-Key', $rawToken)
            ->getJson('/api/v5/api-keys/verify');

        $verifyResponse->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.empresa_id', $admin->empresa_id)
            ->assertJsonPath('data.environment', 'live');

        $this->assertNotNull($verifyResponse->json('data.last_used_at'));

        // Revocar llave y confirmar rechazo inmediato
        $this->authenticatedJson('POST', "/api/v5/tenant/api-keys/{$keyId}/revoke", [], $admin)
            ->assertStatus(200);

        $this->withHeader('X-API-Key', $rawToken)
            ->getJson('/api/v5/api-keys/verify')
            ->assertStatus(401);
    }

    #[Test]
    public function portal_webhooks_persist_real_records_and_enforce_tenant_isolation(): void
    {
        $userA = $this->createAdminWithPermissions();
        $empresaB = $this->createEmpresa(['nombre' => 'Empresa Aislada B S.A.', 'email' => 'empresa-b@test.com']);
        $userB = $this->createUsuario(['empresa_id' => $empresaB->id], ['Administrador']);

        $created = $this->authenticatedJson('POST', '/api/v5/tenant/webhooks', [
            'name' => 'Hook Real A',
            'url' => 'https://example.com/events',
            'events' => ['venta.creada', 'pago.recibido'],
        ], $userA);

        $created->assertStatus(201);
        $webhookId = (string) $created->json('id');
        $this->assertStringStartsWith('whsec_', (string) $created->json('secret'));

        $this->assertDatabaseHas('webhooks', [
            'id' => (int) $webhookId,
            'empresa_id' => $userA->empresa_id,
            'url' => 'https://example.com/events',
            'eliminado' => false,
        ]);

        // Tenant A lo lista; Tenant B NO lo ve
        $this->authenticatedJson('GET', '/api/v5/tenant/webhooks', [], $userA)
            ->assertStatus(200)
            ->assertJsonCount(1)
            ->assertJsonFragment(['url' => 'https://example.com/events']);

        \Illuminate\Support\Facades\Auth::forgetGuards();
        $this->authenticatedJson('GET', '/api/v5/tenant/webhooks', [], $userB)
            ->assertStatus(200)
            ->assertJsonCount(0);

        // Actualizar y eliminar (volviendo a Tenant A)
        \Illuminate\Support\Facades\Auth::forgetGuards();
        $this->authenticatedJson('PUT', "/api/v5/tenant/webhooks/{$webhookId}", [
            'active' => false,
        ], $userA)->assertStatus(200)->assertJsonPath('data.active', false);

        $this->authenticatedJson('DELETE', "/api/v5/tenant/webhooks/{$webhookId}", [], $userA)
            ->assertStatus(200);

        $this->assertDatabaseHas('webhooks', [
            'id' => (int) $webhookId,
            'eliminado' => true,
        ]);
    }

    #[Test]
    public function portal_sessions_and_security_logs_return_real_tenant_data(): void
    {
        $userA = $this->createAdminWithPermissions();
        $empresaB = $this->createEmpresa(['nombre' => 'Empresa Logs B S.A.', 'email' => 'logs-b@test.com']);
        $userB = $this->createUsuario(['empresa_id' => $empresaB->id]);

        $token = $userA->createToken('Laptop QA');
        SesionUsuario::create([
            'usuario_id' => $userA->id,
            'token_hash' => hash('sha256', 'session-token-a'),
            'ip_address' => '200.91.10.5',
            'user_agent' => 'Mozilla/5.0 Chrome/120 Linux',
            'ultimo_acceso' => now(),
            'activo' => true,
        ]);

        $sessionsRes = $this->authenticatedJson('GET', '/api/v5/tenant/sessions', [], $userA);
        $sessionsRes->assertStatus(200);
        $this->assertGreaterThanOrEqual(2, count($sessionsRes->json()));

        // Revocar token Sanctum real
        $this->authenticatedJson('POST', "/api/v5/tenant/sessions/token_{$token->accessToken->id}/revoke", [], $userA)
            ->assertStatus(200);
        $this->assertDatabaseMissing('personal_access_tokens', ['id' => $token->accessToken->id]);

        // Security logs aislados por empresa
        AuditLog::create([
            'user_id' => $userA->id,
            'user_email' => $userA->email,
            'user_name' => $userA->nombre,
            'auditable_type' => Usuario::class,
            'auditable_id' => $userA->id,
            'action' => 'created',
            'ip_address' => '200.91.10.5',
            'request_method' => 'POST',
            'request_path' => '/api/usuarios',
            'created_at' => now(),
        ]);
        AuditLog::create([
            'user_id' => $userB->id,
            'user_email' => $userB->email,
            'user_name' => $userB->nombre,
            'auditable_type' => Usuario::class,
            'auditable_id' => $userB->id,
            'action' => 'deleted',
            'ip_address' => '190.10.10.10',
            'request_method' => 'DELETE',
            'request_path' => '/api/secret-other-tenant',
            'created_at' => now(),
        ]);

        $logsRes = $this->authenticatedJson('GET', '/api/v5/tenant/security-logs', [], $userA);
        $logsRes->assertStatus(200)
            ->assertJsonFragment(['path' => '/api/usuarios', 'event' => 'created'])
            ->assertJsonMissing(['path' => '/api/secret-other-tenant']);
    }

    #[Test]
    public function tenant_domains_and_caddy_on_demand_tls_ask_work_end_to_end(): void
    {
        $admin = $this->createAdminWithPermissions();

        $createRes = $this->authenticatedJson('POST', '/api/v5/tenant/domains', [
            'domain' => 'erp.cliente-real.com',
        ], $admin);

        $createRes->assertStatus(201)
            ->assertJsonPath('domain', 'erp.cliente-real.com')
            ->assertJsonPath('status', 'pending');

        $domainId = (int) $createRes->json('id');

        // Sin CADDY_ASK_TOKEN configurado → fail-closed 503
        config()->set('trustedproxy.caddy_ask_token', null);
        $this->get('/api/internal/caddy/ask?domain=erp.cliente-real.com')
            ->assertStatus(503);

        // Configurar token obligatorio
        config()->set('trustedproxy.caddy_ask_token', 'test-caddy-ask-secret');

        // Sin token en petición → 403
        $this->get('/api/internal/caddy/ask?domain=erp.cliente-real.com')
            ->assertStatus(403);

        // Dominio pendiente con token válido → Caddy ask devuelve 403
        $this->withHeader('X-Caddy-Ask-Token', 'test-caddy-ask-secret')
            ->get('/api/internal/caddy/ask?domain=erp.cliente-real.com')
            ->assertStatus(403);

        // Marcar dominio como verificado → Caddy ask devuelve 200 (vía cabecera o query token de Caddy)
        TenantDomain::withoutGlobalScopes()
            ->where('id', $domainId)
            ->update(['status' => 'verified', 'ssl_enabled' => true, 'verified_at' => now()]);

        $this->withHeader('X-Caddy-Ask-Token', 'test-caddy-ask-secret')
            ->get('/api/internal/caddy/ask?domain=erp.cliente-real.com')
            ->assertStatus(200);

        $this->get('/api/internal/caddy/ask?token=test-caddy-ask-secret&domain=erp.cliente-real.com')
            ->assertStatus(200);

        // IP externa no autorizada (aun con token válido) → Caddy ask devuelve 403
        $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.55'])
            ->withHeader('X-Caddy-Ask-Token', 'test-caddy-ask-secret')
            ->get('/api/internal/caddy/ask?domain=erp.cliente-real.com')
            ->assertStatus(403);

        // Eliminar dominio
        $this->authenticatedJson('DELETE', "/api/v5/tenant/domains/{$domainId}", [], $admin)
            ->assertStatus(200);
    }

    #[Test]
    public function payment_methods_never_return_mock_visa_when_stripe_not_configured(): void
    {
        $admin = $this->createAdminWithPermissions();

        $response = $this->authenticatedJson('GET', '/api/v5/tenant/payment-methods', [], $admin);

        $response->assertStatus(200)
            ->assertExactJson([]);
    }
}
