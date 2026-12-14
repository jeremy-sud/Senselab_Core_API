<?php

namespace Tests\Feature;

use App\Http\Resources\LogAccesoSistemaResource;
use App\Models\Almacen;
use App\Models\Cabys;
use App\Models\CajaChica;
use App\Models\CategoriaProducto;
use App\Models\Cliente;
use App\Models\CuentaPorCobrar;
use App\Models\DetalleVenta;
use App\Models\Empleado;
use App\Models\Empresa;
use App\Models\GdprDeletionRequest;
use App\Models\InventarioProducto;
use App\Models\LogAccesoSistema;
use App\Models\MovimientoCajaChica;
use App\Models\PagoCuentaCobrar;
use App\Models\PeriodoNomina;
use App\Models\Presupuesto;
use App\Models\Producto;
use App\Models\Usuario;
use App\Models\Venta;
use App\Services\AI\AnomalyDetectionService;
use App\Services\AI\CabysClassifierService;
use App\Services\AI\ChatbotService;
use App\Services\AI\CreditScoringService;
use App\Services\AI\PredictionService;
use App\Services\ComplianceDashboardService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class ProductionHardeningRegressionTest extends TestCase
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
    public function duracion_dias_en_presupuesto_y_periodo_nomina_siempre_es_positiva_en_carbon_3(): void
    {
        $presupuesto = new Presupuesto([
            'periodo_inicio' => '2026-01-01',
            'periodo_fin' => '2026-01-31',
        ]);
        $this->assertSame(31, $presupuesto->duracionDias());

        $periodo = new PeriodoNomina([
            'fecha_inicio' => '2026-02-01',
            'fecha_fin' => '2026-02-15',
        ]);
        $this->assertSame(15, $periodo->duracionDias());
    }

    #[Test]
    public function compliance_dashboard_calcula_promedio_gdpr_no_negativo(): void
    {
        $created = now()->subDays(10);
        $completed = now()->subDays(3);

        $req = GdprDeletionRequest::create([
            'request_number' => 'GDPR-REG-' . uniqid(),
            'usuario_id' => $this->usuario->id,
            'empresa_id' => $this->empresa->id,
            'request_type' => 'access',
            'status' => 'completed',
            'requester_email' => $this->usuario->email,
            'completed_at' => $completed,
            'created_at' => $created,
        ]);
        // Force created_at to 10 days ago
        GdprDeletionRequest::where('id', $req->id)->update(['created_at' => $created]);

        $service = app(ComplianceDashboardService::class);
        $report = $service->getGdprComplianceReport(now()->subDays(30), now());

        $avgText = (string) ($report['deletion_requests']['average_processing_time_days'] ?? '');
        $this->assertStringNotContainsString('-', $avgText, "Promedio GDPR no debe ser negativo: {$avgText}");
        $this->assertSame('7 días', $avgText);
    }

    #[Test]
    public function anomaly_detection_service_ejecuta_las_5_detecciones_contra_esquema_real_sin_errores_sql(): void
    {
        $cliente = Cliente::factory()->create(['empresa_id' => $this->empresa->id]);
        $producto = Producto::factory()->create(['empresa_id' => $this->empresa->id]);

        $venta = Venta::factory()->create([
            'empresa_id' => $this->empresa->id,
            'cliente_id' => $cliente->id,
            'usuario_id' => $this->usuario->id,
            'fecha_venta' => now()->toDateString(),
            'monto_total_venta' => 50000.00,
            'eliminado' => false,
        ]);

        DetalleVenta::factory()->create([
            'venta_id' => $venta->id,
            'producto_id' => $producto->id,
            'cantidad' => 2,
            'precio_unitario' => 25000.00,
            'porcentaje_descuento' => 50,
            'eliminado' => false,
        ]);

        $empleado = Empleado::factory()->create(['empresa_id' => $this->empresa->id]);
        $cajaChica = CajaChica::factory()->create([
            'empresa_id' => $this->empresa->id,
            'responsable_id' => $empleado->id,
        ]);
        MovimientoCajaChica::factory()->create([
            'caja_chica_id' => $cajaChica->id,
            'fecha_movimiento' => now()->toDateString(),
            'monto' => 15000.00,
            'eliminado' => false,
        ]);

        $service = app(AnomalyDetectionService::class)->setEmpresa($this->empresa->id);
        $startDate = Carbon::now()->subDays(30);

        $sales = $service->detectSalesAnomalies($startDate);
        $discounts = $service->detectDiscountAnomalies($startDate);
        $cash = $service->detectCashAnomalies($startDate);
        $hours = $service->detectUnusualHours($startDate);
        $patterns = $service->detectSuspiciousPatterns($startDate);

        $this->assertTrue($sales['success']);
        $this->assertTrue($discounts['success']);
        $this->assertNotEmpty($discounts['anomalies']);
        $this->assertTrue($cash['success']);
        $this->assertTrue($hours['success']);
        $this->assertTrue($patterns['success']);
    }

    #[Test]
    public function chatbot_service_quick_stats_consulta_clientes_por_creado_en(): void
    {
        Cliente::factory()->create(['empresa_id' => $this->empresa->id, 'activo' => true]);

        $chatbot = new class () extends ChatbotService {
            /**
             * @return array<string, mixed>
             */
            public function exposeCustomerStats(): array
            {
                return $this->getCustomerStats();
            }
        };

        $stats = $chatbot->setEmpresa($this->empresa->id)->exposeCustomerStats();

        $this->assertIsArray($stats);
        $this->assertGreaterThanOrEqual(1, (int) ($stats['total'] ?? 0));
        $this->assertGreaterThanOrEqual(1, (int) ($stats['nuevos_mes'] ?? 0));
    }

    #[Test]
    public function auth_service_provider_registra_explicitamente_el_100_por_ciento_de_las_policies(): void
    {
        $content = (string) file_get_contents(app_path('Providers/AuthServiceProvider.php'));
        $missing = [];

        foreach (glob(app_path('Policies/*.php')) ?: [] as $file) {
            $name = basename($file, '.php');
            if ($name === 'BasePolicy') {
                continue;
            }
            if (!str_contains($content, "{$name}::class")) {
                $missing[] = $name;
            }
        }

        $this->assertSame([], $missing, 'Policies no registradas explícitamente en AuthServiceProvider: ' . implode(', ', $missing));
    }

    #[Test]
    public function credit_scoring_cabys_y_prediction_services_funcionan_contra_esquema_real(): void
    {
        $cliente = Cliente::factory()->create(['empresa_id' => $this->empresa->id]);
        $categoria = CategoriaProducto::create(['nombre' => 'Cat IA ' . uniqid(), 'activo' => true]);
        $producto = Producto::factory()->create([
            'empresa_id' => $this->empresa->id,
            'categoria_id' => $categoria->id,
            'stock_minimo' => 20,
            'activo' => true,
        ]);
        $almacen = Almacen::factory()->create(['empresa_id' => $this->empresa->id]);
        InventarioProducto::create([
            'almacen_id' => $almacen->id,
            'producto_id' => $producto->id,
            'stock_actual' => 5,
            'costo_promedio' => 1000,
            'stock_minimo' => 20,
            'activo' => true,
            'eliminado' => false,
        ]);

        $venta = Venta::factory()->create([
            'empresa_id' => $this->empresa->id,
            'cliente_id' => $cliente->id,
            'usuario_id' => $this->usuario->id,
            'fecha_venta' => now()->subDays(5)->toDateString(),
            'monto_total_venta' => 25000.00,
            'eliminado' => false,
        ]);

        DetalleVenta::factory()->create([
            'venta_id' => $venta->id,
            'producto_id' => $producto->id,
            'cantidad' => 5,
            'precio_unitario' => 5000.00,
            'eliminado' => false,
        ]);

        $cuenta = CuentaPorCobrar::factory()->create([
            'empresa_id' => $this->empresa->id,
            'cliente_id' => $cliente->id,
            'venta_id' => $venta->id,
            'monto_original' => 25000.00,
            'monto_pendiente' => 10000.00,
            'fecha_vencimiento' => now()->subDays(10)->toDateString(),
            'eliminado' => false,
        ]);

        PagoCuentaCobrar::factory()->create([
            'cuenta_por_cobrar_id' => $cuenta->id,
            'fecha_pago' => now()->subDays(12)->toDateString(),
            'monto_pago' => 15000.00,
            'eliminado' => false,
        ]);

        Cabys::create([
            'codigo' => '4111100000000',
            'descripcion' => 'Servicios de consultoría informática',
            'impuesto_iva_predeterminado' => 13.00,
            'activo' => true,
            'eliminado' => false,
        ]);

        // 1. CreditScoringService
        $credit = app(CreditScoringService::class)->setEmpresa($this->empresa->id)->calculateScore($cliente->id);
        $this->assertTrue($credit['success']);
        $this->assertArrayHasKey('score', $credit);

        // 2. CabysClassifierService
        $cabysService = app(CabysClassifierService::class);
        $search = $cabysService->searchCabys('consultoría');
        $this->assertTrue($search['success']);
        $this->assertGreaterThanOrEqual(1, $search['total']);
        $info = $cabysService->getCabysInfo('4111100000000');
        $this->assertTrue($info['success']);
        $this->assertEquals(13.0, (float) $info['impuesto']);

        // 3. PredictionService (low stock + category trends)
        $prediction = app(PredictionService::class)->setEmpresa($this->empresa->id);
        $alerts = $prediction->getLowStockAlerts();
        $this->assertTrue($alerts['success']);
        $this->assertNotEmpty($alerts['alertas']);

        $trends = $prediction->analyzeSalesTrends(6);
        $this->assertTrue($trends['success']);
        $this->assertNotEmpty($trends['categorias']);
    }

    #[Test]
    public function ningun_api_resource_lee_created_at_en_modelos_con_creado_en(): void
    {
        $invalid = [];
        foreach (glob(app_path('Http/Resources/*.php')) ?: [] as $file) {
            $c = (string) file_get_contents($file);
            if (!str_contains($c, '->created_at') && !str_contains($c, '->updated_at')) {
                continue;
            }
            $base = basename($file, 'Resource.php');
            $modelClass = "App\\Models\\{$base}";
            if (!class_exists($modelClass)) {
                continue;
            }
            if ($modelClass::CREATED_AT === 'creado_en' || $modelClass::UPDATED_AT === 'actualizado_en') {
                $invalid[] = basename($file);
            }
        }

        $this->assertSame([], $invalid, 'Resources leyendo created_at/updated_at en modelos creado_en: ' . implode(', ', $invalid));

        // Verificar que LogAccesoSistemaResource devuelve timestamps reales no nulos
        $log = LogAccesoSistema::factory()->create(['usuario_id' => $this->usuario->id]);
        $payload = (new LogAccesoSistemaResource($log->fresh()))->resolve();
        $this->assertNotNull($payload['created_at']);
        $this->assertNotNull($payload['fecha_acceso']);
    }

    #[Test]
    public function chatbot_service_ejecuta_todos_los_reportes_contra_esquema_real(): void
    {
        $cliente = Cliente::factory()->create(['empresa_id' => $this->empresa->id, 'activo' => true]);
        $producto = Producto::factory()->create([
            'empresa_id' => $this->empresa->id,
            'stock_minimo' => 15,
            'activo' => true,
        ]);
        $almacen = Almacen::factory()->create(['empresa_id' => $this->empresa->id]);
        InventarioProducto::create([
            'almacen_id' => $almacen->id,
            'producto_id' => $producto->id,
            'stock_actual' => 5,
            'costo_promedio' => 2000,
            'stock_minimo' => 15,
            'activo' => true,
            'eliminado' => false,
        ]);

        $venta = Venta::factory()->create([
            'empresa_id' => $this->empresa->id,
            'cliente_id' => $cliente->id,
            'usuario_id' => $this->usuario->id,
            'fecha_venta' => now()->toDateString(),
            'monto_total_venta' => 30000.00,
            'estado_venta' => 'Completada',
            'eliminado' => false,
        ]);

        DetalleVenta::factory()->create([
            'venta_id' => $venta->id,
            'producto_id' => $producto->id,
            'cantidad' => 3,
            'precio_unitario' => 10000.00,
            'eliminado' => false,
        ]);

        CuentaPorCobrar::factory()->create([
            'empresa_id' => $this->empresa->id,
            'cliente_id' => $cliente->id,
            'venta_id' => $venta->id,
            'monto_original' => 30000.00,
            'monto_pagado' => 18000.00,
            'monto_pendiente' => 12000.00,
            'fecha_vencimiento' => now()->subDays(5)->toDateString(),
            'eliminado' => false,
        ]);

        $chatbot = app(ChatbotService::class)->setEmpresa($this->empresa->id);
        $chatbot->clearCache();

        $inv = $chatbot->getInventoryStatus();
        $this->assertSame(1, $inv['con_stock']);
        $this->assertSame(1, $inv['bajo_stock']);
        $this->assertEquals(10000.0, (float) $inv['valor_inventario']);

        $pending = $chatbot->getPendingInvoices();
        $this->assertSame(1, $pending['cantidad_pendientes']);
        $this->assertEquals(12000.0, (float) $pending['monto_pendiente']);
        $this->assertSame(1, $pending['cantidad_vencidas']);

        $topProducts = $chatbot->getTopProducts(5);
        $this->assertNotEmpty($topProducts);

        $topCustomers = $chatbot->getTopCustomers(5);
        $this->assertNotEmpty($topCustomers);

        $lowStock = $chatbot->getLowStockProducts(5);
        $this->assertNotEmpty($lowStock);
    }
}
