<?php

namespace Tests\Feature;

use App\Models\Empresa;
use App\Models\RegimenTributario;
use App\Models\Usuario;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class RegimenTributarioTest extends TestCase
{
    use RefreshDatabase;

    protected Usuario $usuario;
    protected Empresa $empresa;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedRoles();
        $this->seedPermisos();
        $this->usuario = $this->createAdminUsuario();
        $this->empresa = $this->usuario->empresa;
    }

    #[Test]
    public function puede_listar_regimenes_tributarios(): void
    {
        RegimenTributario::factory()->count(2)->create(['activo' => true, 'eliminado' => false]);

        $response = $this->authenticatedJson('GET', '/api/regimenes-tributarios', [], $this->usuario);

        $response->assertOk()
            ->assertJsonStructure(['data']);
    }

    #[Test]
    public function puede_crear_regimen_tributario(): void
    {
        $response = $this->authenticatedJson('POST', '/api/regimenes-tributarios', [
            'codigo' => 'RS99',
            'nombre' => 'Régimen Simplificado Especial',
            'descripcion' => 'Régimen tributario especial para PYMES',
        ], $this->usuario);

        $response->assertStatus(201)
            ->assertJsonPath('data.codigo', 'RS99');

        $this->assertDatabaseHas('regimenes_tributarios', [
            'codigo' => 'RS99',
            'nombre' => 'Régimen simplificado especial',
        ]);
    }

    #[Test]
    public function puede_ver_actualizar_y_eliminar_regimen_tributario(): void
    {
        $regimen = RegimenTributario::factory()->create([
            'codigo' => 'RT01',
            'nombre' => 'Régimen Original',
            'activo' => true,
            'eliminado' => false,
        ]);

        $this->authenticatedJson('GET', "/api/regimenes-tributarios/{$regimen->id}", [], $this->usuario)
            ->assertOk()
            ->assertJsonPath('data.codigo', 'RT01');

        $this->authenticatedJson('PUT', "/api/regimenes-tributarios/{$regimen->id}", [
            'nombre' => 'Régimen Actualizado',
            'activo' => true,
        ], $this->usuario)
            ->assertOk()
            ->assertJsonPath('data.nombre', 'Régimen actualizado');

        $this->authenticatedJson('DELETE', "/api/regimenes-tributarios/{$regimen->id}", [], $this->usuario)
            ->assertOk();

        $this->assertDatabaseHas('regimenes_tributarios', [
            'id' => $regimen->id,
            'eliminado' => true,
            'activo' => false,
        ]);
    }

    #[Test]
    public function valida_codigo_requerido_y_unico(): void
    {
        RegimenTributario::factory()->create(['codigo' => 'DUP1']);

        $this->authenticatedJson('POST', '/api/regimenes-tributarios', [
            'codigo' => 'DUP1',
            'nombre' => 'Duplicado',
        ], $this->usuario)
            ->assertStatus(422)
            ->assertJsonValidationErrors(['codigo']);
    }

    #[Test]
    public function requiere_autenticacion(): void
    {
        $this->getJson('/api/regimenes-tributarios')->assertStatus(401);
    }
}
