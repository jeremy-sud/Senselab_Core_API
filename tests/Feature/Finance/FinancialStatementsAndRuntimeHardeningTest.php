<?php

declare(strict_types=1);

namespace Tests\Feature\Finance;

use App\DTOs\API\ReportFilterDTO;
use App\Listeners\Octane\ResetSenselabRequestState;
use App\Models\AsientoContable;
use App\Models\Cliente;
use App\Models\CuentaContable;
use App\Models\DetalleAsiento;
use App\Models\Empresa;
use App\Models\Producto;
use App\Models\Subscription;
use App\Models\TipoCuenta;
use App\Models\Usuario;
use App\Services\AI\ChatbotService;
use App\Services\AI\CreditScoringService;
use App\Services\AsientoContableService;
use App\Services\DetalleAsientoService;
use App\Services\ReportExportService;
use App\Services\ReportingService;
use App\Services\TenantSubscriptionService;
use App\Support\Database\SchemaColumnCache;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Certificación FASE 66 (Bloque 9 — v6.4.0):
 * - Estado de Resultados con asientos 'Mayorizado' + exclusión de eliminados
 * - Balance General histórico exacto a `fechaFin` + actualización de `saldo_actual`
 * - DetalleAsientoService (`fecha_asiento` sin SQL 500 + precisión bcmath)
 * - Exportaciones PDF/CSV S3-safe con vistas Blade reales y sanitización CSV-Injection
 * - Octane `CreditScoringService` reset, `SchemaColumnCache`, Regla 4 en `TenantSubscriptionService` y Chatbot `search`
 */
