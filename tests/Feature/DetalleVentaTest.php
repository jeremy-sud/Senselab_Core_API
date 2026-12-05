<?php

namespace Tests\Feature;

use App\Models\DetalleVenta;
use App\Models\Empresa;
use App\Models\Producto;
use App\Models\Usuario;
use App\Models\Venta;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class DetalleVentaTest extends TestCase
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
    public function puede_listar_detalles_de_venta(): void
    {
        $venta = Venta::factory()->create(['empresa_id' => $this->empresa->id]);
        $producto = Producto::factory()->create(['empresa_id' => $this->empresa->id]);

        DetalleVenta::factory()->create([
            'venta_id' => $venta->id,
            'producto_id' => $producto->id,
        ]);

        $response = $this->authenticatedJson('GET', '/api/detalle-ventas?venta_id=' . $venta->id, [], $this->usuario);

        $response->assertOk()
            ->assertJsonStructure(['data']);
    }

    #[Test]
    public function puede_crear_actualizar_y_eliminar_detalle_recalculando_totales_venta(): void
    {
        $venta = Venta::factory()->create([
            'empresa_id' => $this->empresa->id,
            'subtotal_bruto_total' => 0,
            'monto_total_venta' => 0,
        ]);
        $producto = Producto::factory()->create(['empresa_id' => $this->empresa->id]);

        $create = $this->authenticatedJson('POST', '/api/detalle-ventas', [
            'venta_id' => $venta->id,
            'producto_id' => $producto->id,
            'cantidad' => 2,
            'precio_unitario' => 1000,
            'porcentaje_descuento' => 0,
            'tasa_impuesto' => 13,
        ], $this->usuario);

        $create->assertStatus(201);
        $detalleId = $create->json('data.id');
        $this->assertNotNull($detalleId);

        $venta->refresh();
        $this->assertEquals(2000.0, (float) $venta->subtotal_bruto_total);
        $this->assertEquals(2260.0, (float) $venta->monto_total_venta);

        $this->authenticatedJson('GET', "/api/detalle-ventas/{$detalleId}", [], $this->usuario)
            ->assertOk();

        $this->authenticatedJson('PUT', "/api/detalle-ventas/{$detalleId}", [
            'cantidad' => 3,
            'precio_unitario' => 1000,
            'tasa_impuesto' => 13,
        ], $this->usuario)
            ->assertOk();

        $venta->refresh();
        $this->assertEquals(3390.0, (float) $venta->monto_total_venta);

        $this->authenticatedJson('DELETE', "/api/detalle-ventas/{$detalleId}", [], $this->usuario)
            ->assertOk();

        $venta->refresh();
        $this->assertEquals(0.0, (float) $venta->monto_total_venta);
    }

    #[Test]
    public function valida_campos_requeridos_al_crear_detalle_venta(): void
    {
        $this->authenticatedJson('POST', '/api/detalle-ventas', [], $this->usuario)
            ->assertStatus(422)
            ->assertJsonValidationErrors(['venta_id', 'producto_id', 'cantidad', 'precio_unitario']);
    }

    #[Test]
    public function requiere_autenticacion(): void
    {
        $this->getJson('/api/detalle-ventas')->assertStatus(401);
    }
}
