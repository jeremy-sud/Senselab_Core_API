<?php

declare(strict_types=1);

namespace Tests\Feature\Finance;

use App\Jobs\Hacienda\EnviarComprobanteJob;
use App\Models\AsientoContable;
use App\Models\Cabys;
use App\Models\Cliente;
use App\Models\ComprobanteElectronicoFe;
use App\Models\CuentaBancaria;
use App\Models\CuentaContable;
use App\Models\CuentaPorCobrar;
use App\Models\CuentaPorPagar;
use App\Models\Empresa;
use App\Models\FeCertificadoDigital;
use App\Models\Proveedor;
use App\Models\TipoCambioHistorial;
use App\Models\TipoCuenta;
use App\Models\Usuario;
use App\Services\AsientoContableService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * FASE 67.2: Certificación de:
 * - Replay de comprobantes FE en contingencia (`hacienda:replay-contingency`)
 * - Cierre contable anual automatizado (`POST /api/asientos-contables/cierre-anual`)
 * - Revaluación cambiaria NIC 21 (`POST /api/asientos-contables/revaluacion-cambiaria`)
 * - Sincronización incremental de catálogo CAByS (`cr:sync-cabys`)
 */
class YearEndCloseAndFxRevaluationTest extends TestCase
{
    use RefreshDatabase;