class FinancialStatementsAndRuntimeHardeningTest extends TestCase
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
    public function estado_resultados_and_balance_general_compute_mayorizado_entries_and_point_in_time_balances_in_bcmath(): void
    {
        $tipoActivo = TipoCuenta::create(['nombre' => 'Activo', 'naturaleza' => 'Deudora', 'activo' => true]);
        $tipoPatrimonio = TipoCuenta::create(['nombre' => 'Patrimonio', 'naturaleza' => 'Acreedora', 'activo' => true]);
        $tipoIngreso = TipoCuenta::create(['nombre' => 'Ingresos', 'naturaleza' => 'Acreedora', 'activo' => true]);
        $tipoGasto = TipoCuenta::create(['nombre' => 'Gastos', 'naturaleza' => 'Deudora', 'activo' => true]);

        $caja = CuentaContable::createWithTenant([
            'empresa_id' => $this->empresa->id,
            'tipo_cuenta_id' => $tipoActivo->id,
            'codigo' => '1-01-001',
            'nombre' => 'Caja General',
            'permite_movimientos' => true,
            'saldo_actual' => 0,
            'activo' => true,
        ]);
        $capital = CuentaContable::createWithTenant([
            'empresa_id' => $this->empresa->id,
            'tipo_cuenta_id' => $tipoPatrimonio->id,
            'codigo' => '3-01-001',
            'nombre' => 'Capital Social',
            'permite_movimientos' => true,
            'saldo_actual' => 0,
            'activo' => true,
        ]);
        $ventas = CuentaContable::createWithTenant([
            'empresa_id' => $this->empresa->id,
            'tipo_cuenta_id' => $tipoIngreso->id,
            'codigo' => '4-01-001',
            'nombre' => 'Ingresos por Ventas',
            'permite_movimientos' => true,
            'saldo_actual' => 0,
            'activo' => true,
        ]);
        $alquiler = CuentaContable::createWithTenant([
            'empresa_id' => $this->empresa->id,
            'tipo_cuenta_id' => $tipoGasto->id,
            'codigo' => '5-01-001',
            'nombre' => 'Gasto Alquiler',
            'permite_movimientos' => true,
            'saldo_actual' => 0,
            'activo' => true,
        ]);

        $asientoService = app(AsientoContableService::class);

        // Asiento 1 (enero): aporte de capital ₡100,000
        $a1 = AsientoContable::createWithTenant([
            'empresa_id' => $this->empresa->id,
            'numero_asiento' => 'ASI-2026-00001',
            'fecha_asiento' => '2026-01-10',
            'tipo_asiento' => 'Manual',
            'concepto' => 'Aporte capital inicial',
            'total_debe' => '100000.00',
            'total_haber' => '100000.00',
            'estado' => 'Borrador',
            'usuario_id' => $this->admin->id,
            'activo' => true,
        ]);
        DetalleAsiento::create(['asiento_contable_id' => $a1->id, 'cuenta_contable_id' => $caja->id, 'debe' => '100000.00', 'haber' => '0.00', 'activo' => true]);
        DetalleAsiento::create(['asiento_contable_id' => $a1->id, 'cuenta_contable_id' => $capital->id, 'debe' => '0.00', 'haber' => '100000.00', 'activo' => true]);
        $asientoService->mayorizar($a1);

        // Asiento 2 (marzo): venta ₡50,000 + gasto ₡15,000
        $a2 = AsientoContable::createWithTenant([
            'empresa_id' => $this->empresa->id,
            'numero_asiento' => 'ASI-2026-00002',
            'fecha_asiento' => '2026-03-15',
            'tipo_asiento' => 'Manual',
            'concepto' => 'Operación marzo',
            'total_debe' => '50000.00',
            'total_haber' => '50000.00',
            'estado' => 'Borrador',
            'usuario_id' => $this->admin->id,
            'activo' => true,
        ]);
        DetalleAsiento::create(['asiento_contable_id' => $a2->id, 'cuenta_contable_id' => $caja->id, 'debe' => '35000.00', 'haber' => '0.00', 'activo' => true]);
        DetalleAsiento::create(['asiento_contable_id' => $a2->id, 'cuenta_contable_id' => $alquiler->id, 'debe' => '15000.00', 'haber' => '0.00', 'activo' => true]);
        DetalleAsiento::create(['asiento_contable_id' => $a2->id, 'cuenta_contable_id' => $ventas->id, 'debe' => '0.00', 'haber' => '50000.00', 'activo' => true]);
        $asientoService->mayorizar($a2);

        // saldo_actual debe haberse actualizado atómicamente al mayorizar
        $this->assertSame('135000.00', number_format((float) $caja->fresh()->saldo_actual, 2, '.', ''));

        $reporting = app(ReportingService::class);

        // 1. Estado de Resultados lee asientos 'Mayorizado' correctamente (no devuelve 0.00)
        $pl = $reporting->estadoResultados(new ReportFilterDTO(
            empresaId: $this->empresa->id,
            tipoReporte: 'estado_resultados',
            fechaInicio: '2026-03-01',
            fechaFin: '2026-03-31',
        ));
        $this->assertSame('50000.00', $pl['totales']['total_ingresos']);
        $this->assertSame('15000.00', $pl['totales']['total_gastos']);
        $this->assertSame('35000.00', $pl['totales']['utilidad_neta']);

        // 2. Balance General histórico al 2026-01-31 excluye movimientos de marzo y cuadra a 0.00
        $bgEnero = $reporting->balanceGeneral(new ReportFilterDTO(
            empresaId: $this->empresa->id,
            tipoReporte: 'balance_general',
            fechaInicio: '2026-01-01',
            fechaFin: '2026-01-31',
        ));
        $this->assertSame('100000.00', $bgEnero['totales']['total_activos']);
        $this->assertSame('100000.00', $bgEnero['totales']['total_capital']);
        $this->assertSame('0.00', $bgEnero['totales']['diferencia']);

        // 3. Balance General al 2026-03-31 incluye utilidad no cerrada (₡35,000) y cuadra Activo = Pasivo + Capital
        $bgMarzo = $reporting->balanceGeneral(new ReportFilterDTO(
            empresaId: $this->empresa->id,
            tipoReporte: 'balance_general',
            fechaInicio: '2026-01-01',
            fechaFin: '2026-03-31',
        ));
        $this->assertSame('135000.00', $bgMarzo['totales']['total_activos']);
        $this->assertSame('135000.00', $bgMarzo['totales']['total_capital']);
        $this->assertSame('35000.00', $bgMarzo['totales']['resultado_periodo']);
        $this->assertSame('0.00', $bgMarzo['totales']['diferencia']);

        // 4. DetalleAsientoService con rango de fechas usa `fecha_asiento` sin SQL 500
        $detalleService = app(DetalleAsientoService::class);
        $porCuenta = $detalleService->porCuenta($this->empresa->id, $caja->id, '2026-03-01', '2026-03-31');
        $this->assertSame(35000.0, $porCuenta['total_debe']);

        $libroMayor = $detalleService->libroMayor($this->empresa->id, '2026-03-01', '2026-03-31');
        $this->assertCount(3, $libroMayor);

        $balanza = $detalleService->balanceComprobacion($this->empresa->id, '2026-03-01', '2026-03-31');
        $this->assertSame(50000.0, $balanza['totales']['total_debe']);
        $this->assertSame(50000.0, $balanza['totales']['total_haber']);
    }

    #[Test]
    public function financial_pdf_exports_render_blade_views_and_csv_neutralizes_formula_injection(): void
    {
        Storage::fake('private');
        config(['filesystems.exports_disk' => 'private']);

        foreach (['estado_resultados', 'balance_general', 'flujo_caja'] as $tipo) {
            $response = $this->authenticatedJson('GET', "/api/reportes/financiero?tipo={$tipo}&formato=pdf", [], $this->admin);
            $response->assertStatus(200);
        }

        $exportService = app(ReportExportService::class);
        $this->assertSame("'=SUM(A1:A5)", $exportService->sanitizeSpreadsheetCell('=SUM(A1:A5)'));
        $this->assertSame('Caja General', $exportService->sanitizeSpreadsheetCell('Caja General'));
    }

    #[Test]
    public function octane_resets_credit_scoring_schema_cache_works_subscription_has_no_fake_flags_and_chatbot_handles_search(): void
    {
        // 1. Octane olvida CreditScoringService (estado $empresaId)
        $scoring = app(CreditScoringService::class);
        $scoring->setEmpresa($this->empresa->id);
        (new ResetSenselabRequestState())->handle((object) ['app' => app()]);
        $freshScoring = app(CreditScoringService::class);
        $this->assertNotSame($scoring, $freshScoring);

        // 2. SchemaColumnCache resuelve tablas/columnas reales y soporta flush()
        SchemaColumnCache::flush();
        $this->assertTrue(SchemaColumnCache::hasTable('audit_logs'));
        $this->assertTrue(SchemaColumnCache::hasColumn('audit_logs', 'empresa_id'));
        $this->assertFalse(SchemaColumnCache::hasColumn('audit_logs', 'columna_inexistente_xyz'));

        // 3. TenantSubscriptionService no hardcodea github=true ni annual cuando suscripción es mensual
        config([
            'services.google.client_id' => '',
            'services.apple.client_id' => '',
            'services.github.client_id' => '',
            'services.microsoft.client_id' => '',
        ]);
        Subscription::createWithTenant([
            'empresa_id' => $this->empresa->id,
            'tenant_id' => 'tenant_' . $this->empresa->id,
            'usuario_id' => $this->admin->id,
            'plan' => 'business',
            'status' => 'active',
            'max_users' => 999999,
            'max_invoices_month' => 999999,
            'max_ai_queries_month' => 999999,
            'stripe_price_id' => 'price_business_monthly',
        ]);
        $profile = app(TenantSubscriptionService::class)->getProfile($this->admin);
        $this->assertFalse($profile['user']['linked_platforms']['google']);
        $this->assertFalse($profile['user']['linked_platforms']['github']);
        $this->assertSame('monthly', $profile['user']['subscription']['billing_period']);

        // 4. ChatbotService::fetchRelevantData() maneja intención 'search'
        Producto::factory()->create([
            'empresa_id' => $this->empresa->id,
            'nombre' => 'Café Tarrazú Premium',
            'activo' => true,
            'eliminado' => false,
        ]);
        Cliente::factory()->create([
            'empresa_id' => $this->empresa->id,
            'nombre' => 'Café Central S.A.',
            'activo' => true,
            'eliminado' => false,
        ]);

        $chatbot = new class () extends ChatbotService {
            /** @return array<string, mixed> */
            public function exposeFetch(string $intent, string $message): array
            {
                return $this->fetchRelevantData($intent, $message);
            }
        };
        $chatbot->setEmpresa($this->empresa->id);
        $searchData = $chatbot->exposeFetch('search', 'buscar Café');
        $this->assertArrayHasKey('resultados_busqueda', $searchData);
        $this->assertCount(1, $searchData['resultados_busqueda']['productos']);
        $this->assertCount(1, $searchData['resultados_busqueda']['clientes']);
    }
}
