<?php

namespace Tests\Feature;

use App\Models\Archivo;
use App\Models\Empresa;
use App\Models\Usuario;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class ArchivoTest extends TestCase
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
    public function puede_listar_archivos(): void
    {
        Archivo::factory()->create([
            'empresa_id' => $this->empresa->id,
            'usuario_id' => $this->usuario->id,
            'categoria' => 'factura',
            'activo' => true,
            'eliminado' => false,
        ]);

        $response = $this->authenticatedJson('GET', '/api/archivos', [], $this->usuario);

        $response->assertOk()
            ->assertJsonStructure(['data']);
    }

    #[Test]
    public function puede_subir_ver_descargar_actualizar_y_eliminar_archivo(): void
    {
        Storage::fake('private');

        $file = UploadedFile::fake()->create('comprobante.pdf', 120, 'application/pdf');

        $upload = $this->actingAs($this->usuario, 'sanctum')
            ->post('/api/archivos', [
                'archivo' => $file,
                'entidad_tipo' => 'App\\Models\\Venta',
                'entidad_id' => 42,
                'categoria' => 'factura',
            ], ['Accept' => 'application/json']);

        $upload->assertStatus(201);
        $archivoId = $upload->json('data.id');
        $this->assertNotNull($archivoId);

        $archivo = Archivo::findOrFail($archivoId);
        Storage::disk('private')->assertExists($archivo->ruta);

        $this->authenticatedJson('GET', "/api/archivos/{$archivoId}", [], $this->usuario)
            ->assertOk();

        $this->actingAs($this->usuario, 'sanctum')
            ->get("/api/archivos/{$archivoId}/descargar")
            ->assertOk();

        $this->authenticatedJson('PUT', "/api/archivos/{$archivoId}", [
            'categoria' => 'respaldo_fiscal',
        ], $this->usuario)
            ->assertOk();

        $this->assertDatabaseHas('archivos', [
            'id' => $archivoId,
            'categoria' => 'respaldo_fiscal',
        ]);

        $this->authenticatedJson('DELETE', "/api/archivos/{$archivoId}", [], $this->usuario)
            ->assertOk();

        $this->assertDatabaseHas('archivos', [
            'id' => $archivoId,
            'eliminado' => true,
            'activo' => false,
        ]);
        Storage::disk('private')->assertMissing($archivo->ruta);
    }

    #[Test]
    public function valida_campos_requeridos_al_subir_archivo(): void
    {
        $this->authenticatedJson('POST', '/api/archivos', [], $this->usuario)
            ->assertStatus(422)
            ->assertJsonValidationErrors(['archivo', 'entidad_tipo', 'entidad_id']);
    }

    #[Test]
    public function requiere_autenticacion(): void
    {
        $this->getJson('/api/archivos')->assertStatus(401);
    }
}