    private Empresa $empresa;
    private Usuario $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedRoles();
        $this->seedPermisos();
        $this->admin = $this->createAdminUsuario();
        $this->empresa = $this->admin->empresa;
        $this->empresa->makeCurrent();
    }

    #[Test]
    public function cierre_contable_anual_salda_cuentas_nominales_y_bloquea_periodo_cerrado(): void
    {
        $tipoActivo = TipoCuenta::create(['nombre' => 'Activo', 'naturaleza' => 'Deudora', 'activo' => true]);
        $tipoPatrimonio = TipoCuenta::create(['nombre' => 'Patrimonio', 'naturaleza' => 'Acreedora', 'activo' => true]);
        $tipoIngreso = TipoCuenta::create(['nombre' => 'Ingresos', 'naturaleza' => 'Acreedora', 'activo' => true]);
        $tipoGasto = TipoCuenta::create(['nombre' => 'Gastos', 'naturaleza' => 'Deudora', 'activo' => true]);

        $caja = CuentaContable::createForTenant($this->empresa->id, [
            'tipo_cuenta_id' => $tipoActivo->id, 'codigo' => '1-01-001', 'nombre' => 'Caja General',
            'permite_movimientos' => true, 'saldo_actual' => 0, 'activo' => true, 'eliminado' => false,
        ]);
        $resultadosAcum = CuentaContable::createForTenant($this->empresa->id, [
            'tipo_cuenta_id' => $tipoPatrimonio->id, 'codigo' => '3-02-001', 'nombre' => 'Resultados Acumulados',
            'permite_movimientos' => true, 'saldo_actual' => 0, 'activo' => true, 'eliminado' => false,
        ]);
        $ventas = CuentaContable::createForTenant($this->empresa->id, [
            'tipo_cuenta_id' => $tipoIngreso->id, 'codigo' => '4-01-001', 'nombre' => 'Ingresos por Ventas',
            'permite_movimientos' => true, 'saldo_actual' => 0, 'activo' => true, 'eliminado' => false,
        ]);
        $gastoAlquiler = CuentaContable::createForTenant($this->empresa->id, [
            'tipo_cuenta_id' => $tipoGasto->id, 'codigo' => '5-01-001', 'nombre' => 'Gasto Alquiler',
            'permite_movimientos' => true, 'saldo_actual' => 0, 'activo' => true, 'eliminado' => false,
        ]);

        $svc = app(AsientoContableService::class);
        $a1 = $svc->crear([
            'empresa_id' => $this->empresa->id, 'fecha_asiento' => '2026-06-15',
            'concepto' => 'Venta ejercicio 2026', 'usuario_id' => $this->admin->id,
            'detalles' => [
                ['cuenta_contable_id' => $caja->id, 'debe' => 500000.00, 'haber' => 0],
                ['cuenta_contable_id' => $ventas->id, 'debe' => 0, 'haber' => 500000.00],
            ],
        ]);
        $svc->mayorizar($a1);

        $a2 = $svc->crear([
            'empresa_id' => $this->empresa->id, 'fecha_asiento' => '2026-08-10',
            'concepto' => 'Alquiler ejercicio 2026', 'usuario_id' => $this->admin->id,
            'detalles' => [
                ['cuenta_contable_id' => $gastoAlquiler->id, 'debe' => 180000.00, 'haber' => 0],
                ['cuenta_contable_id' => $caja->id, 'debe' => 0, 'haber' => 180000.00],
            ],
        ]);
        $svc->mayorizar($a2);

        // 1. Preview no modifica BD
        $previewResp = $this->actingAs($this->admin, 'sanctum')
            ->postJson('/api/asientos-contables/cierre-anual', [
                'anio' => 2026,
                'preview' => true,
            ]);
        $previewResp->assertOk()
            ->assertJsonPath('data.total_ingresos', '500000.00')
            ->assertJsonPath('data.total_costos_y_gastos', '180000.00')
            ->assertJsonPath('data.utilidad_neta', '320000.00')
            ->assertJsonPath('data.asiento_id', null);

        // 2. Ejecución real crea asiento mayorizado y cierra período hasta 2026-12-31
        $closeResp = $this->actingAs($this->admin, 'sanctum')
            ->postJson('/api/asientos-contables/cierre-anual', [
                'anio' => 2026,
                'cuenta_resultados_acumulados_id' => $resultadosAcum->id,
                'cerrar_periodo' => true,
                'preview' => false,
            ]);

        $closeResp->assertCreated()
            ->assertJsonPath('data.utilidad_neta', '320000.00')
            ->assertJsonPath('data.periodo_cerrado_hasta', '2026-12-31');

        $asientoId = (int) $closeResp->json('data.asiento_id');
        $asientoCierre = AsientoContable::findOrFail($asientoId);
        $this->assertSame('Mayorizado', $asientoCierre->estado);
        $this->assertSame('CierreAnual', $asientoCierre->origen);

        // Saldo de ingresos y gastos quedó en 0.00; Resultados Acumulados en 320000.00
        $this->assertSame(0.0, (float) $ventas->fresh()->saldo_actual);
        $this->assertSame(0.0, (float) $gastoAlquiler->fresh()->saldo_actual);
        $this->assertSame(320000.0, (float) $resultadosAcum->fresh()->saldo_actual);

        // 3. Reintentar cerrar 2026 es rechazado con 409 (período cerrado)
        $this->actingAs($this->admin, 'sanctum')
            ->postJson('/api/asientos-contables/cierre-anual', [
                'anio' => 2026,
                'preview' => false,
            ])
            ->assertStatus(409);
    }

    #[Test]
    public function revaluacion_cambiaria_nic21_calcula_y_contabiliza_diferencial_cambiario_en_bcmath(): void
    {
        $tipoActivo = TipoCuenta::create(['nombre' => 'Activo', 'naturaleza' => 'Deudora', 'activo' => true]);
        $tipoPasivo = TipoCuenta::create(['nombre' => 'Pasivo', 'naturaleza' => 'Acreedora', 'activo' => true]);
        $tipoIngreso = TipoCuenta::create(['nombre' => 'Ingresos', 'naturaleza' => 'Acreedora', 'activo' => true]);
        $tipoGasto = TipoCuenta::create(['nombre' => 'Gastos', 'naturaleza' => 'Deudora', 'activo' => true]);

        $ctaCxc = CuentaContable::createForTenant($this->empresa->id, [
            'tipo_cuenta_id' => $tipoActivo->id, 'codigo' => '1-02-001', 'nombre' => 'Cuentas por Cobrar USD',
            'permite_movimientos' => true, 'saldo_actual' => 0, 'activo' => true, 'eliminado' => false,
        ]);
        $ctaCxp = CuentaContable::createForTenant($this->empresa->id, [
            'tipo_cuenta_id' => $tipoPasivo->id, 'codigo' => '2-01-001', 'nombre' => 'Cuentas por Pagar USD',
            'permite_movimientos' => true, 'saldo_actual' => 0, 'activo' => true, 'eliminado' => false,
        ]);
        $ctaGanancia = CuentaContable::createForTenant($this->empresa->id, [
            'tipo_cuenta_id' => $tipoIngreso->id, 'codigo' => '4-09-001', 'nombre' => 'Ganancia por Diferencial Cambiario',
            'permite_movimientos' => true, 'saldo_actual' => 0, 'activo' => true, 'eliminado' => false,
        ]);
        $ctaPerdida = CuentaContable::createForTenant($this->empresa->id, [
            'tipo_cuenta_id' => $tipoGasto->id, 'codigo' => '5-09-001', 'nombre' => 'Pérdida por Diferencial Cambiario',
            'permite_movimientos' => true, 'saldo_actual' => 0, 'activo' => true, 'eliminado' => false,
        ]);

        // Tipo de cambio histórico en Nov 2026: compra=500, venta=510
        TipoCambioHistorial::create([
            'fecha' => '2026-11-30', 'moneda_origen' => 'USD', 'moneda_destino' => 'CRC',
            'tasa_compra' => 500.00, 'tasa_venta' => 510.00, 'fuente' => 'BCCR',
        ]);
        // Tipo de cambio de cierre en Dic 2026: compra=520 (+20 por USD), venta=530 (+20 por USD)
        TipoCambioHistorial::create([
            'fecha' => '2026-12-31', 'moneda_origen' => 'USD', 'moneda_destino' => 'CRC',
            'tasa_compra' => 520.00, 'tasa_venta' => 530.00, 'fuente' => 'BCCR',
        ]);

        $cliente = Cliente::factory()->create(['empresa_id' => $this->empresa->id]);
        $proveedor = Proveedor::factory()->create(['empresa_id' => $this->empresa->id]);

        // CxC $1,000 USD emitida el 2026-11-30 → ganancia = 1000 * (520 - 500) = +20,000.00 CRC
        CuentaPorCobrar::createForTenant($this->empresa->id, [
            'cliente_id' => $cliente->id, 'numero_documento' => 'FAC-USD-001',
            'fecha_emision' => '2026-11-30', 'fecha_vencimiento' => '2027-01-15',
            'moneda' => 'USD', 'monto_original' => 1000.00, 'monto_pagado' => 0, 'monto_pendiente' => 1000.00,
            'estado' => 'Pendiente', 'activo' => true, 'eliminado' => false,
        ]);

        // CxP $400 USD emitida el 2026-11-30 → pérdida = 400 * (510 - 530) = -8,000.00 CRC
        CuentaPorPagar::createForTenant($this->empresa->id, [
            'proveedor_id' => $proveedor->id, 'numero_documento' => 'CXP-USD-001',
            'fecha_emision' => '2026-11-30', 'fecha_vencimiento' => '2027-01-15',
            'moneda' => 'USD', 'monto_original' => 400.00, 'monto_pagado' => 0, 'monto_pendiente' => 400.00,
            'estado' => 'Pendiente', 'activo' => true, 'eliminado' => false,
        ]);

        // Cuenta Bancaria USD $200 → ganancia = 200 * (520 - 500) = +4,000.00 CRC
        CuentaBancaria::createForTenant($this->empresa->id, [
            'banco' => 'BAC USD', 'numero_cuenta' => '1234567890', 'tipo_cuenta' => 'Corriente',
            'moneda' => 'USD', 'saldo_actual' => 200.00, 'activa' => true, 'eliminado' => false,
        ]);

        $resp = $this->actingAs($this->admin, 'sanctum')
            ->postJson('/api/asientos-contables/revaluacion-cambiaria', [
                'fecha_corte' => '2026-12-31',
                'moneda' => 'USD',
                'cuenta_ganancia_cambiaria_id' => $ctaGanancia->id,
                'cuenta_perdida_cambiaria_id' => $ctaPerdida->id,
                'cuenta_contrapartida_activo_id' => $ctaCxc->id,
                'cuenta_contrapartida_pasivo_id' => $ctaCxp->id,
                'preview' => false,
            ]);

        $resp->assertCreated()
            ->assertJsonPath('data.resumen.diferencial_cxc', '20000.00')
            ->assertJsonPath('data.resumen.diferencial_cxp', '-8000.00')
            ->assertJsonPath('data.resumen.diferencial_bancos', '4000.00')
            ->assertJsonPath('data.resumen.ganancia_cambiaria_total', '24000.00')
            ->assertJsonPath('data.resumen.perdida_cambiaria_total', '8000.00')
            ->assertJsonPath('data.resumen.diferencial_neto', '16000.00');

        $asientoId = (int) $resp->json('data.asiento_id');
        $asiento = AsientoContable::findOrFail($asientoId);
        $this->assertSame('Mayorizado', $asiento->estado);
        $this->assertSame('RevaluacionCambiaria', $asiento->origen);
    }

    #[Test]
    public function comando_replay_contingencia_reencola_solo_comprobantes_en_contingencia_con_certificado(): void
    {
        Queue::fake();

        $cert = FeCertificadoDigital::createForTenant($this->empresa->id, [
            'nombre' => 'Cert Replay', 'tipo' => 'p12', 'numero_serie' => 'RP-001',
            'emisor' => 'CA', 'sujeto' => 'CN=Test', 'ruta_archivo' => 'certs/test.p12',
            'password_encrypted' => 'pin', 'fecha_emision' => now()->subDay(),
            'fecha_vencimiento' => now()->addYear(), 'activo' => true, 'valido' => true, 'ambiente' => 'sandbox',
        ]);

        $contingencia = ComprobanteElectronicoFe::createForTenant($this->empresa->id, [
            'tipo_documento' => '01',
            'clave' => '50615032600310165432100100001010000000321212345678',
            'consecutivo' => '00100001010000000321',
            'fecha_emision' => now()->subHour(),
            'moneda' => 'CRC',
            'total_comprobante' => 11300.00,
            'estado' => 'contingencia',
            'situacion' => '2',
        ]);

        // Comprobante ya aceptado NO debe reencolarse
        ComprobanteElectronicoFe::createForTenant($this->empresa->id, [
            'tipo_documento' => '01',
            'clave' => '50615032600310165432100100001010000000322112345678',
            'consecutivo' => '00100001010000000322',
            'fecha_emision' => now()->subHour(),
            'moneda' => 'CRC',
            'total_comprobante' => 11300.00,
            'estado' => 'aceptado',
            'situacion' => '1',
        ]);

        $this->artisan('hacienda:replay-contingency', ['--empresa' => $this->empresa->id])
            ->assertSuccessful();

        Queue::assertPushed(EnviarComprobanteJob::class, 1);
        $this->assertSame('pendiente', $contingencia->fresh()->estado);
        $this->assertNotNull($cert->id);
    }

    #[Test]
    public function comando_cr_sync_cabys_hidrata_catalogo_local_desde_api_hacienda(): void
    {
        Http::fake([
            'https://api.hacienda.go.cr/fe/cabys*' => Http::response([
                'total' => 1,
                'cabys' => [
                    [
                        'codigo' => '8314100000000',
                        'descripcion' => 'Servicios de diseño y desarrollo de software',
                        'impuesto' => 13,
                        'categorias' => ['Servicios empresariales'],
                    ],
                ],
            ], 200),
        ]);

        $this->artisan('cr:sync-cabys', ['--query' => 'software', '--limit' => 5])
            ->assertSuccessful();

        $this->assertTrue(
            Cabys::where('codigo', '8314100000000')->exists()
        );
    }
}
