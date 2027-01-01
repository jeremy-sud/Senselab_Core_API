<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Rol;
use App\Models\Subscription;
use App\Models\Usuario;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class TenantSettingsEndpointsTest extends TestCase
{
    use RefreshDatabase;

    private function createAdminWithPermissions(?int $empresaId = null): Usuario
    {
        $this->seedRoles();
        $this->seedPermisos();
        $role = Rol::where('nombre', 'Administrador')->first();
        if ($role) {
            $this->assignAllPermissionsToRole($role);
        }

        $overrides = $empresaId !== null ? ['empresa_id' => $empresaId] : [];

        return $this->createUsuario($overrides, ['Administrador']);
    }

    #[Test]
    public function user_preferences_require_authentication_and_persist_per_user(): void
    {
        $this->getJson('/api/v5/user/preferences')->assertStatus(401);
        $this->postJson('/api/v5/user/preferences', ['newsletter' => true])->assertStatus(401);

        $userA = $this->createAdminWithPermissions();
        $empresaB = $this->createEmpresa(['nombre' => 'Empresa Pref B S.A.', 'email' => 'pref-b@test.com']);
        $userB = $this->createUsuario(['empresa_id' => $empresaB->id]);

        // Valor por defecto en falso
        $this->authenticatedJson('GET', '/api/v5/user/preferences', [], $userA)
            ->assertStatus(200)
            ->assertExactJson([
                'newsletter' => false,
                'subscribe_newsletter' => false,
            ]);

        // Validación cuando no se envía ningún campo
        $this->authenticatedJson('POST', '/api/v5/user/preferences', [], $userA)
            ->assertStatus(422);

        // Actualización vía campo `newsletter` (UserSettingsModal.jsx)
        $this->authenticatedJson('POST', '/api/v5/user/preferences', ['newsletter' => true], $userA)
            ->assertStatus(200)
            ->assertExactJson([
                'newsletter' => true,
                'subscribe_newsletter' => true,
            ]);

        // Verificación de persistencia real
        $this->authenticatedJson('GET', '/api/v5/user/preferences', [], $userA)
            ->assertStatus(200)
            ->assertJsonPath('newsletter', true)
            ->assertJsonPath('subscribe_newsletter', true);

        // Aislamiento: User B sigue en false
        Auth::forgetGuards();
        $this->authenticatedJson('GET', '/api/v5/user/preferences', [], $userB)
            ->assertStatus(200)
            ->assertJsonPath('newsletter', false);

        // Actualización vía campo alternativo `subscribe_newsletter` (API_PRODUCTION_SPEC.md)
        Auth::forgetGuards();
        $this->authenticatedJson('POST', '/api/v5/user/preferences', ['subscribe_newsletter' => false], $userA)
            ->assertStatus(200)
            ->assertExactJson([
                'newsletter' => false,
                'subscribe_newsletter' => false,
            ]);
    }

    #[Test]
    public function billing_card_persists_pci_safe_metadata_and_enforces_tenant_isolation(): void
    {
        $this->getJson('/api/v5/billing/card')->assertStatus(401);

        $adminA = $this->createAdminWithPermissions();
        $empresaB = $this->createEmpresa(['nombre' => 'Empresa Card B S.A.', 'email' => 'card-b@test.com']);
        $adminB = $this->createUsuario(['empresa_id' => $empresaB->id], ['Administrador']);

        // Sin tarjeta vinculada devuelve literal JSON `null` (compatible con `cardDetails ? ...`)
        $emptyResponse = $this->authenticatedJson('GET', '/api/v5/billing/card', [], $adminA);
        $emptyResponse->assertStatus(200);
        $this->assertSame('null', $emptyResponse->getContent());

        // PCI-DSS: rechaza cualquier envío de PAN o CVC en claro
        $this->authenticatedJson('POST', '/api/v5/billing/card', [
            'brand' => 'visa',
            'last4' => '4242',
            'expDate' => '12/29',
            'holder' => 'Carlos Mendoza',
            'number' => '4242424242424242',
            'cvc' => '123',
        ], $adminA)
            ->assertStatus(422)
            ->assertJsonValidationErrors(['number', 'cvc']);

        // Guardar metadatos seguros de tarjeta
        $this->authenticatedJson('POST', '/api/v5/billing/card', [
            'brand' => 'VISA',
            'last4' => '4242',
            'expDate' => '12/29',
            'holder' => 'Carlos Mendoza',
        ], $adminA)
            ->assertStatus(200)
            ->assertExactJson([
                'has_card' => true,
                'brand' => 'visa',
                'last4' => '4242',
                'expDate' => '12/29',
                'exp_month' => '12',
                'exp_year' => '2029',
                'holder' => 'Carlos Mendoza',
            ]);

        // Reemplazo idempotente (upsert) para el mismo inquilino
        $this->authenticatedJson('POST', '/api/v5/billing/card', [
            'brand' => 'mastercard',
            'last4' => '8888',
            'expDate' => '05/30',
            'holder' => 'Ana Solís',
        ], $adminA)
            ->assertStatus(200)
            ->assertJsonPath('brand', 'mastercard')
            ->assertJsonPath('last4', '8888')
            ->assertJsonPath('expDate', '05/30');

        // Aislamiento multi-tenant: Empresa B no ve la tarjeta de Empresa A
        Auth::forgetGuards();
        $otherTenantResponse = $this->authenticatedJson('GET', '/api/v5/billing/card', [], $adminB);
        $otherTenantResponse->assertStatus(200);
        $this->assertSame('null', $otherTenantResponse->getContent());

        // Empresa B intenta eliminar → no afecta la tarjeta de Empresa A
        $this->authenticatedJson('DELETE', '/api/v5/billing/card', [], $adminB)
            ->assertStatus(200)
            ->assertJsonPath('removed', false);

        Auth::forgetGuards();
        $this->authenticatedJson('GET', '/api/v5/billing/card', [], $adminA)
            ->assertStatus(200)
            ->assertJsonPath('last4', '8888');

        // Empresa A elimina su tarjeta → vuelve a `null`
        $this->authenticatedJson('DELETE', '/api/v5/billing/card', [], $adminA)
            ->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonPath('removed', true);

        $afterDelete = $this->authenticatedJson('GET', '/api/v5/billing/card', [], $adminA);
        $afterDelete->assertStatus(200);
        $this->assertSame('null', $afterDelete->getContent());
    }

    #[Test]
    public function tenant_api_keys_support_scopes_and_optional_environment_for_web_modal(): void
    {
        $admin = $this->createAdminWithPermissions();

        // Con suscripción business activa, omitir `environment` deriva `live`
        Subscription::createForTenant($admin->empresa_id, [
            'tenant_id' => 'sl_tenant_' . str_pad((string) $admin->empresa_id, 6, '0', STR_PAD_LEFT),
            'usuario_id' => $admin->id,
            'plan' => 'business',
            'status' => 'active',
            'max_users' => 999999,
            'max_invoices_month' => 999999,
            'max_ai_queries_month' => 999999,
            'current_period_end' => now()->addYear(),
        ]);

        // Payload estilo UserSettingsModal.jsx (sin `environment`, con `scopes`)
        $created = $this->authenticatedJson('POST', '/api/v5/tenant/api-keys', [
            'name' => 'Integración Web Modal',
            'scopes' => ['invoices:read', 'audit:read'],
        ], $admin);

        $created->assertStatus(201)
            ->assertJsonPath('name', 'Integración Web Modal')
            ->assertJsonPath('environment', 'live')
            ->assertJsonPath('scopes', ['invoices:read', 'audit:read'])
            ->assertJsonStructure([
                'id',
                'name',
                'prefix',
                'token',
                'masked_key',
                'environment',
                'scopes',
                'created_at',
                'createdAt',
                'lastUsed',
            ]);

        // Retrocompatibilidad: payload estilo Portal/ERP (con `environment`, sin `scopes`)
        $portalKey = $this->authenticatedJson('POST', '/api/v5/tenant/api-keys', [
            'name' => 'Portal Sandbox Key',
            'environment' => 'sandbox',
        ], $admin);

        $portalKey->assertStatus(201)
            ->assertJsonPath('environment', 'sandbox')
            ->assertJsonPath('scopes', ['invoices:read', 'invoices:write']);

        // Listado devuelve `scopes` en cada llave (evita crash `key.scopes.map(...)`)
        $list = $this->authenticatedJson('GET', '/api/v5/tenant/api-keys', [], $admin);
        $list->assertStatus(200)->assertJsonCount(2);

        $items = $list->json();
        $this->assertIsArray($items);
        foreach ($items as $item) {
            $this->assertIsArray($item['scopes'] ?? null);
            $this->assertNotEmpty($item['scopes']);
            $this->assertNotEmpty($item['createdAt'] ?? null);
            $this->assertNotEmpty($item['masked_key'] ?? null);
        }
    }

    #[Test]
    public function cors_advanced_middleware_recognizes_subdomain_patterns_without_false_block_warning(): void
    {
        $testHandler = new \Monolog\Handler\TestHandler();
        $corsLogger = Log::channel('cors');
        if (method_exists($corsLogger, 'getLogger')) {
            $monolog = $corsLogger->getLogger();
            if ($monolog instanceof \Monolog\Logger) {
                $monolog->pushHandler($testHandler);
            }
        }

        $this->withHeader('Origin', 'https://blog.scisenselab.com')
            ->getJson('/api/health/live')
            ->assertStatus(200);

        $this->assertFalse(
            $testHandler->hasWarningThatContains('Blocked CORS Request'),
            'Subdominios *.scisenselab.com no deben disparar Blocked CORS Request.'
        );

        $this->withHeader('Origin', 'https://malicious-origin.example')
            ->getJson('/api/health/live')
            ->assertStatus(200);

        $this->assertTrue(
            $testHandler->hasWarningThatContains('Blocked CORS Request'),
            'Orígenes externos no autorizados deben seguir registrando Blocked CORS Request.'
        );
    }
}
