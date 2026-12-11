<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Almacen;
use App\Models\AsientoContable;
use App\Models\CuentaContable;
use App\Models\CuentaPorPagar;
use App\Models\Empresa;
use App\Models\EntradaInventario;
use App\Models\InventarioProducto;
use App\Models\Producto;
use App\Models\Proveedor;
use App\Models\Rol;
use App\Models\TipoCuenta;
use App\Models\Usuario;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class ComprasB2BKardexTest extends TestCase
{
    use RefreshDatabase;

    private Usuario $admin;
    private Empresa $empresa;
    private Proveedor $proveedor;
    private Almacen $almacen;
    private Producto $producto;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedRoles();
        $this->seedPermisos();
        $role = Rol::where('nombre', 'Administrador')->first();
        if ($role) {
            $this->assignAllPermissionsToRole($role);
        }

        $this->admin = $this->createUsuario([], ['Administrador']);
        $this->empresa = $this->admin->empresa;

        $this->proveedor = Proveedor::createWithTenant([
            'empresa_id' => $this->empresa->id,
            'tipo_identificacion' => '02',
            'numero_identificacion' => '3-101-888999',
            'nombre' => 'Distribuidora B2B CR S.A.',
            'activo' => true,
            'eliminado' => false,
        ]);

        $this->almacen = Almacen::createWithTenant([
            'empresa_id' => $this->empresa->id,
            'nombre' => 'Bodega Central',
            'codigo' => 'BOD-01',
            'activo' => true,
            'eliminado' => false,
        ]);

        $this->producto = $this->createProducto([
            'nombre' => 'Router Industrial',
            'precio_compra' => 0.00,
            'precio_venta' => 3500.00,
        ], $this->empresa);
    }

    private function seedChartOfAccounts(): void
    {
        $tipoActivo = TipoCuenta::create([
            'nombre' => 'Activo',
            'naturaleza' => 'Deudora',
            'codigo' => '1',
            'activo' => true,
            'eliminado' => false,
        ]);
        $tipoPasivo = TipoCuenta::create([
            'nombre' => 'Pasivo',
            'naturaleza' => 'Acreedora',
            'codigo' => '2',
            'activo' => true,
            'eliminado' => false,
        ]);

        CuentaContable::createWithTenant([
            'empresa_id' => $this->empresa->id,
            'codigo' => '1.1.04.01',
            'nombre' => 'Inventario de Mercaderías',
            'tipo_cuenta_id' => $tipoActivo->id,
            'permite_movimientos' => true,
            'saldo_actual' => 0,
            'activo' => true,
            'eliminado' => false,
        ]);

        CuentaContable::createWithTenant([
            'empresa_id' => $this->empresa->id,
            'codigo' => '1.1.05.01',
            'nombre' => 'IVA Crédito Fiscal',
            'tipo_cuenta_id' => $tipoActivo->id,
            'permite_movimientos' => true,
            'saldo_actual' => 0,
            'activo' => true,
            'eliminado' => false,
        ]);

        CuentaContable::createWithTenant([
            'empresa_id' => $this->empresa->id,
            'codigo' => '2.1.01.01',
            'nombre' => 'Cuentas por Pagar Proveedores',
            'tipo_cuenta_id' => $tipoPasivo->id,
            'permite_movimientos' => true,
            'saldo_actual' => 0,
            'activo' => true,
            'eliminado' => false,
        ]);
    }

    #[Test]
    public function flujo_completo_compras_b2b_recepcion_parcial_total_kardex_cxp_y_partida_doble(): void
    {
        $this->seedChartOfAccounts();

        // 1. Crear Orden de Compra (20 unidades a 1000 + 13% IVA)
        $createRes = $this->authenticatedJson('POST', '/api/ordenes-compra', [
            'empresa_id' => $this->empresa->id,
            'proveedor_id' => $this->proveedor->id,
            'usuario_id' => $this->admin->id,
            'fecha_orden' => '2026-11-28',
            'estado' => 'borrador',
            'moneda' => 'CRC',
            'detalles' => [
                [
                    'producto_id' => $this->producto->id,
                    'cantidad' => 20,
                    'precio_unitario' => 1000.00,
                    'porcentaje_impuesto' => 13.00,
                ],
            ],
        ], $this->admin);

        $createRes->assertStatus(201);
        $ordenId = (int) $createRes->json('data.id');

        // Intentar recibir en borrador debe fallar (409)
        $this->authenticatedJson('POST', "/api/ordenes-compra/{$ordenId}/recibir", [
            'almacen_id' => $this->almacen->id,
        ], $this->admin)->assertStatus(409);

        // 2. Aprobar orden
        $this->authenticatedJson('POST', "/api/ordenes-compra/{$ordenId}/aprobar", [], $this->admin)
            ->assertOk()
            ->assertJsonPath('data.estado', 'confirmada');

        // 3. Recepción PARCIAL: 10 unidades a 1,000.00 (subtotal 10,000 + IVA 1,300 = 11,300)
        $parcialRes = $this->authenticatedJson('POST', "/api/ordenes-compra/{$ordenId}/recibir", [
            'almacen_id' => $this->almacen->id,
            'documento_referencia' => 'FAC-PROV-001',
            'dias_credito' => 30,
            'items' => [
                [
                    'producto_id' => $this->producto->id,
                    'cantidad_recibida' => 10,
                    'costo_unitario' => 1000.00,
                    'lote' => 'LOTE-A',
                ],
            ],
        ], $this->admin);

        $parcialRes->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.orden.estado', 'recibida_parcial')
            ->assertJsonPath('data.kardex_updates.0.stock_actual', 10)
            ->assertJsonPath('data.kardex_updates.0.costo_promedio_actual', 1000);

        // Verificar Entrada, InventarioProducto, CuentaPorPagar y AsientoContable balanceado
        $this->assertEquals(1, EntradaInventario::where('orden_compra_id', $ordenId)->count());

        $cxp1 = CuentaPorPagar::where('orden_compra_id', $ordenId)->first();
        $this->assertNotNull($cxp1);
        $this->assertEquals(11300.00, (float) $cxp1->monto_original);
        $this->assertEquals('Pendiente', $cxp1->estado);

        $asiento1 = AsientoContable::where('origen', 'Compra')->first();
        $this->assertNotNull($asiento1);
        $this->assertEquals(11300.00, (float) $asiento1->total_debe);
        $this->assertEquals(11300.00, (float) $asiento1->total_haber);

        // 4. Recepción restante (10 unidades) a nuevo costo 2,000.00 -> Costo promedio ponderado = (10*1000 + 10*2000)/20 = 1500.00
        $finalRes = $this->authenticatedJson('POST', "/api/ordenes-compra/{$ordenId}/recibir", [
            'almacen_id' => $this->almacen->id,
            'documento_referencia' => 'FAC-PROV-002',
            'items' => [
                [
                    'producto_id' => $this->producto->id,
                    'cantidad_recibida' => 10,
                    'costo_unitario' => 2000.00,
                    'lote' => 'LOTE-B',
                ],
            ],
        ], $this->admin);

        $finalRes->assertOk()
            ->assertJsonPath('data.orden.estado', 'recibida_completa')
            ->assertJsonPath('data.kardex_updates.0.stock_actual', 20)
            ->assertJsonPath('data.kardex_updates.0.costo_promedio_actual', 1500);

        $inv = InventarioProducto::where('almacen_id', $this->almacen->id)
            ->where('producto_id', $this->producto->id)
            ->first();
        $this->assertNotNull($inv);
        $this->assertEquals(20.00, (float) $inv->stock_actual);
        $this->assertEquals(1500.00, (float) $inv->costo_promedio);
        $this->assertEquals(1500.00, (float) $this->producto->fresh()->precio_compra);

        // 5. Consultar Kardex valorizado del producto
        $kardexRes = $this->authenticatedJson('GET', "/api/inventario/kardex/{$this->producto->id}", [], $this->admin);
        $kardexRes->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.resumen.stock_actual', 20)
            ->assertJsonPath('data.resumen.costo_promedio', 1500)
            ->assertJsonPath('data.resumen.total_movimientos', 2);

        // 6. No debe permitir cancelar una orden ya recibida (409)
        $this->authenticatedJson('POST', "/api/ordenes-compra/{$ordenId}/cancelar", [], $this->admin)
            ->assertStatus(409);
    }

    #[Test]
    public function bloquea_sobre_recepcion_almacen_de_otro_tenant_y_permite_cancelar_borrador(): void
    {
        $createRes = $this->authenticatedJson('POST', '/api/ordenes-compra', [
            'empresa_id' => $this->empresa->id,
            'proveedor_id' => $this->proveedor->id,
            'usuario_id' => $this->admin->id,
            'fecha_orden' => '2026-11-28',
            'estado' => 'aprobada',
            'detalles' => [
                [
                    'producto_id' => $this->producto->id,
                    'cantidad' => 5,
                    'precio_unitario' => 500.00,
                ],
            ],
        ], $this->admin);
        $createRes->assertStatus(201);
        $ordenId = (int) $createRes->json('data.id');

        // Sobre-recepción (6 > 5) → 422
        $this->authenticatedJson('POST', "/api/ordenes-compra/{$ordenId}/recibir", [
            'almacen_id' => $this->almacen->id,
            'items' => [
                ['producto_id' => $this->producto->id, 'cantidad_recibida' => 6],
            ],
        ], $this->admin)->assertStatus(422);

        // Almacén de otra empresa → 422 (aislamiento multi-tenant)
        $otraEmpresa = $this->createEmpresa(['nombre' => 'Otra Empresa S.A.', 'email' => 'otra-b2b@test.com']);
        $almacenAjeno = Almacen::createWithTenant([
            'empresa_id' => $otraEmpresa->id,
            'nombre' => 'Bodega Ajena',
            'codigo' => 'BOD-99',
            'activo' => true,
            'eliminado' => false,
        ]);

        $this->authenticatedJson('POST', "/api/ordenes-compra/{$ordenId}/recibir", [
            'almacen_id' => $almacenAjeno->id,
        ], $this->admin)->assertStatus(422);

        // Rutas estáticas pendientes y porProveedor funcionan sin colisión con show
        $this->authenticatedJson('GET', '/api/ordenes-compra/pendientes/list', [], $this->admin)
            ->assertOk()
            ->assertJsonCount(1, 'data');

        $this->authenticatedJson('GET', "/api/ordenes-compra/proveedor/{$this->proveedor->id}", [], $this->admin)
            ->assertOk()
            ->assertJsonCount(1, 'data');

        // Cancelar orden aún sin recepciones → 200
        $this->authenticatedJson('POST', "/api/ordenes-compra/{$ordenId}/cancelar", [
            'motivo' => 'Proveedor sin stock',
        ], $this->admin)
            ->assertOk()
            ->assertJsonPath('data.estado', 'cancelada');
    }

    #[Test]
    public function inventario_productos_y_kardex_exigen_permisos_rbac(): void
    {
        $usuarioSinPermisos = $this->createUsuario(['empresa_id' => $this->empresa->id]);

        $this->authenticatedJson('GET', '/api/inventario-productos', [], $usuarioSinPermisos)
            ->assertStatus(403);

        $this->authenticatedJson('GET', "/api/inventario/kardex/{$this->producto->id}", [], $usuarioSinPermisos)
            ->assertStatus(403);
    }
}
