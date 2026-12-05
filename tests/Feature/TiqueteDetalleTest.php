<?php

namespace Tests\Feature;

use App\Models\BusUnidad;
use App\Models\DetalleVenta;
use App\Models\Empresa;
use App\Models\HorarioRuta;
use App\Models\Producto;
use App\Models\Usuario;
use App\Models\Venta;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class TiqueteDetalleTest extends TestCase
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

    private function crearContextoTransporte(): array
    {
        $bus = BusUnidad::factory()->create([
            'empresa_id' => $this->empresa->id,
            'capacidad_asientos' => 40,
        ]);
        $horario = HorarioRuta::factory()->create([
            'empresa_id' => $this->empresa->id,
            'bus_id' => $bus->id,
            'asientos_disponibles' => 40,
        ]);
        $venta = Venta::factory()->create(['empresa_id' => $this->empresa->id]);
        $producto = Producto::factory()->create(['empresa_id' => $this->empresa->id]);
        $detalleVenta = DetalleVenta::factory()->create([
            'venta_id' => $venta->id,
            'producto_id' => $producto->id,
        ]);

        return [$horario, $detalleVenta];
    }

    #[Test]
    public function puede_crear_ver_actualizar_consultar_mapa_y_cancelar_tiquete(): void
    {
        [$horario, $detalleVenta] = $this->crearContextoTransporte();

        $create = $this->authenticatedJson('POST', '/api/tiquetes-detalle', [
            'detalle_venta_id' => $detalleVenta->id,
            'horario_ruta_id' => $horario->id,
            'asiento_numero' => '12',
            'nombre_pasajero' => 'Carlos Méndez',
            'identificacion_pasajero' => '1-1111-2222',
            'precio_final_tiquete' => 4500.00,
        ], $this->usuario);

        $create->assertStatus(201);
        $tiqueteId = $create->json('data.id');
        $this->assertNotNull($tiqueteId);

        $horario->refresh();
        $this->assertSame(39, (int) $horario->asientos_disponibles);

        $this->authenticatedJson('GET', '/api/tiquetes-detalle', [], $this->usuario)
            ->assertOk()
            ->assertJsonStructure(['data']);

        $this->authenticatedJson('GET', "/api/tiquetes-detalle/{$tiqueteId}", [], $this->usuario)
            ->assertOk();

        $this->authenticatedJson('GET', "/api/tiquetes-detalle/horario-ruta/{$horario->id}", [], $this->usuario)
            ->assertOk();

        $this->authenticatedJson('GET', "/api/tiquetes-detalle/mapa-asientos/{$horario->id}", [], $this->usuario)
            ->assertOk()
            ->assertJsonPath('total_ocupados', 1)
            ->assertJsonPath('total_disponibles', 39);

        $this->authenticatedJson('PUT', "/api/tiquetes-detalle/{$tiqueteId}", [
            'nombre_pasajero' => 'Carlos Méndez Actualizado',
        ], $this->usuario)
            ->assertOk();

        $this->authenticatedJson('POST', "/api/tiquetes-detalle/{$tiqueteId}/cancelar", [], $this->usuario)
            ->assertOk();

        $horario->refresh();
        $this->assertSame(40, (int) $horario->asientos_disponibles);
    }

    #[Test]
    public function puede_marcar_tiquete_como_usado_y_bloquea_cancelarlo_despues(): void
    {
        [$horario, $detalleVenta] = $this->crearContextoTransporte();

        $create = $this->authenticatedJson('POST', '/api/tiquetes-detalle', [
            'detalle_venta_id' => $detalleVenta->id,
            'horario_ruta_id' => $horario->id,
            'asiento_numero' => '14',
            'nombre_pasajero' => 'Ana Solís',
            'precio_final_tiquete' => 4500.00,
        ], $this->usuario);

        $create->assertStatus(201);
        $tiqueteId = $create->json('data.id');

        $this->authenticatedJson('POST', "/api/tiquetes-detalle/{$tiqueteId}/marcar-usado", [], $this->usuario)
            ->assertOk();

        $this->authenticatedJson('POST', "/api/tiquetes-detalle/{$tiqueteId}/cancelar", [], $this->usuario)
            ->assertStatus(422);
    }

    #[Test]
    public function impide_reservar_asiento_ya_ocupado(): void
    {
        [$horario, $detalleVenta] = $this->crearContextoTransporte();

        $payload = [
            'detalle_venta_id' => $detalleVenta->id,
            'horario_ruta_id' => $horario->id,
            'asiento_numero' => '7',
            'nombre_pasajero' => 'Pasajero Uno',
            'precio_final_tiquete' => 4500.00,
        ];

        $this->authenticatedJson('POST', '/api/tiquetes-detalle', $payload, $this->usuario)
            ->assertStatus(201);

        $this->authenticatedJson('POST', '/api/tiquetes-detalle', $payload, $this->usuario)
            ->assertStatus(422)
            ->assertJsonValidationErrors(['asiento_numero']);
    }

    #[Test]
    public function requiere_autenticacion(): void
    {
        $this->getJson('/api/tiquetes-detalle')->assertStatus(401);
    }
}
