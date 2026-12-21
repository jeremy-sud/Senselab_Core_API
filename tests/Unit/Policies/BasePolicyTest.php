<?php

declare(strict_types=1);

namespace Tests\Unit\Policies;

use App\Models\Empresa;
use App\Models\Producto;
use App\Models\RegimenTributario;
use App\Models\Usuario;
use App\Policies\BasePolicy;
use Illuminate\Database\Eloquent\Model;
use Mockery;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class BasePolicyTest extends TestCase
{
    private BasePolicy $policy;

    protected function setUp(): void
    {
        parent::setUp();

        $this->policy = new class () extends BasePolicy {
            protected string $permission = 'productos';
        };
    }

    private function mockUser(
        ?int $empresaId,
        array $permissions = [],
        array $roles = []
    ): Usuario {
        /** @var Usuario&Mockery\MockInterface $user */
        $user = Mockery::mock(Usuario::class)->makePartial();
        $user->setRawAttributes(['id' => 1, 'empresa_id' => $empresaId]);

        $user->shouldReceive('hasPermission')
            ->andReturnUsing(static fn (string $slug): bool => in_array($slug, $permissions, true));

        $user->shouldReceive('hasAnyRole')
            ->andReturnUsing(static fn (array $required): bool => array_intersect($roles, $required) !== []);

        return $user;
    }

    private function makeTenantModel(?int $empresaId): Model
    {
        $producto = new Producto();
        $producto->setRawAttributes(['id' => 10, 'empresa_id' => $empresaId]);

        return $producto;
    }

    #[Test]
    public function view_any_and_create_check_exact_permission_slug(): void
    {
        $viewer = $this->mockUser(1, ['ver-productos']);
        $creator = $this->mockUser(1, ['crear-productos']);
        $empty = $this->mockUser(1, []);

        $this->assertTrue($this->policy->viewAny($viewer));
        $this->assertFalse($this->policy->create($viewer));

        $this->assertTrue($this->policy->create($creator));
        $this->assertFalse($this->policy->viewAny($creator));

        $this->assertFalse($this->policy->viewAny($empty));
        $this->assertFalse($this->policy->create($empty));
    }

    #[Test]
    public function view_update_delete_restore_enforce_both_ownership_and_permission(): void
    {
        $modelTenant1 = $this->makeTenantModel(1);
        $modelTenant2 = $this->makeTenantModel(2);

        $fullUser = $this->mockUser(1, ['ver-productos', 'editar-productos', 'eliminar-productos']);
        $noPermsUser = $this->mockUser(1, []);

        // Same tenant + permission -> allowed
        $this->assertTrue($this->policy->view($fullUser, $modelTenant1));
        $this->assertTrue($this->policy->update($fullUser, $modelTenant1));
        $this->assertTrue($this->policy->delete($fullUser, $modelTenant1));
        $this->assertTrue($this->policy->restore($fullUser, $modelTenant1));

        // Cross-tenant even WITH permission -> denied
        $this->assertFalse($this->policy->view($fullUser, $modelTenant2));
        $this->assertFalse($this->policy->update($fullUser, $modelTenant2));
        $this->assertFalse($this->policy->delete($fullUser, $modelTenant2));
        $this->assertFalse($this->policy->restore($fullUser, $modelTenant2));

        // Same tenant WITHOUT permission -> denied
        $this->assertFalse($this->policy->view($noPermsUser, $modelTenant1));
        $this->assertFalse($this->policy->update($noPermsUser, $modelTenant1));
        $this->assertFalse($this->policy->delete($noPermsUser, $modelTenant1));
        $this->assertFalse($this->policy->restore($noPermsUser, $modelTenant1));
    }

    #[Test]
    public function owns_resource_denies_null_empresa_id_on_either_side(): void
    {
        $modelNullTenant = $this->makeTenantModel(null);
        $modelTenant1 = $this->makeTenantModel(1);

        $userWithTenant = $this->mockUser(1, ['ver-productos']);
        $userZeroTenant = $this->mockUser(0, ['ver-productos']);
        $userNullTenant = $this->mockUser(null, ['ver-productos']);

        $this->assertFalse($this->policy->view($userWithTenant, $modelNullTenant));
        $this->assertFalse($this->policy->view($userZeroTenant, $modelNullTenant));
        $this->assertFalse($this->policy->view($userNullTenant, $modelTenant1));
        $this->assertFalse($this->policy->view($userNullTenant, $modelNullTenant));

        // String vs int empresa_id coercion safety (SEC-21)
        $modelStringTenant = new class () extends Model {};
        $modelStringTenant->setRawAttributes(['empresa_id' => '1']);
        $this->assertTrue($this->policy->view($userWithTenant, $modelStringTenant));

        $userStringTenant = \Mockery::mock(Usuario::class)->makePartial();
        $userStringTenant->setRawAttributes(['empresa_id' => '1']);
        $userStringTenant->shouldReceive('hasPermission')->andReturn(true);
        $this->assertTrue($this->policy->view($userStringTenant, $modelTenant1));

        $empresaStringId = new Empresa();
        $empresaStringId->setRawAttributes(['id' => '1']);
        $this->assertTrue($this->policy->view($userWithTenant, $empresaStringId));

        $empresaIntId = new Empresa();
        $empresaIntId->setRawAttributes(['id' => 1]);
        $this->assertTrue($this->policy->view($userStringTenant, $empresaIntId));
    }

    #[Test]
    public function owns_resource_handles_empresa_model_and_global_catalogs(): void
    {
        $ownEmpresa = new Empresa();
        $ownEmpresa->setRawAttributes(['id' => '5']);

        $otherEmpresa = new Empresa();
        $otherEmpresa->setRawAttributes(['id' => 9]);

        $globalCatalog = new RegimenTributario();
        $globalCatalog->setRawAttributes(['id' => 3]);

        $user = $this->mockUser(5, ['ver-productos']);

        $this->assertTrue($this->policy->view($user, $ownEmpresa));
        $this->assertFalse($this->policy->view($user, $otherEmpresa));
        $this->assertTrue($this->policy->view($user, $globalCatalog));
    }

    #[Test]
    public function force_delete_requires_admin_role_and_tenant_ownership(): void
    {
        $ownModel = $this->makeTenantModel(1);
        $otherModel = $this->makeTenantModel(2);

        $admin = $this->mockUser(1, [], ['Administrador']);
        $superAdmin = $this->mockUser(1, [], ['Super Administrador']);
        $regular = $this->mockUser(1, ['eliminar-productos'], ['Vendedor']);

        $this->assertTrue($this->policy->forceDelete($admin, $ownModel));
        $this->assertTrue($this->policy->forceDelete($superAdmin, $ownModel));
        $this->assertFalse($this->policy->forceDelete($admin, $otherModel));
        $this->assertFalse($this->policy->forceDelete($regular, $ownModel));
    }
}
