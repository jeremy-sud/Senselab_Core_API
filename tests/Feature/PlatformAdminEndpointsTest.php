<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Rol;
use App\Models\Subscription;
use App\Models\Usuario;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class PlatformAdminEndpointsTest extends TestCase
{
    use RefreshDatabase;

    private function createSuperAdmin(): Usuario
    {
        $this->seedRoles();
        $this->seedPermisos();

        $superRole = Rol::where('nombre', 'Super Administrador')->first();
        if ($superRole) {
            $this->assignAllPermissionsToRole($superRole);
        }

        return $this->createUsuario([], ['Super Administrador']);
    }

    private function createTenantAdmin(int $empresaId): Usuario
    {
        $adminRole = Rol::where('nombre', 'Administrador')->first();
        if ($adminRole) {
            $this->assignAllPermissionsToRole($adminRole);
        }

        return $this->createUsuario(['empresa_id' => $empresaId], ['Administrador']);
    }

    #[Test]
    public function platform_endpoints_reject_unauthenticated_and_non_super_admin_users(): void
    {
        $this->getJson('/api/v5/platform/users')->assertStatus(401);
        $this->getJson('/api/v5/platform/activity')->assertStatus(401);
        $this->postJson('/api/v5/platform/users/sl_tenant_000001/override', [
            'plan' => 'pro',
            'plan_status' => 'active',
        ])->assertStatus(401);

        $this->seedRoles();
        $this->seedPermisos();

        $empresaCliente = $this->createEmpresa(['nombre' => 'Cliente Normal S.A.', 'email' => 'cliente-normal@test.com']);
        $tenantAdmin = $this->createTenantAdmin($empresaCliente->id);

        // Incluso un Administrador de tenant con todos los permisos recibe 403 en consola global
        $this->authenticatedJson('GET', '/api/v5/platform/users', [], $tenantAdmin)->assertStatus(403);
        $this->authenticatedJson('GET', '/api/v5/platform/activity', [], $tenantAdmin)->assertStatus(403);
        $this->authenticatedJson('POST', '/api/v5/platform/users/sl_tenant_000001/override', [
            'plan' => 'pro',
            'plan_status' => 'active',
        ], $tenantAdmin)->assertStatus(403);
    }

    #[Test]
    public function super_admin_can_list_users_activity_and_override_client_tenant_plan(): void
    {
        $superAdmin = $this->createSuperAdmin();
        $clienteEmpresa = $this->createEmpresa(['nombre' => 'Pyme Cliente S.A.', 'email' => 'pyme@cliente.cr']);
        $clienteUser = $this->createTenantAdmin($clienteEmpresa->id);
        $clienteTenantId = 'sl_tenant_' . str_pad((string) $clienteEmpresa->id, 6, '0', STR_PAD_LEFT);
        $founderTenantId = 'sl_tenant_' . str_pad((string) $superAdmin->empresa_id, 6, '0', STR_PAD_LEFT);

        AuditLog::createForTenant($clienteEmpresa->id, [
            'user_id' => $clienteUser->id,
            'user_email' => $clienteUser->email,
            'user_name' => $clienteUser->nombre,
            'auditable_type' => Usuario::class,
            'auditable_id' => $clienteUser->id,
            'action' => 'created',
            'ip_address' => '200.91.10.20',
            'change_reason' => 'Alta inicial de cliente Pyme',
            'created_at' => now(),
        ]);

        // 1. Listar directorio global
        $usersRes = $this->authenticatedJson('GET', '/api/v5/platform/users', [], $superAdmin);
        $usersRes->assertStatus(200)
            ->assertJsonFragment([
                'email' => $superAdmin->email,
                'is_founder' => true,
            ])
            ->assertJsonFragment([
                'email' => $clienteUser->email,
                'tenant_id' => $clienteTenantId,
                'is_founder' => false,
            ]);

        // 2. Listar bitácora global
        $activityRes = $this->authenticatedJson('GET', '/api/v5/platform/activity', [], $superAdmin);
        $activityRes->assertStatus(200)
            ->assertJsonFragment([
                'type' => 'created',
                'desc' => 'Alta inicial de cliente Pyme',
            ]);

        // 3. No se permite suspender un inquilino con Super Administrador
        $this->authenticatedJson('POST', "/api/v5/platform/users/{$founderTenantId}/override", [
            'plan' => 'enterprise',
            'plan_status' => 'suspended',
        ], $superAdmin)
            ->assertStatus(422)
            ->assertJsonValidationErrors(['plan_status']);

        // 4. Override real sobre inquilino cliente (plan pro + suspendido)
        $overrideRes = $this->authenticatedJson('POST', "/api/v5/platform/users/{$clienteTenantId}/override", [
            'plan' => 'pro',
            'plan_status' => 'suspended',
        ], $superAdmin);

        $overrideRes->assertStatus(200)
            ->assertJsonFragment([
                'tenant_id' => $clienteTenantId,
                'plan' => 'pro',
                'plan_status' => 'suspended',
            ]);

        $this->assertFalse((bool) $clienteEmpresa->fresh()?->activo);

        /** @var Subscription|null $sub */
        $sub = Subscription::withoutGlobalScopes()->where('empresa_id', $clienteEmpresa->id)->first();
        $this->assertNotNull($sub);
        $this->assertSame('pro', $sub->plan);
        $this->assertSame('suspended', $sub->status);
        $this->assertSame(250, (int) $sub->max_invoices_month);

        // 5. Reactivar inquilino y verificar registro en auditoría
        $this->authenticatedJson('POST', "/api/v5/platform/users/{$clienteTenantId}/override", [
            'plan' => 'business',
            'plan_status' => 'active',
        ], $superAdmin)
            ->assertStatus(200)
            ->assertJsonFragment([
                'tenant_id' => $clienteTenantId,
                'plan' => 'business',
                'plan_status' => 'active',
            ]);

        $this->assertTrue((bool) $clienteEmpresa->fresh()?->activo);
        $this->assertDatabaseHas('audit_logs', [
            'empresa_id' => $clienteEmpresa->id,
            'action' => 'manual_override',
        ]);

        // Confirmar que ningún guard quedó contaminado
        Auth::forgetGuards();
    }
}
