<?php

declare(strict_types=1);

namespace Tests\Feature\Inventory;

use App\DTOs\API\VentaCreateDTO;
use App\Exceptions\CompraException;
use App\Exceptions\ContabilidadException;
use App\Exceptions\InventarioException;
use App\Jobs\Hacienda\EnviarComprobanteJob;
use App\Models\Almacen;
use App\Models\AsientoContable;
use App\Models\Cliente;
use App\Models\ComprobanteElectronicoFe;
use App\Models\CuentaBancaria;
use App\Models\CuentaContable;
use App\Models\CuentaPorCobrar;
use App\Models\DetalleEntradaInventario;
use App\Models\DetalleSalidaInventario;
use App\Models\EntradaInventario;
use App\Models\FeCertificadoDigital;
use App\Models\FeInformacionReferencia;
use App\Models\FeLineaDetalle;
use App\Models\InventarioProducto;
use App\Models\OrdenCompra;
use App\Models\Producto;
use App\Models\Proveedor;
use App\Models\Rol;
use App\Models\SalidaInventario;
use App\Models\TipoCuenta;
use App\Models\Venta;
use App\Services\EntradaInventarioService;
use App\Services\MovimientoBancarioService;
use App\Services\OrdenCompraService;
use App\Services\SalidaInventarioService;
use App\Services\VentaService;
use Illuminate\Support\Facades\Bus;
use Illuminate\Validation\ValidationException;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class AtomicOperationsHardeningTest extends TestCase
{
    #[Test]
    public function entrada_and_salida_procesar_reject_duplicate_or_cancelled_with_409_and_keep_4_decimal_cost(): void
    {
        $empresa = $this->createEmpresa();
        $almacen = Almacen::createForTenant($empresa->id, [
            'nombre' => 'Bodega F50',
            'codigo' => 'B50-1',
            'activo' => true,
        ]);
        $producto = $this->createProducto(['nombre' => 'Tornillo Precisión', 'precio_compra' => 0], $empresa);

        $entradaService = new EntradaInventarioService();
        $salidaService = new SalidaInventarioService();

        // 3 unidades a 1.0000 + 1 unidad a 1.5000 => (3 + 1.5) / 4 = 1.1250 exacto a 4 decimales
        $entrada1 = EntradaInventario::createForTenant($empresa->id, [
            'almacen_id' => $almacen->id,
            'fecha_entrada' => now(),
            'tipo_entrada' => 'Compra',
            'estado' => 'Pendiente',
            'monto_total' => '3.00',
            'activo' => true,
        ]);
        DetalleEntradaInventario::create([
            'entrada_inventario_id' => $entrada1->id,
            'producto_id' => $producto->id,
            'numero_linea' => 1,
            'cantidad' => 3,
            'costo_unitario' => '1.00',
            'subtotal' => '3.00',
            'porcentaje_impuesto' => '0.00',
            'monto_impuesto' => '0.00',
            'total_linea' => '3.00',
            'activo' => true,
        ]);
        $entradaService->procesar($entrada1);

        // Reprocesar entrada ya Procesada => HTTP 409
        try {
            $entradaService->procesar($entrada1);
            $this->fail('Repeated procesar() must throw 409.');
        } catch (InventarioException $e) {
            $this->assertSame(409, $e->getHttpStatusCode());
        }

        // Actualizar o eliminar entrada Procesada => HTTP 409
        try {
            $entradaService->actualizar($entrada1, ['observaciones' => 'Mutación ilegal']);
            $this->fail('Updating Procesada entrada must throw 409.');
        } catch (InventarioException $e) {
            $this->assertSame(409, $e->getHttpStatusCode());
        }

        try {
            $entradaService->eliminar($entrada1);
            $this->fail('Deleting Procesada entrada must throw 409.');
        } catch (InventarioException $e) {
            $this->assertSame(409, $e->getHttpStatusCode());
        }

        // Segunda entrada para verificar costo promedio a 4 decimales (1.1250)
        $entrada2 = EntradaInventario::createForTenant($empresa->id, [
            'almacen_id' => $almacen->id,
            'fecha_entrada' => now(),
            'tipo_entrada' => 'Compra',
            'estado' => 'Pendiente',
            'monto_total' => '1.50',
            'activo' => true,
        ]);
        DetalleEntradaInventario::create([
            'entrada_inventario_id' => $entrada2->id,
            'producto_id' => $producto->id,
            'numero_linea' => 1,
            'cantidad' => 1,
            'costo_unitario' => '1.50',
            'subtotal' => '1.50',
            'porcentaje_impuesto' => '0.00',
            'monto_impuesto' => '0.00',
            'total_linea' => '1.50',
            'activo' => true,
        ]);
        $entradaService->procesar($entrada2);

        $inv = InventarioProducto::where('almacen_id', $almacen->id)->where('producto_id', $producto->id)->firstOrFail();
        $this->assertSame('1.1250', number_format((float) $inv->costo_promedio, 4, '.', ''));

        // Procesar salida Cancelada => HTTP 409
        $salidaCancelada = SalidaInventario::createForTenant($empresa->id, [
            'almacen_id' => $almacen->id,
            'fecha_salida' => now(),
            'tipo_salida' => 'Venta',
            'estado' => 'Cancelada',
            'monto_total' => '1.00',
            'activo' => true,
        ]);
        DetalleSalidaInventario::create([
            'salida_inventario_id' => $salidaCancelada->id,
            'producto_id' => $producto->id,
            'numero_linea' => 1,
            'cantidad' => 1,
            'costo_unitario' => '1.00',
            'subtotal' => '1.00',
            'total_linea' => '1.00',
            'activo' => true,
        ]);

        try {
            $salidaService->procesar($salidaCancelada);
            $this->fail('Processing Cancelada salida must throw 409.');
        } catch (InventarioException $e) {
            $this->assertSame(409, $e->getHttpStatusCode());
        }
    }

    #[Test]
    public function orden_compra_rejects_duplicate_product_over_receive_requires_iva_account_and_weights_kardex_across_warehouses(): void
    {
        $empresa = $this->createEmpresa();
        $usuario = $this->createUsuario(['empresa_id' => $empresa->id]);
        $proveedor = Proveedor::factory()->create(['empresa_id' => $empresa->id]);
        $almacen1 = Almacen::createForTenant($empresa->id, ['nombre' => 'Bodega 1', 'codigo' => 'B1', 'activo' => true]);
        $almacen2 = Almacen::createForTenant($empresa->id, ['nombre' => 'Bodega 2', 'codigo' => 'B2', 'activo' => true]);
        $producto = $this->createProducto(['nombre' => 'Cable UTP', 'precio_compra' => 9999.00], $empresa);

        $tipoActivo = TipoCuenta::firstOrCreate(['nombre' => 'Activo F50'], ['naturaleza' => 'Deudora', 'activo' => true]);
        $tipoPasivo = TipoCuenta::firstOrCreate(['nombre' => 'Pasivo F50'], ['naturaleza' => 'Acreedora', 'activo' => true]);

        CuentaContable::createForTenant($empresa->id, [
            'tipo_cuenta_id' => $tipoActivo->id,
            'codigo' => '1.1.04.01',
            'nombre' => 'Inventario Mercaderías',
            'permite_movimientos' => true,
            'activo' => true,
        ]);
        CuentaContable::createForTenant($empresa->id, [
            'tipo_cuenta_id' => $tipoPasivo->id,
            'codigo' => '2.1.01.01',
            'nombre' => 'Cuentas por Pagar Proveedores',
            'permite_movimientos' => true,
            'activo' => true,
        ]);

        $service = new OrdenCompraService();
        $orden = $service->crear([
            'empresa_id' => $empresa->id,
            'proveedor_id' => $proveedor->id,
            'usuario_id' => $usuario->id,
            'fecha_orden' => now()->toDateString(),
            'estado' => 'confirmada',
            'moneda' => 'CRC',
        ], [
            [
                'producto_id' => $producto->id,
                'cantidad' => 10,
                'precio_unitario' => 1000.00,
                'porcentaje_impuesto' => 13.00,
            ],
        ]);

        // 1. Duplicate producto_id in items totaling 6 + 6 = 12 > 10 MUST fail with 422
        try {
            $service->recibir($orden, [
                'almacen_id' => $almacen1->id,
                'items' => [
                    ['producto_id' => $producto->id, 'cantidad_recibida' => 6],
                    ['producto_id' => $producto->id, 'cantidad_recibida' => 6],
                ],
            ]);
            $this->fail('Duplicate producto_id over-receive must fail with 422.');
        } catch (CompraException $e) {
            $this->assertSame(422, $e->getHttpStatusCode());
        }

        // 2. Taxed receive without explicit IVA account MUST fail with 422 (no IVA capitalization into inventory!)
        try {
            $service->recibir($orden, [
                'almacen_id' => $almacen1->id,
                'items' => [
                    ['producto_id' => $producto->id, 'cantidad_recibida' => 5, 'costo_unitario' => 1000.00],
                ],
            ]);
            $this->fail('Taxed receive without IVA account must fail with 422.');
        } catch (ContabilidadException $e) {
            $this->assertSame(422, $e->getHttpStatusCode());
        }

        // 3. Seed IVA account -> receive succeeds with asiento in canonical state 'Mayorizado'
        CuentaContable::createForTenant($empresa->id, [
            'tipo_cuenta_id' => $tipoActivo->id,
            'codigo' => '1.1.05.01',
            'nombre' => 'IVA Crédito Fiscal',
            'permite_movimientos' => true,
            'activo' => true,
        ]);

        $res = $service->recibir($orden, [
            'almacen_id' => $almacen1->id,
            'items' => [
                ['producto_id' => $producto->id, 'cantidad_recibida' => 10, 'costo_unitario' => 1000.00],
            ],
        ]);
        $this->assertNotNull($res['asiento_contable']);
        $this->assertSame('Mayorizado', $res['asiento_contable']->estado);

        // 4. Multi-warehouse stock-weighted cost: Almacen1 has 10 @ 1000, Almacen2 has 30 @ 2000 => weighted = (10000+60000)/40 = 1750
        InventarioProducto::create([
            'almacen_id' => $almacen2->id,
            'producto_id' => $producto->id,
            'stock_actual' => '30.00',
            'costo_promedio' => '2000.0000',
            'activo' => true,
        ]);

        $kardex = $service->obtenerKardexProducto($empresa->id, $producto->id);
        $this->assertEquals(40.0, $kardex['resumen']['stock_actual']);
        $this->assertEquals(1750.0, $kardex['resumen']['costo_promedio']);
        // Replay started at 0.0000 (not 9999.00 stale precio_compra), so first movement's resulting cost is 1000.00
        $this->assertEquals(1000.0, $kardex['movimientos'][0]['costo_promedio_resultante']);
    }

    #[Test]
    public function venta_orchestrates_stock_cxc_asiento_fe_lines_idempotent_anular_and_real_pdf(): void
    {
        Bus::fake([EnviarComprobanteJob::class]);

        $empresa = $this->createEmpresa(['num_identificacion_dgt' => '3101555666']);
        $sucursal = $this->createSucursal($empresa);
        $usuario = $this->createUsuario(['empresa_id' => $empresa->id]);
        $cliente = Cliente::factory()->create([
            'empresa_id' => $empresa->id,
            'tipo_identificacion' => '01',
            'numero_identificacion' => '112340567',
            'nombre' => 'María',
            'apellidos' => 'Solís',
        ]);
        $almacen = Almacen::createForTenant($empresa->id, ['nombre' => 'Bodega Ventas', 'codigo' => 'BV-1', 'activo' => true]);
        $producto = $this->createProducto([
            'nombre' => 'Laptop Pro',
            'precio_venta' => 500000.00,
            'precio_compra' => 300000.00,
            'stock_minimo' => 2.00,
        ], $empresa);

        InventarioProducto::create([
            'almacen_id' => $almacen->id,
            'producto_id' => $producto->id,
            'stock_actual' => '5.00',
            'costo_promedio' => '300000.0000',
            'activo' => true,
        ]);

        // Seed chart of accounts for automated double-entry posting
        $tipoActivo = TipoCuenta::firstOrCreate(['nombre' => 'Activo V'], ['naturaleza' => 'Deudora', 'activo' => true]);
        $tipoPasivo = TipoCuenta::firstOrCreate(['nombre' => 'Pasivo V'], ['naturaleza' => 'Acreedora', 'activo' => true]);
        $tipoIngreso = TipoCuenta::firstOrCreate(['nombre' => 'Ingresos V'], ['naturaleza' => 'Acreedora', 'activo' => true]);

        CuentaContable::createForTenant($empresa->id, [
            'tipo_cuenta_id' => $tipoActivo->id,
            'codigo' => '1.1.02.01',
            'nombre' => 'Cuentas por Cobrar Clientes',
            'permite_movimientos' => true,
            'activo' => true,
        ]);
        CuentaContable::createForTenant($empresa->id, [
            'tipo_cuenta_id' => $tipoIngreso->id,
            'codigo' => '4.1.01.01',
            'nombre' => 'Ingresos por Ventas',
            'permite_movimientos' => true,
            'activo' => true,
        ]);
        CuentaContable::createForTenant($empresa->id, [
            'tipo_cuenta_id' => $tipoPasivo->id,
            'codigo' => '2.1.05.01',
            'nombre' => 'IVA Débito Fiscal',
            'permite_movimientos' => true,
            'activo' => true,
        ]);

        // Active digital certificate to verify EnviarComprobanteJob post-commit dispatch
        FeCertificadoDigital::factory()->create([
            'empresa_id' => $empresa->id,
            'activo' => true,
            'fecha_vencimiento' => now()->addYear(),
        ]);

        $ventaService = new VentaService();
        $formaPago = $this->getFormaPago();

        // 1. Aggregated duplicate producto_id exceeding stock (3 + 3 = 6 > 5) MUST fail with ValidationException
        try {
            $ventaService->crear(new VentaCreateDTO(
                cliente_id: $cliente->id,
                empresa_id: $empresa->id,
                sucursal_id: $sucursal->id,
                usuario_id: $usuario->id,
                fecha_venta: now()->toDateString(),
                tipo_comprobante: 'factura',
                almacen_id: $almacen->id,
                forma_pago_id: $formaPago->id,
                tipo_pago: 'Credito',
                estado: 'Completada',
                detalles: [
                    ['producto_id' => $producto->id, 'cantidad' => 3, 'precio_unitario' => 500000, 'porcentaje_impuesto' => 13],
                    ['producto_id' => $producto->id, 'cantidad' => 3, 'precio_unitario' => 500000, 'porcentaje_impuesto' => 13],
                ],
                plazo_credito_dias: 30,
            ));
            $this->fail('Insufficient aggregated stock must be rejected.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('stock', $e->errors());
        }

        // 2. Valid credit sale (2 units @ 500,000 + 13% IVA = 1,130,000)
        $venta = $ventaService->crear(new VentaCreateDTO(
            cliente_id: $cliente->id,
            empresa_id: $empresa->id,
            sucursal_id: $sucursal->id,
            usuario_id: $usuario->id,
            fecha_venta: now()->toDateString(),
            tipo_comprobante: 'factura',
            almacen_id: $almacen->id,
            forma_pago_id: $formaPago->id,
            tipo_pago: 'Credito',
            estado: 'Completada',
            detalles: [
                ['producto_id' => $producto->id, 'cantidad' => 2, 'precio_unitario' => 500000, 'porcentaje_impuesto' => 13],
            ],
            plazo_credito_dias: 30,
        ));

        // Verify atomic artifacts: Stock (5 - 2 = 3), SalidaInventario, CxC, Asiento Mayorizado, ComprobanteElectronicoFe + lines + EnviarComprobanteJob
        $inv = InventarioProducto::where('almacen_id', $almacen->id)->where('producto_id', $producto->id)->firstOrFail();
        $this->assertEquals(3.0, (float) $inv->stock_actual);
        $this->assertSame(1, SalidaInventario::withoutGlobalScopes()->where('venta_id', $venta->id)->count());

        $cxc = CuentaPorCobrar::withoutGlobalScopes()->where('venta_id', $venta->id)->first();
        $this->assertNotNull($cxc);
        $this->assertEquals(1130000.0, (float) $cxc->monto_original);

        $asiento = AsientoContable::withoutGlobalScopes()->where('origen', 'Venta')->where('documento_origen_id', $venta->id)->first();
        $this->assertNotNull($asiento);
        $this->assertSame('Mayorizado', $asiento->estado);
        $this->assertEquals(1130000.0, (float) $asiento->total_debe);

        $fe = ComprobanteElectronicoFe::withoutGlobalScopes()->where('venta_id', $venta->id)->where('tipo_documento', '01')->first();
        $this->assertNotNull($fe);
        $this->assertSame('112340567', $fe->receptor_numero_identificacion);
        $this->assertSame(1, FeLineaDetalle::where('comprobante_id', $fe->id)->count());
        Bus::assertDispatched(EnviarComprobanteJob::class, 1);

        // 3. generarReportePdf() produces valid PDF binary with real totals
        $pdfBytes = $ventaService->generarReportePdf($empresa->id, ['estado' => $venta->estado_venta]);
        $this->assertStringStartsWith('%PDF-', $pdfBytes);
        $this->assertGreaterThan(500, strlen($pdfBytes));

        // 4. Idempotent anular(): restores stock (3 -> 5), cancels CxC, reverses Asiento, creates NC '03' referencing 50-digit clave
        $ventaService->anular($venta, 'Devolución total cliente');
        $ventaService->anular($venta, 'Segunda llamada idempotente'); // MUST be a no-op

        $this->assertEquals(5.0, (float) $inv->fresh()->stock_actual);
        $this->assertSame('Anulada', $cxc->fresh()->estado);
        $this->assertSame(1, AsientoContable::withoutGlobalScopes()->where('origen', 'reverso')->where('documento_origen_id', $asiento->id)->count());

        $ncs = ComprobanteElectronicoFe::withoutGlobalScopes()
            ->where('venta_id', $venta->id)
            ->where('tipo_documento', '03')
            ->get();
        $this->assertCount(1, $ncs);
        $ref = FeInformacionReferencia::where('comprobante_id', $ncs->first()->id)->first();
        $this->assertNotNull($ref);
        $this->assertSame($fe->clave, $ref->numero);
    }

    #[Test]
    public function movimiento_bancario_atomic_bcmath_and_empresa_index_tenant_isolation(): void
    {
        $this->seedRoles();
        $this->seedPermisos();
        $roleAdmin = Rol::where('nombre', 'Administrador')->first();
        if ($roleAdmin) {
            $this->assignAllPermissionsToRole($roleAdmin);
        }

        $admin = $this->createUsuario([], ['Administrador']);
        $empresa1 = $admin->empresa;
        $empresa2 = $this->createEmpresa(['nombre' => 'Competidor Privado S.A.', 'email' => 'competidor-f50@test.com']);

        // SEC-10: Tenant Admin GET /api/empresas MUST return ONLY their own 1 empresa
        $resAdmin = $this->authenticatedJson('GET', '/api/empresas', [], $admin);
        $resAdmin->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $empresa1->id);

        // Super Admin sees all empresas
        $superAdmin = $this->createSuperAdminUsuario(['empresa_id' => $empresa1->id]);
        \Illuminate\Support\Facades\Auth::forgetGuards();
        $resSuper = $this->authenticatedJson('GET', '/api/empresas', [], $superAdmin);
        $resSuper->assertOk();
        $this->assertGreaterThanOrEqual(2, count((array) $resSuper->json('data')));

        // MovimientoBancarioService bcmath + lockForUpdate + idempotent delete
        $cuenta = CuentaBancaria::createForTenant($empresa1->id, [
            'banco' => 'BCR',
            'numero_cuenta' => '12345678',
            'tipo_cuenta' => 'corriente',
            'moneda' => 'CRC',
            'saldo_actual' => '1000.10',
            'activa' => true,
        ]);

        $movService = new MovimientoBancarioService();
        $mov = $movService->crear([
            'cuenta_bancaria_id' => $cuenta->id,
            'fecha_movimiento' => now()->toDateString(),
            'tipo_movimiento' => 'deposito',
            'descripcion' => 'Depósito exacto',
            'monto' => '250.25',
        ], $empresa1->id);

        $this->assertSame('1250.35', number_format((float) $cuenta->fresh()->saldo_actual, 2, '.', ''));

        $movService->actualizar($mov, ['monto' => '300.00']);
        $this->assertSame('1300.10', number_format((float) $cuenta->fresh()->saldo_actual, 2, '.', ''));

        $this->assertTrue($movService->eliminar($mov));
        $this->assertFalse($movService->eliminar($mov)); // idempotent second delete
        $this->assertSame('1000.10', number_format((float) $cuenta->fresh()->saldo_actual, 2, '.', ''));
    }
}
