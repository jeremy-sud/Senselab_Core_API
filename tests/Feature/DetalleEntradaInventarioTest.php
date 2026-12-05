<?php

namespace Tests\Feature;

use App\Models\Empresa;
use App\Models\EntradaInventario;
use App\Models\Producto;
use App\Models\Usuario;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class DetalleEntradaInventarioTest extends TestCase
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
    public function puede_crear_listar_ver_actualizar_y_eliminar_detalle_entrada_ajustando_total(): void
    {
        $entrada = EntradaInventario::factory()->create([
            'empresa_id' => $this->empresa->id,
            'estado' => 'Pendiente',
            'monto_total' => 0,
        ]);
        $producto = Producto::factory()->create(['empresa_id' => $this->empresa->id]);

        $create = $this->authenticatedJson('POST', '/api/detalles-entradas-inventario', [
            'entrada_inventario_id' => $entrada->id,
            'producto_id' => $producto->id,
            'cantidad' => 10,
            'costo_unitario' => 250,
            'lote' => 'LOTE-2026-01',
        ], $this->usuario);

        $create->assertStatus(201);
        $detalleId = $create->json('data.id');
        $this->assertNotNull($detalleId);

        $entrada->refresh();
        $this->assertEquals(2500.0, (float) $entrada->monto_total);

        $this->authenticatedJson('GET', "/api/entradas-inventario/{$entrada->id}/detalles", [], $this->usuario)
            ->assertOk()
            ->assertJsonStructure(['data']);

        $this->authenticatedJson('GET', "/api/detalles-entradas-inventario/{$detalleId}", [], $this->usuario)
            ->assertOk();

        $this->authenticatedJson('PUT', "/api/detalles-entradas-inventario/{$detalleId}", [
            'cantidad' => 20,
            'costo_unitario' => 250,
            'lote' => 'LOTE-2026-02',
        ], $this->usuario)
            ->assertOk();

        $entrada->refresh();
        $this->assertEquals(5000.0, (float) $entrada->monto_total);

        $this->authenticatedJson('DELETE', "/api/detalles-entradas-inventario/{$detalleId}", [], $this->usuario)
            ->assertOk();

        $entrada->refresh();
        $this->assertEquals(0.0, (float) $entrada->monto_total);
    }

    #[Test]
    public function bloquea_agregar_producto_a_entrada_ya_procesada(): void
    {
        $entrada = EntradaInventario::factory()->create([
            'empresa_id' => $this->empresa->id,
            'estado' => 'Procesada',
        ]);
        $producto = Producto::factory()->create(['empresa_id' => $this->empresa->id]);

        $this->authenticatedJson('POST', '/api/detalles-entradas-inventario', [
            'entrada_inventario_id' => $entrada->id,
            'producto_id' => $producto->id,
            'cantidad' => 5,
            'costo_unitario' => 100,
        ], $this->usuario)
            ->assertStatus(422);
    }

    #[Test]
    public function requiere_autenticacion(): void
    {
        $this->postJson('/api/detalles-entradas-inventario', [])->assertStatus(401);
    }
}
