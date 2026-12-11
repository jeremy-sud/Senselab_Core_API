<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Events\InventarioBajoEvent;
use App\Exceptions\InventarioException;
use App\Models\Almacen;
use App\Models\DetalleEntradaInventario;
use App\Models\DetalleSalidaInventario;
use App\Models\Empresa;
use App\Models\EntradaInventario;
use App\Models\InventarioProducto;
use App\Models\Producto;
use App\Models\SalidaInventario;
use App\Models\Usuario;
use App\Services\EntradaInventarioService;
use App\Services\SalidaInventarioService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class InventarioProcesarStockTest extends TestCase
{
    use RefreshDatabase;

    private Usuario $usuario;
    private Empresa $empresa;
    private Almacen $almacen;
    private Producto $producto;

    protected function setUp(): void
    {
        parent::setUp();
        $this->usuario = $this->createUsuario();
        $this->empresa = $this->usuario->empresa;

        $this->almacen = Almacen::createWithTenant([
            'empresa_id' => $this->empresa->id,
            'nombre' => 'Almacén Principal',
            'codigo' => 'ALM-MAIN',
            'activo' => true,
            'eliminado' => false,
        ]);

        $this->producto = $this->createProducto([
            'nombre' => 'Switch PoE 24p',
            'precio_compra' => 0.00,
            'precio_venta' => 25000.00,
            'stock_minimo' => 5.00,
        ], $this->empresa);
    }

    #[Test]
    public function procesar_entrada_actualiza_inventario_productos_y_costo_promedio(): void
    {
        $service = new EntradaInventarioService();

        $entrada1 = EntradaInventario::createWithTenant([
            'empresa_id' => $this->empresa->id,
            'almacen_id' => $this->almacen->id,
            'fecha_entrada' => now(),
            'tipo_entrada' => 'Compra',
            'estado' => 'Pendiente',
            'monto_total' => 10000.00,
            'activo' => true,
            'eliminado' => false,
        ]);
        DetalleEntradaInventario::create([
            'entrada_inventario_id' => $entrada1->id,
            'producto_id' => $this->producto->id,
            'numero_linea' => 1,
            'cantidad' => 10,
            'costo_unitario' => 1000.00,
            'subtotal' => 10000.00,
            'porcentaje_impuesto' => 0,
            'monto_impuesto' => 0,
            'total_linea' => 10000.00,
            'activo' => true,
            'eliminado' => false,
        ]);

        $procesada1 = $service->procesar($entrada1);
        $this->assertEquals('Procesada', $procesada1->estado);

        $entrada2 = EntradaInventario::createWithTenant([
            'empresa_id' => $this->empresa->id,
            'almacen_id' => $this->almacen->id,
            'fecha_entrada' => now(),
            'tipo_entrada' => 'Compra',
            'estado' => 'Pendiente',
            'monto_total' => 20000.00,
            'activo' => true,
            'eliminado' => false,
        ]);
        DetalleEntradaInventario::create([
            'entrada_inventario_id' => $entrada2->id,
            'producto_id' => $this->producto->id,
            'numero_linea' => 1,
            'cantidad' => 10,
            'costo_unitario' => 2000.00,
            'subtotal' => 20000.00,
            'porcentaje_impuesto' => 0,
            'monto_impuesto' => 0,
            'total_linea' => 20000.00,
            'activo' => true,
            'eliminado' => false,
        ]);

        $service->procesar($entrada2);

        $inv = InventarioProducto::where('almacen_id', $this->almacen->id)
            ->where('producto_id', $this->producto->id)
            ->first();

        $this->assertNotNull($inv);
        $this->assertEquals(20.00, (float) $inv->stock_actual);
        $this->assertEquals(1500.00, (float) $inv->costo_promedio);
        $this->assertEquals(1500.00, (float) $this->producto->fresh()->precio_compra);
    }

    #[Test]
    public function procesar_salida_descuenta_stock_dispara_alerta_bajo_stock_y_bloquea_insuficiente(): void
    {
        Event::fake([InventarioBajoEvent::class]);

        InventarioProducto::create([
            'almacen_id' => $this->almacen->id,
            'producto_id' => $this->producto->id,
            'stock_actual' => 8.00,
            'costo_promedio' => 1500.00,
            'stock_minimo' => 5.00,
            'stock_maximo' => 50.00,
            'activo' => true,
            'eliminado' => false,
        ]);

        $service = new SalidaInventarioService();

        $salida = SalidaInventario::createWithTenant([
            'empresa_id' => $this->empresa->id,
            'almacen_id' => $this->almacen->id,
            'fecha_salida' => now(),
            'tipo_salida' => 'Venta',
            'estado' => 'Pendiente',
            'monto_total' => 6000.00,
            'activo' => true,
            'eliminado' => false,
        ]);
        DetalleSalidaInventario::create([
            'salida_inventario_id' => $salida->id,
            'producto_id' => $this->producto->id,
            'numero_linea' => 1,
            'cantidad' => 4,
            'costo_unitario' => 1500.00,
            'subtotal' => 6000.00,
            'total_linea' => 6000.00,
            'activo' => true,
            'eliminado' => false,
        ]);

        $service->procesar($salida);

        $inv = InventarioProducto::where('almacen_id', $this->almacen->id)
            ->where('producto_id', $this->producto->id)
            ->first();
        $this->assertEquals(4.00, (float) $inv->stock_actual);
        Event::assertDispatched(InventarioBajoEvent::class);

        // Intentar descontar 10 unidades cuando quedan 4 debe lanzar InventarioException
        $salidaExceso = SalidaInventario::createWithTenant([
            'empresa_id' => $this->empresa->id,
            'almacen_id' => $this->almacen->id,
            'fecha_salida' => now(),
            'tipo_salida' => 'Venta',
            'estado' => 'Pendiente',
            'monto_total' => 15000.00,
            'activo' => true,
            'eliminado' => false,
        ]);
        DetalleSalidaInventario::create([
            'salida_inventario_id' => $salidaExceso->id,
            'producto_id' => $this->producto->id,
            'numero_linea' => 1,
            'cantidad' => 10,
            'costo_unitario' => 1500.00,
            'subtotal' => 15000.00,
            'total_linea' => 15000.00,
            'activo' => true,
            'eliminado' => false,
        ]);

        $this->expectException(InventarioException::class);
        $service->procesar($salidaExceso);
    }
}
