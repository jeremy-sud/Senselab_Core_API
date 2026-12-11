<?php

namespace Tests\Feature;

use App\Models\Caja;
use App\Models\Empresa;
use App\Models\Sucursal;
use App\Models\Usuario;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Tests para CajaController verificando CRUD real y aislamiento Multi-Tenant (Regla 1).
 */
class CajaTest extends TestCase
{
    use RefreshDatabase;

    protected Usuario $usuario;
    protected Empresa $empresa;
    protected Sucursal $sucursal;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedRoles();
        $this->seedPermisos();
        $this->usuario = $this->createAdminUsuario();
        $this->empresa = $this->usuario->empresa;

        $this->sucursal = Sucursal::createWithTenant([
            'empresa_id' => $this->empresa->id,
            'nombre' => 'Sucursal Principal',
            'activo' => true,
        ]);
    }

    #[Test]
    public function puede_crear_y_listar_cajas_aisladas_por_tenant(): void
    {
        $create = $this->authenticatedJson('POST', '/api/cajas', [
            'sucursal_id' => $this->sucursal->id,
            'nombre' => 'Caja Principal 01',
            'descripcion' => 'Mostrador central',
        ], $this->usuario);

        $create->assertCreated()
            ->assertJsonPath('data.nombre', 'Caja Principal 01');

        // Caja de otra empresa no debe filtrarse al tenant actual
        $otraEmpresa = Empresa::factory()->create();
        $otraSucursal = Sucursal::createWithTenant([
            'empresa_id' => $otraEmpresa->id,
            'nombre' => 'Sucursal Externa',
            'activo' => true,
        ]);
        Caja::withoutGlobalScopes()->create([
            'empresa_id' => $otraEmpresa->id,
            'sucursal_id' => $otraSucursal->id,
            'nombre' => 'Caja Ajena',
            'activo' => true,
            'eliminado' => false,
        ]);

        $list = $this->authenticatedJson('GET', '/api/cajas', [], $this->usuario);

        $list->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.nombre', 'Caja Principal 01');
    }

    #[Test]
    public function requiere_nombre_al_crear(): void
    {
        $response = $this->authenticatedJson('POST', '/api/cajas', [
            'sucursal_id' => $this->sucursal->id,
        ], $this->usuario);

        $response->assertStatus(422);
    }

    #[Test]
    public function requiere_autenticacion(): void
    {
        $response = $this->getJson('/api/cajas');

        $response->assertUnauthorized();
    }
}
