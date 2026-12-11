<?php

declare(strict_types=1);

namespace Tests\Feature\Security;

use App\Models\Rol;
use App\Models\RolUsuario;
use App\Models\Usuario;
use Database\Seeders\MasterDataSeeder;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class RbacPrivilegeEscalationTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function tenant_administrador_recibe_403_al_intentar_mutar_permisos_roles_globales_o_escalar_a_super_admin(): void
    {
        $this->seed(MasterDataSeeder::class);

        $empresaA = $this->createEmpresa(['nombre' => 'Tenant A']);
        $empresaB = $this->createEmpresa(['nombre' => 'Tenant B']);

        $rolAdmin = Rol::where('nombre', 'Administrador')->firstOrFail();
        $rolSuperAdmin = Rol::where('nombre', 'Super Administrador')->firstOrFail();
        $rolVendedor = Rol::where('nombre', 'Vendedor')->firstOrFail();

        $adminA = Usuario::factory()->create(['empresa_id' => $empresaA->id]);
        $adminA->assignRoles([$rolAdmin->id]);

        $targetA = Usuario::factory()->create(['empresa_id' => $empresaA->id]);
        $targetB = Usuario::factory()->create(['empresa_id' => $empresaB->id]);

        // 1. Administrador de tenant NO tiene ningún permiso PLATFORM_ONLY_PERMISSIONS
        foreach (RolesSeeder::PLATFORM_ONLY_PERMISSIONS as $slug) {
            $this->assertFalse(
                $adminA->hasPermission($slug),
                "El rol Administrador de tenant NO debe tener el permiso de plataforma '{$slug}'."
            );
        }

        // 2. POST /api/permisos -> 403
        $resPermiso = $this->authenticatedJson('POST', '/api/permisos', [
            'nombre' => 'Permiso Malicioso',
            'slug' => 'malicioso-global',
            'modulo' => 'Seguridad',
        ], $adminA);
        $resPermiso->assertStatus(403);

        // 3. PUT /api/roles/{id} -> 403
        $resRol = $this->authenticatedJson('PUT', "/api/roles/{$rolVendedor->id}", [
            'nombre' => 'Vendedor Alterado',
        ], $adminA);
        $resRol->assertStatus(403);

        // 4. POST /api/usuarios/{targetA}/roles asignando Super Administrador -> 403
        $resEscalate = $this->authenticatedJson('POST', "/api/usuarios/{$targetA->id}/roles", [
            'usuario_id' => $targetA->id,
            'rol_id' => $rolSuperAdmin->id,
        ], $adminA);
        $resEscalate->assertStatus(403);
        $this->assertFalse($targetA->fresh()->hasRole('Super Administrador'));

        // 5. POST /api/usuarios/{targetB}/roles sobre usuario de Tenant B -> 403
        $resCrossTenant = $this->authenticatedJson('POST', "/api/usuarios/{$targetB->id}/roles", [
            'usuario_id' => $targetB->id,
            'rol_id' => $rolVendedor->id,
        ], $adminA);
        $resCrossTenant->assertStatus(403);
        $this->assertFalse($targetB->fresh()->hasRole('Vendedor'));
    }

    #[Test]
    public function revocar_rol_invalida_cache_de_permisos_inmediatamente_en_el_siguiente_request(): void
    {
        $this->seed(MasterDataSeeder::class);

        $empresa = $this->createEmpresa(['nombre' => 'Tenant Cache Test']);
        $rolAdmin = Rol::where('nombre', 'Administrador')->firstOrFail();

        $actorAdmin = Usuario::factory()->create(['empresa_id' => $empresa->id]);
        $actorAdmin->assignRoles([$rolAdmin->id]);

        $usuarioObjetivo = Usuario::factory()->create(['empresa_id' => $empresa->id]);
        $usuarioObjetivo->assignRoles([$rolAdmin->id]);

        // Pre-calentar caché de permisos de $usuarioObjetivo mediante request real
        $before = $this->authenticatedJson('GET', '/api/productos', [], $usuarioObjetivo);
        $before->assertOk();
        $this->assertTrue($usuarioObjetivo->hasPermission('ver-productos'));

        // Revocar el rol del usuario objetivo vía API (DELETE /api/usuarios/{usuario}/roles/{rol})
        $revoke = $this->authenticatedJson(
            'DELETE',
            "/api/usuarios/{$usuarioObjetivo->id}/roles/{$rolAdmin->id}",
            [],
            $actorAdmin
        );
        $revoke->assertOk();

        // El siguiente request inmediato DEBE ser denegado (403) sin esperar expiración de caché (3600s)
        $after = $this->authenticatedJson('GET', '/api/productos', [], $usuarioObjetivo);
        $after->assertStatus(403);
        $this->assertFalse($usuarioObjetivo->fresh()->hasPermission('ver-productos'));
    }
}
