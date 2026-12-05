<?php

namespace Tests\Feature;

use App\Models\Empresa;
use App\Models\Producto;
use App\Models\SalidaInventario;
use App\Models\Usuario;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class DetalleSalidaInventarioTest extends TestCase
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
    public function puede_crear_listar_ver_actualizar_y_eliminar_detalle_salida_ajustando_total(): void
    {
        $salida = SalidaInventario::factory()->create([
            'empresa_id' => $this->empresa->id,
            'estado' => 'Pendiente',
            'monto_total' => 0,
        ]);
        $producto = Producto::factory()->create(['empresa_id' => $this->empresa->id]);

        $create = $this->authenticatedJson('POST', '/api/detalles-salidas-inventario', [
            'salida_inventario_id' => $salida->id,
            'producto_id' => $producto->id,
            'cantidad' => 4,
            'costo_unitario' => 300,
            'lote' => 'LOT-SAL-01',
        ], $this->usuario);

        $create->assertStatus(201);
        $detalleId = $create->json('data.id');
        $this->assertNotNull($detalleId);

        $salida->refresh();
        $this->assertEquals(1200.0, (float) $salida->monto_total);

        $this->authenticatedJson('GET', "/api/salidas-inventario/{$salida->id}/detalles", [], $this->usuario)
            ->assertOk()
            ->assertJsonStructure(['data']);

        $this->authenticatedJson('GET', "/api/detalles-salidas-inventario/{$detalleId}", [], $this->usuario)
            ->assertOk();

        $this->authenticatedJson('PUT', "/api/detalles-salidas-inventario/{$detalleId}", [
            'cantidad' => 6,
            'costo_unitario' => 300,
            'lote' => 'LOT-SAL-02',
        ], $this->usuario)
            ->assertOk();

        $salida->refresh();
        $this->assertEquals(1800.0, (float) $salida->monto_total);

        $this->authenticatedJson('DELETE', "/api/detalles-salidas-inventario/{$detalleId}", [], $this->usuario)
            ->assertOk();

        $salida->refresh();
        $this->assertEquals(0.0, (float) $salida->monto_total);
    }

    #[Test]
    public function bloquea_agregar_producto_a_salida_ya_procesada(): void
    {
        $salida = SalidaInventario::factory()->create([
            'empresa_id' => $this->empresa->id,
            'estado' => 'Procesada',
        ]);
        $producto = Producto::factory()->create(['empresa_id' => $this->empresa->id]);

        $this->authenticatedJson('POST', '/api/detalles-salidas-inventario', [
            'salida_inventario_id' => $salida->id,
            'producto_id' => $producto->id,
            'cantidad' => 2,
            'costo_unitario' => 100,
        ], $this->usuario)
            ->assertStatus(422);
    }

    #[Test]
    public function requiere_autenticacion(): void
    {
        $this->postJson('/api/detalles-salidas-inventario', [])->assertStatus(401);
    }
}
