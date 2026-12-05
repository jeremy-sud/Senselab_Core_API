<?php

namespace Tests\Feature;

use App\Models\DetalleOrdenCompra;
use App\Models\Empresa;
use App\Models\OrdenCompra;
use App\Models\Producto;
use App\Models\Usuario;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class DetalleOrdenCompraTest extends TestCase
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
    public function puede_listar_detalles_de_orden_de_compra(): void
    {
        $orden = OrdenCompra::factory()->create(['empresa_id' => $this->empresa->id]);
        $producto = Producto::factory()->create(['empresa_id' => $this->empresa->id]);

        DetalleOrdenCompra::factory()->create([
            'orden_compra_id' => $orden->id,
            'producto_id' => $producto->id,
        ]);

        $response = $this->authenticatedJson('GET', "/api/ordenes-compra/{$orden->id}/detalles", [], $this->usuario);

        $response->assertOk()
            ->assertJsonStructure(['data']);
        $this->assertCount(1, $response->json('data'));
    }

    #[Test]
    public function puede_crear_ver_actualizar_y_eliminar_detalle_recalculando_totales_orden(): void
    {
        $orden = OrdenCompra::factory()->create([
            'empresa_id' => $this->empresa->id,
            'subtotal' => 0,
            'impuesto_total' => 0,
            'total_orden' => 0,
        ]);
        $producto = Producto::factory()->create(['empresa_id' => $this->empresa->id]);

        $create = $this->authenticatedJson('POST', '/api/detalles-orden-compra', [
            'orden_compra_id' => $orden->id,
            'producto_id' => $producto->id,
            'cantidad' => 10,
            'precio_unitario' => 500,
            'porcentaje_impuesto' => 13,
        ], $this->usuario);

        $create->assertStatus(201);
        $detalleId = $create->json('data.id');
        $this->assertNotNull($detalleId);

        $orden->refresh();
        $this->assertEquals(5000.0, (float) $orden->subtotal);
        $this->assertEquals(5650.0, (float) $orden->total_orden);

        $this->authenticatedJson('GET', "/api/detalles-orden-compra/{$detalleId}", [], $this->usuario)
            ->assertOk();

        $this->authenticatedJson('PUT', "/api/detalles-orden-compra/{$detalleId}", [
            'cantidad' => 20,
            'precio_unitario' => 500,
            'porcentaje_impuesto' => 13,
        ], $this->usuario)
            ->assertOk();

        $orden->refresh();
        $this->assertEquals(11300.0, (float) $orden->total_orden);

        $this->authenticatedJson('DELETE', "/api/detalles-orden-compra/{$detalleId}", [], $this->usuario)
            ->assertOk();

        $orden->refresh();
        $this->assertEquals(0.0, (float) $orden->total_orden);
    }

    #[Test]
    public function valida_campos_requeridos_al_crear_detalle_orden(): void
    {
        $this->authenticatedJson('POST', '/api/detalles-orden-compra', [], $this->usuario)
            ->assertStatus(422)
            ->assertJsonValidationErrors(['orden_compra_id', 'producto_id', 'cantidad', 'precio_unitario']);
    }

    #[Test]
    public function requiere_autenticacion(): void
    {
        $this->postJson('/api/detalles-orden-compra', [])->assertStatus(401);
    }
}
