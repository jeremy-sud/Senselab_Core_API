<?php

declare(strict_types=1);

namespace Tests\Feature\Payroll;

use App\Models\AsientoContable;
use App\Models\CuentaContable;
use App\Models\Empleado;
use App\Models\Empresa;
use App\Models\NominaEmpleado;
use App\Models\PeriodoNomina;
use App\Models\Usuario;
use Database\Seeders\ParametrosPlanillaCrSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * FASE 67.3: Endpoints regulatorios extendidos de Nómina Costa Rica:
 * - Aguinaldo (Ley 2412), Vacaciones (Art. 153 CT), Liquidación (Art. 28/29 CT)
 * - Colilla de pago individual en PDF (DomPDF + Blade)
 * - Declaración Anual D-152 (Retenciones Art. 33 LISR)
 * - Créditos familiares Art. 34 LISR, horas extra dobles, INS y provisiones en `PeriodoNominaService::procesar()`
 */
#[Group('payroll')]
class CostaRicaPayrollExtendedEndpointsTest extends TestCase
{
    use RefreshDatabase;

    private Empresa $empresa;
    private Usuario $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedRoles();
        $this->seedPermisos();
        $this->seed(ParametrosPlanillaCrSeeder::class);

        $this->empresa = $this->createEmpresa(['nombre' => 'Nómina Extendida CR S.A.', 'num_identificacion_dgt' => '3101555666']);
        $this->admin = $this->createAdminUsuario(['empresa_id' => $this->empresa->id]);
        $this->empresa->makeCurrent();
    }

    #[Test]
    public function expone_endpoints_aguinaldo_vacaciones_liquidacion_colilla_pdf_y_d152(): void
    {
        $empleado = Empleado::factory()->create([
            'empresa_id' => $this->empresa->id,
            'nombre' => 'Laura',
            'primer_apellido' => 'Méndez',
            'segundo_apellido' => 'Solís',
            'numero_documento' => '114560789',
            'fecha_ingreso' => '2021-01-01',
            'salario' => 1500000.00,
            'activo' => true,
            'eliminado' => false,
        ]);

        // Crear dos períodos de nómina en 2026 con retención de renta
        $p1 = PeriodoNomina::factory()->create([
            'empresa_id' => $this->empresa->id, 'nombre_periodo' => 'Enero 2026',
            'fecha_inicio' => '2026-01-01', 'fecha_fin' => '2026-01-31', 'estado' => 'Procesado',
        ]);
        $p2 = PeriodoNomina::factory()->create([
            'empresa_id' => $this->empresa->id, 'nombre_periodo' => 'Febrero 2026',
            'fecha_inicio' => '2026-02-01', 'fecha_fin' => '2026-02-28', 'estado' => 'Procesado',
        ]);

        $n1 = NominaEmpleado::createForTenant($this->empresa->id, [
            'periodo_nomina_id' => $p1->id, 'empleado_id' => $empleado->id,
            'salario_bruto' => '1500000.00', 'total_devengado' => '1500000.00',
            'deducciones_ccss' => '160050.00', 'deducciones_impuesto_renta' => '65200.00',
            'activo' => true, 'eliminado' => false,
        ]);
        NominaEmpleado::createForTenant($this->empresa->id, [
            'periodo_nomina_id' => $p2->id, 'empleado_id' => $empleado->id,
            'salario_bruto' => '1500000.00', 'total_devengado' => '1500000.00',
            'deducciones_ccss' => '160050.00', 'deducciones_impuesto_renta' => '65200.00',
            'activo' => true, 'eliminado' => false,
        ]);

        // 1. Aguinaldo desde histórico de nóminas: (1,500,000 + 1,500,000) / 12 = 250,000.00
        $this->actingAs($this->admin, 'sanctum')
            ->postJson("/api/nomina-empleados/{$empleado->id}/calcular-aguinaldo", ['anio' => 2026])
            ->assertOk()
            ->assertJsonPath('data.fuente_calculo', 'historico_nominas')
            ->assertJsonPath('data.aguinaldo_neto', '250000.00')
            ->assertJsonPath('data.deducciones', '0.00');

        // 2. Vacaciones: 10 meses trabajados - 4 disfrutados = 6 días pendientes -> (1,500,000/30)*6 = 300,000.00
        $this->actingAs($this->admin, 'sanctum')
            ->postJson("/api/nomina-empleados/{$empleado->id}/calcular-vacaciones", [
                'meses_trabajados' => 10,
                'dias_disfrutados' => 4,
            ])
            ->assertOk()
            ->assertJsonPath('data.dias_pendientes', '6.00')
            ->assertJsonPath('data.monto_vacaciones', '300000.00');

        // 3. Liquidación laboral con responsabilidad patronal y sin preaviso trabajado (120 meses → tope 8 años)
        $this->actingAs($this->admin, 'sanctum')
            ->postJson("/api/nomina-empleados/{$empleado->id}/calcular-liquidacion", [
                'salario_promedio_mensual' => 900000,
                'meses_antiguedad' => 120,
                'fecha_salida' => '2026-06-15',
                'con_responsabilidad_patronal' => true,
                'preaviso_trabajado' => false,
                'incluir_prestaciones_proporcionales' => false,
            ])
            ->assertOk()
            ->assertJsonPath('data.dias_preaviso', 30)
            ->assertJsonPath('data.dias_cesantia', '176.00')
            ->assertJsonPath('data.total_liquidacion', '6180000.00');

        // 4. Colilla de pago PDF individual (binario %PDF-)
        $pdfResp = $this->actingAs($this->admin, 'sanctum')
            ->get("/api/nomina-empleados/{$n1->id}/colilla-pdf");
        $pdfResp->assertOk();
        $this->assertStringContainsString('application/pdf', (string) $pdfResp->headers->get('Content-Type'));
        $this->assertStringStartsWith('%PDF-', (string) $pdfResp->getContent());

        // 5. Declaración Anual D-152 consolidada para 2026
        $this->actingAs($this->admin, 'sanctum')
            ->getJson('/api/planillas-ccss/declaracion-d152?anio=2026')
            ->assertOk()
            ->assertJsonPath('data.formulario', 'D-152')
            ->assertJsonPath('data.anio_fiscal', 2026)
            ->assertJsonPath('data.resumen.total_empleados', 1)
            ->assertJsonPath('data.resumen.masa_salarial_anual', '3000000.00')
            ->assertJsonPath('data.resumen.total_retenciones_renta_d152', '130400.00');
    }

    #[Test]
    public function procesar_periodo_aplica_creditos_art34_horas_dobles_ins_y_provisiones_contables(): void
    {
        CuentaContable::createForTenant($this->empresa->id, [
            'codigo' => '5.1.01', 'nombre' => 'Gasto de Salarios y Provisiones',
            'tipo' => 'Gasto', 'naturaleza' => 'Deudora', 'permite_movimientos' => true, 'activo' => true, 'eliminado' => false,
        ]);
        CuentaContable::createForTenant($this->empresa->id, [
            'codigo' => '2.1.05', 'nombre' => 'Pasivos Laborales y Provisiones',
            'tipo' => 'Pasivo', 'naturaleza' => 'Acreedora', 'permite_movimientos' => true, 'activo' => true, 'eliminado' => false,
        ]);

        // Salario ₡2,500,000 con 2 hijos y cónyuge: impuesto bruto ₡221,550 - créditos ₡6,040 = ₡215,510
        $emp = Empleado::factory()->create([
            'empresa_id' => $this->empresa->id,
            'salario' => 2500000.00,
            'activo' => true,
            'eliminado' => false,
        ]);

        $periodo = PeriodoNomina::factory()->create([
            'empresa_id' => $this->empresa->id,
            'nombre_periodo' => 'Julio 2026 Art34',
            'fecha_inicio' => '2026-07-01',
            'fecha_fin' => '2026-07-31',
            'fecha_pago' => '2026-07-31',
            'estado' => 'Abierto',
        ]);

        $resp = $this->actingAs($this->admin, 'sanctum')
            ->postJson("/api/periodos-nomina/{$periodo->id}/procesar", [
                'contabilizar_provisiones' => true,
                'porcentaje_ins_riesgos' => 1.5,
                'ajustes_empleados' => [
                    [
                        'empleado_id' => $emp->id,
                        'cantidad_hijos' => 2,
                        'aplica_conyuge' => true,
                        'horas_extra_dobles' => 0,
                    ],
                ],
            ]);

        $resp->assertOk()
            ->assertJsonPath('provisiones_calculadas.contabilizadas', true)
            ->assertJsonPath('provisiones_calculadas.ins_riesgos', '37500.00');

        $nomina = NominaEmpleado::withoutGlobalScopes()
            ->where('periodo_nomina_id', $periodo->id)
            ->where('empleado_id', $emp->id)
            ->firstOrFail();

        // Crédito Art. 34 aplicado correctamente (221,550 - 6,040 = 215,510.00)
        $this->assertSame('215510.00', (string) $nomina->deducciones_impuesto_renta);

        // Asiento contable incluye INS + Aguinaldo + Vacaciones y está balanceado al centavo
        $asiento = AsientoContable::withoutGlobalScopes()
            ->where('empresa_id', $this->empresa->id)
            ->where('concepto', 'Asiento de planilla — Julio 2026 Art34')
            ->firstOrFail();
        $this->assertSame((string) $asiento->total_debe, (string) $asiento->total_haber);
        // 2,500,000 + 666,750 (CCSS pat) + 37,500 (INS 1.5%) + 208,333.33 (aguinaldo) + 104,167.50 (vacaciones) = 3,516,750.83
        $this->assertSame(0, bccomp((string) $asiento->total_debe, '3516750.83', 2));
    }
}
