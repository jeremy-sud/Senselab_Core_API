<?php

declare(strict_types=1);

namespace Tests\Feature\Finance;

use App\Events\PagoRecibidoEvent;
use App\Exceptions\BusinessException;
use App\Exceptions\ContabilidadException;
use App\Models\AsientoContable;
use App\Models\Cliente;
use App\Models\ComprobanteElectronicoFe;
use App\Models\ComprobanteRecibidoElectronico;
use App\Models\Configuracion;
use App\Models\CuentaBancaria;
use App\Models\CuentaContable;
use App\Models\CuentaPorCobrar;
use App\Models\CuentaPorPagar;
use App\Models\DeclaracionTributaria;
use App\Models\ExtractoBancarioLinea;
use App\Models\MovimientoBancario;
use App\Models\OrdenCompra;
use App\Models\Proveedor;
use App\Models\TipoCuenta;
use App\Models\Venta;
use App\Services\AsientoContableService;
use App\Services\ConciliacionBancariaService;
use App\Services\CuentaPorCobrarService;
use App\Services\CuentaPorPagarService;
use App\Services\PagoCuentaCobrarService;
use App\Services\PagoCuentaPagarService;
use App\Services\PagoService;
use App\Services\TaxReportingService;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\Event;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class FinancialIntegrityHardeningTest extends TestCase
{
    #[Test]
    public function payments_keep_exact_monto_pendiente_reject_overpayment_and_revert_cleanly(): void
    {
        Event::fake([PagoRecibidoEvent::class]);

        $empresa = $this->createEmpresa();
        $usuario = $this->createUsuario(['empresa_id' => $empresa->id]);
        $this->actingAs($usuario);

        $cliente = Cliente::factory()->create(['empresa_id' => $empresa->id]);
        $proveedor = Proveedor::factory()->create(['empresa_id' => $empresa->id]);
        $formaPago = $this->getFormaPago();

        $cxcService = new CuentaPorCobrarService();
        $cxpService = new CuentaPorPagarService();
        $pagoService = new PagoService();
        $pagoCxcService = new PagoCuentaCobrarService();
        $pagoCxpService = new PagoCuentaPagarService();

        $cxc = $cxcService->crear([
            'cliente_id' => $cliente->id,
            'numero_documento' => 'CXC-F49-1',
            'fecha_emision' => now()->toDateString(),
            'fecha_vencimiento' => now()->addDays(30)->toDateString(),
            'moneda' => 'CRC',
            'monto_original' => '1000.55',
            'monto_pagado' => '0.00',
            'estado' => 'Pendiente',
        ]);

        // Direct balance tampering via actualizar() MUST be stripped
        $cxcService->actualizar($cxc, [
            'monto_original' => '1.00',
            'monto_pagado' => '999.00',
            'monto_pendiente' => '0.00',
            'observaciones' => 'Nota válida',
        ]);
        $cxc->refresh();
        $this->assertSame('1000.55', number_format((float) $cxc->monto_original, 2, '.', ''));
        $this->assertSame('0.00', number_format((float) $cxc->monto_pagado, 2, '.', ''));
        $this->assertSame('1000.55', number_format((float) $cxc->monto_pendiente, 2, '.', ''));
        $this->assertSame('Nota válida', $cxc->observaciones);

        // Partial payment
        $pago1 = $pagoCxcService->crear([
            'cuenta_por_cobrar_id' => $cxc->id,
            'forma_pago_id' => $formaPago->id,
            'fecha_pago' => now()->toDateString(),
            'monto_pago' => '400.25',
            'moneda' => 'CRC',
        ]);
        $cxc->refresh();
        $this->assertSame('400.25', number_format((float) $cxc->monto_pagado, 2, '.', ''));
        $this->assertSame('600.30', number_format((float) $cxc->monto_pendiente, 2, '.', ''));
        $this->assertSame('Pagada Parcialmente', $cxc->estado);

        // Overpayment rejected with 422 BusinessException
        try {
            $pagoCxcService->crear([
                'cuenta_por_cobrar_id' => $cxc->id,
                'forma_pago_id' => $formaPago->id,
                'fecha_pago' => now()->toDateString(),
                'monto_pago' => '600.31',
                'moneda' => 'CRC',
            ]);
            $this->fail('Overpayment must be rejected.');
        } catch (BusinessException $e) {
            $this->assertSame(422, $e->getHttpStatusCode());
        }

        // Exact remaining payment marks Pagada Totalmente with 0.00 pending
        $pago2 = $pagoCxcService->crear([
            'cuenta_por_cobrar_id' => $cxc->id,
            'forma_pago_id' => $formaPago->id,
            'fecha_pago' => now()->toDateString(),
            'monto_pago' => '600.30',
            'moneda' => 'CRC',
        ]);
        $cxc->refresh();
        $this->assertSame('1000.55', number_format((float) $cxc->monto_pagado, 2, '.', ''));
        $this->assertSame('0.00', number_format((float) $cxc->monto_pendiente, 2, '.', ''));
        $this->assertSame('Pagada Totalmente', $cxc->estado);

        // Deleting both payments reverts estado back to Pendiente and double-delete is idempotent
        $this->assertTrue($pagoCxcService->eliminar($pago2));
        $this->assertFalse($pagoCxcService->eliminar($pago2)); // idempotent second call
        $this->assertTrue($pagoCxcService->eliminar($pago1));
        $cxc->refresh();
        $this->assertSame('0.00', number_format((float) $cxc->monto_pagado, 2, '.', ''));
        $this->assertSame('1000.55', number_format((float) $cxc->monto_pendiente, 2, '.', ''));
        $this->assertSame('Pendiente', $cxc->estado);

        // Overdue CxP reverts to 'Vencida' when payment is deleted + PagoService overpayment blocked
        $cxp = $cxpService->crear([
            'proveedor_id' => $proveedor->id,
            'numero_documento' => 'CXP-F49-1',
            'fecha_emision' => now()->subDays(45)->toDateString(),
            'fecha_vencimiento' => now()->subDays(5)->toDateString(),
            'moneda' => 'CRC',
            'monto_original' => '500.00',
            'monto_pagado' => '0.00',
            'estado' => 'Vencida',
        ]);

        $cxpService->actualizar($cxp, ['monto_original' => '1.00', 'monto_pendiente' => '0.00']);
        $this->assertSame('500.00', number_format((float) $cxp->fresh()->monto_original, 2, '.', ''));

        $pagoGen = $pagoService->crear([
            'empresa_id' => $empresa->id,
            'forma_pago_id' => $formaPago->id,
            'fecha_pago' => now()->toDateTimeString(),
            'monto' => '500.00',
            'estado' => 'pendiente',
            'moneda' => 'CRC',
            'cuenta_por_pagar_id' => $cxp->id,
        ]);
        $this->assertSame('Pagada Totalmente', $cxp->fresh()->estado);
        $this->assertSame('0.00', number_format((float) $cxp->fresh()->monto_pendiente, 2, '.', ''));

        // Reversing pagoGen restores overdue CxP to 'Vencida'
        $this->assertTrue($pagoService->eliminar($pagoGen));
        $this->assertFalse($pagoService->eliminar($pagoGen));
        $cxp->refresh();
        $this->assertSame('Vencida', $cxp->estado);
        $this->assertSame('500.00', number_format((float) $cxp->monto_pendiente, 2, '.', ''));

        // PagoCuentaPagarService also rejects <= 0
        $this->expectException(BusinessException::class);
        $pagoCxpService->crear([
            'cuenta_por_pagar_id' => $cxp->id,
            'forma_pago_id' => $formaPago->id,
            'fecha_pago' => now()->toDateString(),
            'monto_pago' => '0.00',
            'moneda' => 'CRC',
        ]);
    }

    #[Test]
    public function asiento_contable_enforces_sequences_immutability_closed_periods_and_reversar(): void
    {
        $empresa = $this->createEmpresa();
        $otraEmpresa = $this->createEmpresa(['email' => 'otro-tenant-f49@test.com']);
        $usuario = $this->createUsuario(['empresa_id' => $empresa->id]);

        $tipo = TipoCuenta::firstOrCreate(['nombre' => 'Activo F49'], ['naturaleza' => 'Deudora', 'activo' => true]);
        $cuentaPadre = CuentaContable::createForTenant($empresa->id, [
            'tipo_cuenta_id' => $tipo->id,
            'codigo' => '1-01',
            'nombre' => 'Activo Corriente (Padre)',
            'nivel' => 2,
            'permite_movimientos' => false,
            'activo' => true,
        ]);
        $cuentaCaja = CuentaContable::createForTenant($empresa->id, [
            'tipo_cuenta_id' => $tipo->id,
            'codigo' => '1-01-01',
            'nombre' => 'Caja',
            'nivel' => 3,
            'permite_movimientos' => true,
            'activo' => true,
        ]);
        $cuentaBancos = CuentaContable::createForTenant($empresa->id, [
            'tipo_cuenta_id' => $tipo->id,
            'codigo' => '1-01-02',
            'nombre' => 'Bancos',
            'nivel' => 3,
            'permite_movimientos' => true,
            'activo' => true,
        ]);
        $cuentaAjena = CuentaContable::createForTenant($otraEmpresa->id, [
            'tipo_cuenta_id' => $tipo->id,
            'codigo' => '1-01-99',
            'nombre' => 'Cuenta Otro Tenant',
            'nivel' => 3,
            'permite_movimientos' => true,
            'activo' => true,
        ]);
        $this->assertSame($otraEmpresa->id, (int) $cuentaAjena->empresa_id);

        $this->actingAs($usuario);

        $service = new AsientoContableService();

        // Rejects non-leaf parent account
        try {
            $service->crear([
                'empresa_id' => $empresa->id,
                'fecha_asiento' => '2026-10-15',
                'concepto' => 'Cuenta padre inválida',
                'detalles' => [
                    ['cuenta_contable_id' => $cuentaPadre->id, 'debe' => '100.00', 'haber' => '0.00'],
                    ['cuenta_contable_id' => $cuentaBancos->id, 'debe' => '0.00', 'haber' => '100.00'],
                ],
            ]);
            $this->fail('Parent account must be rejected.');
        } catch (ContabilidadException $e) {
            $this->assertSame(422, $e->getHttpStatusCode());
        }

        // Rejects cross-tenant account
        try {
            $service->crear([
                'empresa_id' => $empresa->id,
                'fecha_asiento' => '2026-10-15',
                'concepto' => 'Cuenta ajena inválida',
                'detalles' => [
                    ['cuenta_contable_id' => $cuentaAjena->id, 'debe' => '100.00', 'haber' => '0.00'],
                    ['cuenta_contable_id' => $cuentaBancos->id, 'debe' => '0.00', 'haber' => '100.00'],
                ],
            ]);
            $this->fail('Cross-tenant account must be rejected.');
        } catch (ContabilidadException $e) {
            $this->assertSame(422, $e->getHttpStatusCode());
        }

        // Creating strips injected 'estado' => 'Mayorizado' and uses fecha_asiento year in sequence
        $asiento = $service->crear([
            'empresa_id' => $empresa->id,
            'fecha_asiento' => '2025-11-20',
            'concepto' => 'Depósito bancario',
            'estado' => 'Mayorizado',
            'detalles' => [
                ['cuenta_contable_id' => $cuentaBancos->id, 'debe' => '125000.50', 'haber' => '0.00', 'descripcion' => 'Ingreso banco'],
                ['cuenta_contable_id' => $cuentaCaja->id, 'debe' => '0.00', 'haber' => '125000.50', 'descripcion' => 'Salida caja'],
            ],
        ]);

        $this->assertSame('Borrador', $asiento->estado);
        $this->assertSame('ASI-2025-000001', $asiento->numero_asiento);

        // Mayorizar succeeds and makes asiento immutable (409 on update & delete)
        $mayorizado = $service->mayorizar($asiento);
        $this->assertSame('Mayorizado', $mayorizado->estado);

        try {
            $service->actualizar($mayorizado, ['concepto' => 'Mutación ilegal']);
            $this->fail('Updating Mayorizado asiento must throw 409.');
        } catch (ContabilidadException $e) {
            $this->assertSame(409, $e->getHttpStatusCode());
        }

        try {
            $service->eliminar($mayorizado);
            $this->fail('Deleting Mayorizado asiento must throw 409.');
        } catch (ContabilidadException $e) {
            $this->assertSame(409, $e->getHttpStatusCode());
        }

        // reversar() creates balanced contra-asiento with swapped debe <-> haber
        $reverso = $service->reversar($mayorizado, 'Error de digitación', '2026-12-01');
        $this->assertSame('Mayorizado', $reverso->estado);
        $this->assertSame('reverso', $reverso->origen);
        $this->assertSame($mayorizado->id, $reverso->documento_origen_id);
        $this->assertSame('ASI-2026-000001', $reverso->numero_asiento);
        $this->assertSame('125000.50', number_format((float) $reverso->total_debe, 2, '.', ''));
        $this->assertSame('125000.50', number_format((float) $reverso->total_haber, 2, '.', ''));

        $lineaCajaReverso = $reverso->detalles->firstWhere('cuenta_contable_id', $cuentaCaja->id);
        $this->assertSame('125000.50', number_format((float) $lineaCajaReverso->debe, 2, '.', ''));
        $this->assertSame('0.00', number_format((float) $lineaCajaReverso->haber, 2, '.', ''));

        // Double reversal blocked with 409
        try {
            $service->reversar($mayorizado);
            $this->fail('Double reversal must throw 409.');
        } catch (ContabilidadException $e) {
            $this->assertSame(409, $e->getHttpStatusCode());
        }

        // Closed accounting period blocks new entries with 409
        Configuracion::createForTenant($empresa->id, [
            'clave' => 'contabilidad.periodo_cerrado_hasta',
            'valor' => '2026-06-30',
            'tipo_dato' => Configuracion::TIPO_STRING,
            'activo' => true,
        ]);

        try {
            $service->crear([
                'empresa_id' => $empresa->id,
                'fecha_asiento' => '2026-06-15',
                'concepto' => 'Asiento en período cerrado',
                'detalles' => [
                    ['cuenta_contable_id' => $cuentaBancos->id, 'debe' => '1000.00', 'haber' => '0.00'],
                    ['cuenta_contable_id' => $cuentaCaja->id, 'debe' => '0.00', 'haber' => '1000.00'],
                ],
            ]);
            $this->fail('Closed period entry must throw 409.');
        } catch (ContabilidadException $e) {
            $this->assertSame(409, $e->getHttpStatusCode());
        }
    }

    #[Test]
    public function d104_multicurrency_no_oc_credit_carryforward_and_d151_csv_injection_neutralization(): void
    {
        $empresa = $this->createEmpresa();
        $usuario = $this->createUsuario(['empresa_id' => $empresa->id]);
        $sucursal = $this->createSucursal($empresa);
        $proveedor = Proveedor::factory()->create(['empresa_id' => $empresa->id]);
        $clienteMalicioso = Cliente::factory()->create([
            'empresa_id' => $empresa->id,
            'nombre' => '=CMD|\' /C calc\'!A0',
            'apellidos' => 'Malicioso',
            'numero_identificacion' => '3-101-888777',
        ]);
        $clienteFe = Cliente::factory()->create([
            'empresa_id' => $empresa->id,
            'nombre' => 'Cliente Electronico',
            'numero_identificacion' => '3-101-777666',
        ]);

        // Previous period (2026-09) left a ₡10,000 saldo a favor
        DeclaracionTributaria::createForTenant($empresa->id, [
            'tipo_declaracion' => 'D104',
            'periodo_fiscal' => '2026-09',
            'fecha_inicio_periodo' => '2026-09-01',
            'fecha_fin_periodo' => '2026-09-30',
            'monto_base_imponible' => '0.00',
            'monto_impuesto' => '0.00',
            'monto_debitos' => '0.00',
            'monto_creditos' => '10000.00',
            'monto_a_pagar' => '0.00',
            'monto_a_favor' => '10000.00',
            'estado' => 'presentada',
        ]);

        // USD FE accepted: $1,000 net + $130 IVA at 510.00000 CRC/USD => base 510,000 + IVA 66,300
        ComprobanteElectronicoFe::createForTenant($empresa->id, [
            'tipo_documento' => '01',
            'clave' => '50610102600310155511100100001010000000010100000001',
            'consecutivo' => '00100001010000000010',
            'fecha_emision' => '2026-10-10 09:00:00',
            'receptor_nombre' => 'Cliente USD',
            'receptor_tipo_identificacion' => '02',
            'receptor_numero_identificacion' => '3101123456',
            'condicion_venta' => '01',
            'moneda' => 'USD',
            'tipo_cambio' => '510.00000',
            'total_gravado' => '1000.00000',
            'total_exento' => '100.00000',
            'total_exonerado' => '50.00000',
            'total_no_sujeto' => '25.00000',
            'total_venta' => '1175.00000',
            'total_venta_neta' => '1175.00000',
            'total_impuesto' => '130.00000',
            'total_comprobante' => '1305.00000',
            'estado' => 'aceptado',
        ]);

        // Exportación FEE ('09') accepted: $200 at 510 => 102,000 CRC in ventas_exportacion_base
        ComprobanteElectronicoFe::createForTenant($empresa->id, [
            'tipo_documento' => '09',
            'clave' => '50611102600310155511100100001090000000011100000002',
            'consecutivo' => '00100001090000000011',
            'fecha_emision' => '2026-10-11 09:00:00',
            'receptor_nombre' => 'Foreign Client LLC',
            'receptor_tipo_identificacion' => '05',
            'receptor_numero_identificacion' => 'US998877',
            'condicion_venta' => '01',
            'moneda' => 'USD',
            'tipo_cambio' => '510.00000',
            'total_venta' => '200.00000',
            'total_venta_neta' => '200.00000',
            'total_impuesto' => '0.00000',
            'total_comprobante' => '200.00000',
            'estado' => 'aceptado',
        ]);

        // Received FE with condicion_impuesto='02' (partial credit: only 15,000 of 30,000 IVA creditable)
        ComprobanteRecibidoElectronico::createForTenant($empresa->id, [
            'proveedor_id' => $proveedor->id,
            'clave_numerica' => '50615102600310199944400100001010000000015100000003',
            'fecha_emision' => '2026-10-15',
            'tipo_documento' => '01',
            'numero_cedula_emisor' => '3101999444',
            'nombre_emisor' => 'Proveedor Parcial',
            'monto_total' => '260000.00',
            'monto_impuesto' => '30000.00',
            'monto_impuesto_acreditable' => '15000.00',
            'moneda' => 'CRC',
            'tipo_cambio' => '1.00000',
            'condicion_impuesto' => '02',
            'estado_validacion' => 'Aceptado',
            'mensaje_hacienda' => 'Aceptado',
        ]);

        // Received FE with condicion_impuesto='04' (gasto corriente no genera crédito => 0 IVA)
        ComprobanteRecibidoElectronico::createForTenant($empresa->id, [
            'proveedor_id' => $proveedor->id,
            'clave_numerica' => '50616102600310199944400100001010000000016100000004',
            'fecha_emision' => '2026-10-16',
            'tipo_documento' => '01',
            'numero_cedula_emisor' => '3101999444',
            'nombre_emisor' => 'Proveedor Gasto No Acreditable',
            'monto_total' => '113000.00',
            'monto_impuesto' => '13000.00',
            'moneda' => 'CRC',
            'tipo_cambio' => '1.00000',
            'condicion_impuesto' => '04',
            'estado_validacion' => 'Aceptado',
            'mensaje_hacienda' => 'Aceptado',
        ]);

        // OrdenCompra MUST NOT contribute IVA credit even if requested
        OrdenCompra::createForTenant($empresa->id, [
            'proveedor_id' => $proveedor->id,
            'usuario_id' => $usuario->id,
            'numero_orden' => 'OC-F49-NOIVA',
            'fecha_orden' => '2026-10-18',
            'moneda' => 'CRC',
            'subtotal' => '500000.00',
            'impuesto_total' => '65000.00',
            'total_orden' => '565000.00',
            'estado' => 'recibida_completa',
        ]);

        $taxService = new TaxReportingService();
        $d104 = $taxService->generarD104($empresa->id, 2026, 10, guardarBorrador: false, incluirOrdenesCompra: true);

        // Débito = 66,300; Crédito = 15,000; Saldo a favor anterior = 10,000 => A pagar = 41,300
        $this->assertEquals(510000.0, $d104['debito_fiscal']['ventas_gravadas_base']);
        $this->assertEquals(51000.0, $d104['debito_fiscal']['ventas_exentas_base']);
        $this->assertEquals(25500.0, $d104['debito_fiscal']['ventas_exoneradas_base']);
        $this->assertEquals(12750.0, $d104['debito_fiscal']['ventas_no_sujetas_base']);
        $this->assertEquals(102000.0, $d104['debito_fiscal']['ventas_exportacion_base']);
        $this->assertEquals(66300.0, $d104['liquidacion']['iva_debito_fiscal']);
        $this->assertEquals(15000.0, $d104['liquidacion']['iva_credito_fiscal']);
        $this->assertEquals(10000.0, $d104['liquidacion']['saldo_a_favor_anterior']);
        $this->assertEquals(41300.0, $d104['liquidacion']['monto_a_pagar']);
        $this->assertFalse($d104['credito_fiscal']['fuentes']['ordenes_compra_b2b']['incluido']);

        // guardarBorrador() on already 'presentada' period (2026-09) MUST throw 409
        try {
            $taxService->generarD104($empresa->id, 2026, 9, guardarBorrador: true);
            $this->fail('Overwriting presentada D-104 must throw 409.');
        } catch (ContabilidadException $e) {
            $this->assertSame(409, $e->getHttpStatusCode());
        }

        // D-151: non-FE sale with formula-injection client name IS reported & neutralized; FE-backed sale IS excluded!
        Venta::createForTenant($empresa->id, [
            'sucursal_id' => $sucursal->id,
            'cliente_id' => $clienteMalicioso->id,
            'usuario_id' => $usuario->id,
            'forma_pago_id' => $this->getFormaPago()->id,
            'fecha_venta' => '2026-05-10',
            'tipo_comprobante' => 'recibo',
            'moneda' => 'CRC',
            'subtotal_bruto_total' => '3000000.00',
            'subtotal_neto_total' => '3000000.00',
            'monto_impuesto_total' => '0.00',
            'monto_total_venta' => '3000000.00',
            'estado_venta' => 'Completada',
        ]);

        // FE-backed sale MUST be excluded from D-151 per DGT-R-071-2019
        Venta::createForTenant($empresa->id, [
            'sucursal_id' => $sucursal->id,
            'cliente_id' => $clienteFe->id,
            'usuario_id' => $usuario->id,
            'forma_pago_id' => $this->getFormaPago()->id,
            'fecha_venta' => '2026-05-12',
            'tipo_comprobante' => 'factura',
            'clave_numerica_hacienda' => '50612052600310155511100100001010000000099100000009',
            'estado_hacienda' => 'aceptado',
            'moneda' => 'CRC',
            'subtotal_bruto_total' => '5000000.00',
            'subtotal_neto_total' => '5000000.00',
            'monto_impuesto_total' => '650000.00',
            'monto_total_venta' => '5650000.00',
            'estado_venta' => 'Completada',
        ]);

        $d151 = $taxService->generarD151($empresa->id, 2026, TaxReportingService::D151_DEFAULT_THRESHOLD_CRC, [
            [
                'codigo_operacion' => 'SP',
                'tipo_identificacion' => '01',
                'numero_identificacion' => '1-1111-2222',
                'nombre' => '+Profesional Honorarios',
                'monto_neto' => '65000.00',
            ],
            [
                'codigo_operacion' => 'SP',
                'tipo_identificacion' => '01',
                'numero_identificacion' => '1-3333-4444',
                'nombre' => 'Debajo Umbral 50k',
                'monto_neto' => '45000.00',
            ],
        ]);

        // Only non-FE client reported; FE client excluded; SP >= 50k reported, < 50k excluded
        $this->assertSame(1, $d151['resumen']['clientes_reportables']);
        $this->assertSame(1, $d151['resumen']['servicios_reportables']);
        $this->assertSame('3-101-888777', $d151['clientes'][0]['numero_identificacion']);
        $this->assertSame('1-1111-2222', $d151['servicios_especificos'][0]['numero_identificacion']);

        // CSV injection neutralized with leading apostrophe
        $csv = $taxService->exportarD151Csv($d151);
        $this->assertStringContainsString("'=CMD|", $csv);
        $this->assertStringContainsString("'+Profesional Honorarios", $csv);
        $this->assertStringNotContainsString('3-101-777666', $csv);
    }

    #[Test]
    public function bank_reconciliation_separates_extract_lines_parses_cr_decimals_dates_and_enforces_direction_and_tenancy(): void
    {
        $empresa = $this->createEmpresa();
        $otraEmpresa = $this->createEmpresa(['email' => 'banco-otro@test.com']);
        $usuario = $this->createUsuario(['empresa_id' => $empresa->id]);

        $cuenta = CuentaBancaria::createForTenant($empresa->id, [
            'banco' => 'BAC San José',
            'numero_cuenta' => '909887766',
            'iban' => 'CR05010200009098877661',
            'tipo_cuenta' => 'corriente',
            'moneda' => 'CRC',
            'saldo_actual' => '150000.00', // Includes a post-cutoff +50,000 movement on 2026-12-20
            'activa' => true,
        ]);

        $service = new ConciliacionBancariaService();

        // Format parsers: CR decimal without thousands dot + d/m/Y H:i
        $this->assertSame('1250.50', $service->normalizarMonto('1250,50'));
        $this->assertSame('1250.50', $service->normalizarMonto('₡1.250,50'));
        $this->assertSame('2026-12-09', $service->normalizarFecha('09/12/2026 14:30'));
        $this->assertSame('2026-12-09', $service->normalizarFecha('09/12/2026 14:30:59'));

        // Import CSV stores ONLY in extractos_bancarios_lineas (0 rows in movimientos_bancarios -> NO self-matching!)
        $csv = implode("\n", [
            'fecha;referencia;descripcion;credito;debito',
            '09/12/2026 14:30;SINPE-CR1;Pago cliente CR;1250,50;0',
            '09/12/2026 14:35;;Comision repetida;0;500,00',
            '09/12/2026 14:35;;Comision repetida;0;500,00',
        ]);

        $import1 = $service->importarExtractoCsv($empresa->id, $cuenta->id, 'BAC', $csv);
        $this->assertSame(3, $import1['importadas']);
        $this->assertSame(0, $import1['duplicadas']);
        $this->assertSame(3, ExtractoBancarioLinea::withoutGlobalScopes()->where('cuenta_bancaria_id', $cuenta->id)->count());
        $this->assertSame(0, MovimientoBancario::withoutGlobalScopes()->where('cuenta_bancaria_id', $cuenta->id)->count());

        // Re-importing same CSV detects all 3 as duplicates via line_seq hash
        $import2 = $service->importarExtractoCsv($empresa->id, $cuenta->id, 'BAC', $csv);
        $this->assertSame(0, $import2['importadas']);
        $this->assertSame(3, $import2['duplicadas']);

        // Book movement with SAME reference 'SINPE-CR1' and SAME amount '1250.50' but OPPOSITE direction (debito) MUST NOT match Pass 1!
        $movOpuesto = MovimientoBancario::createForTenant($empresa->id, [
            'cuenta_bancaria_id' => $cuenta->id,
            'fecha_movimiento' => '2026-12-09',
            'tipo_movimiento' => 'transferencia_salida',
            'numero_referencia' => 'SINPE-CR1',
            'descripcion' => 'Salida con misma ref (dirección opuesta)',
            'monto' => '1250.50',
            'conciliado' => false,
        ]);

        // Post-cutoff movement (Dec 20) -> historical book balance at Dec 15 MUST be 150,000 - 50,000 = 100,000!
        MovimientoBancario::createForTenant($empresa->id, [
            'cuenta_bancaria_id' => $cuenta->id,
            'fecha_movimiento' => '2026-12-20',
            'tipo_movimiento' => 'deposito',
            'numero_referencia' => 'POST-CUTOFF',
            'descripcion' => 'Movimiento posterior al cierre',
            'monto' => '50000.00',
            'conciliado' => false,
        ]);

        $res = $service->ejecutarConciliacion(
            $empresa->id,
            $cuenta->id,
            'BAC',
            null, // read directly from extractos_bancarios_lineas
            null,
            100000.00,
            '2026-12-01',
            '2026-12-15',
            $usuario->id
        );

        $this->assertSame(0, $res['estadisticas']['total_conciliados']);
        $this->assertFalse((bool) $movOpuesto->fresh()->conciliado);
        $this->assertEquals(100000.0, $res['estadisticas']['saldo_libros']);
        $this->assertEquals(0.0, $res['estadisticas']['diferencia']);

        // conciliarManual() rejects cross-tenant asiento_contable_id
        $usuarioOtro = $this->createUsuario(['empresa_id' => $otraEmpresa->id]);
        $asientoAjeno = AsientoContable::createForTenant($otraEmpresa->id, [
            'usuario_id' => $usuarioOtro->id,
            'numero_asiento' => 'ASI-EXT-001',
            'fecha_asiento' => '2026-12-09',
            'concepto' => 'Asiento de otra empresa',
            'total_debe' => '1250.50',
            'total_haber' => '1250.50',
            'estado' => 'Mayorizado',
        ]);

        $this->expectException(ModelNotFoundException::class);
        $service->conciliarManual($empresa->id, $movOpuesto->id, $asientoAjeno->id, 'Intento IDOR');
    }
}
