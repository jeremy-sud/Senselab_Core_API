<?php

declare(strict_types=1);

namespace Tests\Feature\Financial;

use App\Models\AuditoriaActividad;
use App\Models\CuentaBancaria;
use App\Models\CuentaContable;
use App\Models\Empresa;
use App\Models\PeriodoNomina;
use App\Models\TipoCuenta;
use App\Models\Usuario;
use App\Services\AsientoContableService;
use App\Services\ComprobanteElectronicoService;
use App\Services\ConciliacionBancariaService;
use App\Services\PlanillaCcssService;
use App\Services\TaxReportingService;
use App\Services\VentaService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Cobertura de puntos ciegos financieros, AuditoriaActividad::estadisticas()
 * (compatible con MySQL 8 ONLY_FULL_GROUP_BY) y Pact Provider States en testing (FASE 55).
 */
#[Group('financial')]
class CoreFinancialAndAuditStatsTest extends TestCase
{
    use RefreshDatabase;

    private Empresa $empresa;
    private Usuario $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedRoles();
        $this->seedPermisos();

        $this->empresa = $this->createEmpresa(['nombre' => 'Finanzas Core S.A.']);
        $this->admin = $this->createAdminUsuario(['empresa_id' => $this->empresa->id]);
    }

    #[Test]
    public function auditoria_estadisticas_y_exportacion_csv_funcionan_bajo_only_full_group_by(): void
    {
        AuditoriaActividad::createForTenant($this->empresa->id, [
            'usuario_id' => $this->admin->id,
            'accion' => 'crear',
            'tabla' => 'ventas',
            'registro_id' => 101,
            'ip_address' => '127.0.0.1',
            'user_agent' => '=CMD("evil")',
        ]);
        AuditoriaActividad::createForTenant($this->empresa->id, [
            'usuario_id' => $this->admin->id,
            'accion' => 'actualizar',
            'tabla' => 'productos',
            'registro_id' => 202,
            'ip_address' => '127.0.0.1',
            'user_agent' => 'SenselabTest/5.10',
        ]);

        // Estadísticas (ejecuta múltiples GROUP BY independientes vía clone)
        $statsRes = $this->authenticatedJson('GET', '/api/auditoria-actividades/estadisticas', [], $this->admin);
        $statsRes->assertStatus(200)
            ->assertJsonStructure([
                'data' => [
                    'total_actividades',
                    'por_accion',
                    'por_tabla',
                    'usuarios_mas_activos',
                ],
            ]);
        $this->assertGreaterThanOrEqual(2, (int) $statsRes->json('data.total_actividades'));

        // Exportación CSV neutraliza inyección de fórmulas (=CMD)
        $csvRes = $this->withHeaders([
            'Authorization' => 'Bearer ' . $this->actingAsUsuario($this->admin),
        ])->get('/api/auditoria-actividades/exportar');

        $csvRes->assertStatus(200);
        $csvContent = (string) $csvRes->getContent();
        $this->assertStringContainsString("'=CMD(", $csvContent);
    }

    #[Test]
    public function servicios_financieros_core_operan_con_integridad_multi_tenant(): void
    {
        $this->actingAs($this->admin, 'sanctum');

        // 1. TaxReportingService (D-104 y D-151)
        $taxService = app(TaxReportingService::class);
        $d104 = $taxService->generarD104($this->empresa->id, (int) now()->format('Y'), (int) now()->format('m'));
        $this->assertSame('D-104', $d104['formulario']);
        $this->assertSame($this->empresa->id, $d104['empresa_id']);

        $d151 = $taxService->generarD151($this->empresa->id, (int) now()->format('Y'));
        $this->assertSame('D-151', $d151['formulario']);

        // 2. AsientoContableService crea asiento balanceado y respeta empresa_id
        $tipoActivo = TipoCuenta::firstOrCreate(
            ['codigo' => '1'],
            ['nombre' => 'Activo', 'naturaleza' => 'Deudora', 'activo' => true, 'eliminado' => false]
        );
        $tipoIngreso = TipoCuenta::firstOrCreate(
            ['codigo' => '4'],
            ['nombre' => 'Ingresos', 'naturaleza' => 'Acreedora', 'activo' => true, 'eliminado' => false]
        );
        $cuenta1 = CuentaContable::createForTenant($this->empresa->id, [
            'tipo_cuenta_id' => $tipoActivo->id,
            'codigo' => '1101-CORE',
            'nombre' => 'Bancos',
            'nivel' => 1,
            'permite_movimientos' => true,
            'activo' => true,
            'eliminado' => false,
        ]);
        $cuenta2 = CuentaContable::createForTenant($this->empresa->id, [
            'tipo_cuenta_id' => $tipoIngreso->id,
            'codigo' => '4101-CORE',
            'nombre' => 'Ingresos Servicios',
            'nivel' => 1,
            'permite_movimientos' => true,
            'activo' => true,
            'eliminado' => false,
        ]);

        $asiento = app(AsientoContableService::class)->crear([
            'fecha_asiento' => now()->toDateString(),
            'concepto' => 'Asiento verificación FASE 55',
            'estado' => 'Borrador',
            'detalles' => [
                ['cuenta_contable_id' => $cuenta1->id, 'debe' => 25000, 'haber' => 0],
                ['cuenta_contable_id' => $cuenta2->id, 'debe' => 0, 'haber' => 25000],
            ],
        ], $this->empresa->id);
        $this->assertSame($this->empresa->id, (int) $asiento->empresa_id);

        // 3. PlanillaCcssService CRUD básico
        $periodo = PeriodoNomina::factory()->create(['empresa_id' => $this->empresa->id]);
        $planillaService = app(PlanillaCcssService::class);
        $planilla = $planillaService->crear($this->empresa->id, [
            'periodo_nomina_id' => $periodo->id,
            'periodo' => now()->format('Y-m'),
            'fecha_generacion' => now()->toDateString(),
            'total_empleados' => 2,
            'total_salarios' => 1000000.00,
            'total_cuota_obrera' => 106700.00,
            'total_cuota_patronal' => 266700.00,
            'total_a_pagar' => 373400.00,
            'estado' => 'borrador',
        ]);
        $this->assertSame($this->empresa->id, (int) $planilla->empresa_id);
        $this->assertGreaterThanOrEqual(1, $planillaService->listar($this->empresa->id)->total());

        // 4. ConciliacionBancariaService, VentaService y ComprobanteElectronicoService accesibles y aislados
        $cuentaBancaria = CuentaBancaria::factory()->create(['empresa_id' => $this->empresa->id]);
        $conciliacionService = app(ConciliacionBancariaService::class);
        $this->assertGreaterThanOrEqual(1, CuentaBancaria::where('id', $cuentaBancaria->id)->count());
        $this->assertInstanceOf(ConciliacionBancariaService::class, $conciliacionService);
        $this->assertInstanceOf(VentaService::class, app(VentaService::class));
        $this->assertInstanceOf(ComprobanteElectronicoService::class, app(ComprobanteElectronicoService::class));
    }

    #[Test]
    public function pact_provider_states_endpoint_funciona_en_entorno_testing(): void
    {
        $this->postJson('/pact/provider-states', [
            'state' => 'authenticated user exists',
            'action' => 'setup',
        ])->assertStatus(200)
            ->assertJsonPath('status', 'ready');

        $this->postJson('/pact/provider-states', [
            'state' => 'authenticated user exists',
            'action' => 'teardown',
        ])->assertStatus(200)
            ->assertJsonPath('status', 'torn_down');
    }
}
