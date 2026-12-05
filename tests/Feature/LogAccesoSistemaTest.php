<?php

namespace Tests\Feature;

use App\Models\Empresa;
use App\Models\LogAccesoSistema;
use App\Models\Usuario;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class LogAccesoSistemaTest extends TestCase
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
    public function puede_listar_crear_ver_actualizar_y_eliminar_log_acceso(): void
    {
        $create = $this->authenticatedJson('POST', '/api/logs-acceso-sistema', [
            'usuario_id' => $this->usuario->id,
            'email' => $this->usuario->email,
            'tipo_evento' => 'login_exitoso',
            'ip_address' => '192.168.1.50',
            'user_agent' => 'PHPUnit/12',
            'metodo_autenticacion' => 'sanctum',
            'pais' => 'Costa Rica',
            'ciudad' => 'San José',
        ], $this->usuario);

        $create->assertStatus(201);
        $logId = $create->json('data.id');
        $this->assertNotNull($logId);

        $this->authenticatedJson('GET', '/api/logs-acceso-sistema?tipo_evento=login_exitoso', [], $this->usuario)
            ->assertOk()
            ->assertJsonStructure(['data']);

        $this->authenticatedJson('GET', "/api/logs-acceso-sistema/{$logId}", [], $this->usuario)
            ->assertOk()
            ->assertJsonPath('data.id', $logId);

        $this->authenticatedJson('PUT', "/api/logs-acceso-sistema/{$logId}", [
            'duracion_sesion' => 3600,
        ], $this->usuario)
            ->assertOk();

        $this->assertDatabaseHas('logs_acceso_sistema', [
            'id' => $logId,
            'duracion_sesion' => 3600,
        ]);

        $this->authenticatedJson('DELETE', "/api/logs-acceso-sistema/{$logId}", [], $this->usuario)
            ->assertOk();

        $this->assertDatabaseMissing('logs_acceso_sistema', ['id' => $logId]);
    }

    #[Test]
    public function valida_campos_requeridos_al_crear_log(): void
    {
        $this->authenticatedJson('POST', '/api/logs-acceso-sistema', [], $this->usuario)
            ->assertStatus(422)
            ->assertJsonValidationErrors(['email', 'tipo_evento']);
    }

    #[Test]
    public function requiere_autenticacion(): void
    {
        $this->getJson('/api/logs-acceso-sistema')->assertStatus(401);
    }
}
