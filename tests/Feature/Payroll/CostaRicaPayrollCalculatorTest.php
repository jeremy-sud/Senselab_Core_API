<?php

declare(strict_types=1);

namespace Tests\Feature\Payroll;

use App\Exceptions\BusinessException;
use App\Models\AsientoContable;
use App\Models\CuentaContable;
use App\Models\DeduccionLegal;
use App\Models\Empleado;
use App\Models\Empresa;
use App\Models\NominaEmpleado;
use App\Models\PagoNomina;
use App\Models\ParametroPlanilla;
use App\Models\PeriodoNomina;
use App\Models\PlanillaCcss;
use App\Models\Usuario;
use App\Services\NominaEmpleadoService;
use App\Services\PagoNominaService;
use App\Services\Payroll\CostaRicaPayrollCalculatorService;
use App\Services\PeriodoNominaService;
use App\Services\PlanillaCcssService;
use Database\Seeders\ParametrosPlanillaCrSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

#[Group('payroll')]
class CostaRicaPayrollCalculatorTest extends TestCase
{
    use RefreshDatabase;

    private CostaRicaPayrollCalculatorService $calculator;
    private Empresa $empresaA;
    private Empresa $empresaB;
    private Usuario $adminA;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedRoles();
        $this->seedPermisos();
        $this->seed(ParametrosPlanillaCrSeeder::class);

        $this->calculator = app(CostaRicaPayrollCalculatorService::class);
        $this->empresaA = $this->createEmpresa(['nombre' => 'Planillas CR A S.A.', 'num_identificacion_dgt' => '3101123456']);
        $this->empresaB = $this->createEmpresa(['nombre' => 'Planillas CR B S.A.', 'num_identificacion_dgt' => '3101999999']);
        $this->adminA = $this->createAdminUsuario(['empresa_id' => $this->empresaA->id]);
    }

    #[Test]
    public function calcula_cargas_sociales_ccss_ins_y_provisiones_con_precision_bcmath_exacta(): void
    {
        $res = $this->calculator->calcularNominaEmpleado('1000000.00', '2026-06-15');

        $this->assertSame('1000000.00', $res['total_devengado']);
        $this->assertSame('10.6700', $res['tasa_ccss_obrero_pct']);
        $this->assertSame('26.6700', $res['tasa_ccss_patronal_pct']);
        $this->assertSame('106700.00', $res['ccss_obrero']);
        $this->assertSame('266700.00', $res['ccss_patronal']);
        $this->assertSame('10000.00', $res['ins_riesgos']);
        $this->assertSame('83333.33', $res['provision_aguinaldo']);
        $this->assertSame('41667.00', $res['provision_vacaciones']);

        // Verificar que las tasas son 100% conducidas por BD (parametros_planilla)
        ParametroPlanilla::where('tipo', ParametroPlanilla::TIPO_CCSS_OBRERO)
            ->where('clave', 'ivm_obrero')
            ->update(['porcentaje' => '4.5000']);

        $resActualizado = $this->calculator->calcularNominaEmpleado('1000000.00', '2026-06-15');
        $this->assertSame('11.0000', $resActualizado['tasa_ccss_obrero_pct']);
        $this->assertSame('110000.00', $resActualizado['ccss_obrero']);
    }

    #[Test]
    public function calcula_impuesto_unico_salario_progresivo_art_33_y_creditos_art_34(): void
    {
        // Tramo 1: hasta ₡922,000 -> exento (₡0.00)
        $t1 = $this->calculator->calcularImpuestoSalario('922000.00', '2026-06-15');
        $this->assertSame('0.00', $t1['impuesto_bruto']);
        $this->assertSame('0.00', $t1['impuesto_neto']);

        // Tramo 2: ₡1,352,000 -> (1,352,000 - 922,000) * 10% = 43,000.00
        $t2 = $this->calculator->calcularImpuestoSalario('1352000.00', '2026-06-15');
        $this->assertSame('43000.00', $t2['impuesto_bruto']);
        $this->assertSame('43000.00', $t2['impuesto_neto']);

        // Tramo 4 + créditos familiares: ₡2,500,000 con 2 hijos (₡3,440) y cónyuge (₡2,600)
        // 43,000 + (2,373,000 - 1,352,000)*15% (153,150) + (2,500,000 - 2,373,000)*20% (25,400) = 221,550.00
        // Créditos: 2 * 1,720 + 2,600 = 6,040.00 -> Neto = 215,510.00
        $t4 = $this->calculator->calcularImpuestoSalario('2500000.00', '2026-06-15', 2, true);
        $this->assertSame('221550.00', $t4['impuesto_bruto']);
        $this->assertSame('6040.00', $t4['creditos_fiscales']);
        $this->assertSame('215510.00', $t4['impuesto_neto']);

        // Tramo 5: ₡5,000,000 incluye exceso de ₡255,000 al 25% (63,750)
        // 43,000 + 153,150 + (4,745,000 - 2,373,000)*20% (474,400) + 63,750 = 734,300.00
        $t5 = $this->calculator->calcularImpuestoSalario('5000000.00', '2026-06-15');
        $this->assertSame('734300.00', $t5['impuesto_bruto']);
    }

    #[Test]
    public function calcula_horas_extra_aguinaldo_exento_vacaciones_y_liquidacion_art_28_29(): void
    {
        // Horas extra: salario ₡720,000 / 240h = ₡3,000/h
        // 4h simples (1.5x) = ₡18,000.00; 2h dobles (2.0x) = ₡12,000.00; total = ₡30,000.00
        $extras = $this->calculator->calcularHorasExtra('720000.00', '2026-06-15', '4', '2');
        $this->assertSame('3000.00', $extras['valor_hora_ordinaria']);
        $this->assertSame('18000.00', $extras['monto_horas_simples']);
        $this->assertSame('12000.00', $extras['monto_horas_dobles']);
        $this->assertSame('30000.00', $extras['monto_total_horas_extras']);

        // Aguinaldo (12 meses * ₡600,000) / 12 = ₡600,000.00, 100% exento de cargas/renta
        $aguinaldo = $this->calculator->calcularAguinaldo(array_fill(0, 12, '600000.00'));
        $this->assertSame('7200000.00', $aguinaldo['total_salarios_acumulados']);
        $this->assertSame('600000.00', $aguinaldo['aguinaldo_bruto']);
        $this->assertSame('0.00', $aguinaldo['deducciones']);
        $this->assertSame('600000.00', $aguinaldo['aguinaldo_neto']);

        // Vacaciones: ₡900,000 / 30 = ₡30,000/día; 10 meses trabajados - 4 disfrutados = 6 pendientes -> ₡180,000.00
        $vacaciones = $this->calculator->calcularVacaciones('900000.00', 10, '4');
        $this->assertSame('6.00', $vacaciones['dias_pendientes']);
        $this->assertSame('180000.00', $vacaciones['monto_vacaciones']);

        // Liquidación con responsabilidad patronal, 120 meses (10 años) -> cesantía topada a 8 años * 22 días = 176 días
        // Salario ₡900,000 -> valor día ₡30,000; preaviso no trabajado = 30 días (₡900,000); cesantía = 176 * 30,000 = ₡5,280,000
        $liq = $this->calculator->calcularLiquidacion('900000.00', 120, '2026-06-15', true, false);
        $this->assertSame(30, $liq['dias_preaviso']);
        $this->assertSame('900000.00', $liq['monto_preaviso']);
        $this->assertSame('176.00', $liq['dias_cesantia']);
        $this->assertSame('5280000.00', $liq['monto_cesantia']);
        $this->assertSame('6180000.00', $liq['total_liquidacion']);
    }

    #[Test]
    public function deduccion_legal_preserva_tres_decimales_en_porcentaje_base(): void
    {
        $deduccion = DeduccionLegal::create([
            'codigo' => 'CCSS_3DEC',
            'nombre' => 'CCSS Obrera Precisión 3 Decimales',
            'tipo' => 'ccss_obrero',
            'porcentaje_base' => '10.675',
            'es_obligatoria' => true,
            'activo' => true,
            'eliminado' => false,
        ]);

        $deduccion->refresh();
        $this->assertSame('10.675', (string) $deduccion->porcentaje_base);
        $this->assertSame('106750.00', $deduccion->calcularMonto('1000000.00'));
    }

    #[Test]
    public function nomina_empleado_rechaza_salario_neto_negativo_y_garantiza_aislamiento_tenant(): void
    {
        $periodoA = PeriodoNomina::factory()->create(['empresa_id' => $this->empresaA->id, 'estado' => 'Abierto']);
        $empleadoA = Empleado::factory()->create(['empresa_id' => $this->empresaA->id, 'salario' => 500000]);

        // Rechaza salario neto negativo en modelo
        try {
            NominaEmpleado::createForTenant($this->empresaA->id, [
                'periodo_nomina_id' => $periodoA->id,
                'empleado_id' => $empleadoA->id,
                'salario_bruto' => '500000.00',
                'deducciones_ccss' => '53350.00',
                'otras_deducciones' => '600000.00',
                'activo' => true,
                'eliminado' => false,
            ]);
            $this->fail('Debió lanzar BusinessException por salario neto negativo.');
        } catch (BusinessException $e) {
            $this->assertStringContainsString('negativo', mb_strtolower($e->getMessage()));
        }

        // Creación legítima con aislamiento por empresa
        $nominaA = NominaEmpleado::createForTenant($this->empresaA->id, [
            'periodo_nomina_id' => $periodoA->id,
            'empleado_id' => $empleadoA->id,
            'salario_bruto' => '500000.00',
            'deducciones_ccss' => '53350.00',
            'activo' => true,
            'eliminado' => false,
        ]);

        $this->assertSame($this->empresaA->id, (int) $nominaA->empresa_id);
        $this->assertSame('446650.00', (string) $nominaA->salario_neto);
        $this->assertNotContains('empresa_id', (new NominaEmpleado())->getFillable());

        // Bajo tenant B, nominaA es invisible por BelongsToTenant
        $this->empresaB->makeCurrent();
        $this->assertNull(NominaEmpleado::find($nominaA->id));
        $this->empresaA->makeCurrent();
        $this->assertNotNull(NominaEmpleado::find($nominaA->id));
    }

    #[Test]
    public function procesar_periodo_genera_nominas_pagos_planilla_ccss_asiento_balanceado_exporta_sicere_y_bloquea_mutaciones(): void
    {
        $this->empresaA->makeCurrent();

        // Crear cuentas contables requeridas para asiento automático
        CuentaContable::createForTenant($this->empresaA->id, [
            'codigo' => '5.1.01',
            'nombre' => 'Gasto de Salarios y Planillas',
            'tipo' => 'Gasto',
            'naturaleza' => 'Deudora',
            'permite_movimientos' => true,
            'activo' => true,
            'eliminado' => false,
        ]);
        CuentaContable::createForTenant($this->empresaA->id, [
            'codigo' => '5.1.02',
            'nombre' => 'Cargas Sociales Patronales CCSS',
            'tipo' => 'Gasto',
            'naturaleza' => 'Deudora',
            'permite_movimientos' => true,
            'activo' => true,
            'eliminado' => false,
        ]);
        CuentaContable::createForTenant($this->empresaA->id, [
            'codigo' => '2.1.05',
            'nombre' => 'Salarios y Retenciones por Pagar',
            'tipo' => 'Pasivo',
            'naturaleza' => 'Acreedora',
            'permite_movimientos' => true,
            'activo' => true,
            'eliminado' => false,
        ]);

        Empleado::factory()->create([
            'empresa_id' => $this->empresaA->id,
            'nombre' => 'María',
            'primer_apellido' => 'González',
            'segundo_apellido' => 'Mora',
            'numero_documento' => '112340567',
            'salario' => 1000000.00,
            'activo' => true,
            'eliminado' => false,
        ]);
        Empleado::factory()->create([
            'empresa_id' => $this->empresaA->id,
            'nombre' => 'Carlos',
            'primer_apellido' => 'Vargas',
            'segundo_apellido' => 'Soto',
            'numero_documento' => '204560789',
            'salario' => 1500000.00,
            'activo' => true,
            'eliminado' => false,
        ]);

        $periodo = PeriodoNomina::factory()->create([
            'empresa_id' => $this->empresaA->id,
            'nombre_periodo' => 'Planilla Junio 2026',
            'fecha_inicio' => '2026-06-01',
            'fecha_fin' => '2026-06-30',
            'fecha_pago' => '2026-06-30',
            'estado' => 'Abierto',
            'activo' => true,
            'eliminado' => false,
        ]);

        $periodoService = app(PeriodoNominaService::class);
        $procesado = $periodoService->procesar($this->empresaA->id, $periodo->id);

        $this->assertSame('Procesado', $procesado->estado);
        $this->assertSame('2500000.00', (string) $procesado->total_salarios);

        // 1. Verifica NominaEmpleado creados con empresa_id y exactitud CCSS
        $nominas = NominaEmpleado::withoutGlobalScopes()
            ->where('periodo_nomina_id', $periodo->id)
            ->orderBy('salario_bruto')
            ->get();
        $this->assertCount(2, $nominas);
        $this->assertSame('106700.00', (string) $nominas[0]->deducciones_ccss);
        $this->assertSame('160050.00', (string) $nominas[1]->deducciones_ccss);

        // 2. Verifica PagoNomina generados
        $pagos = PagoNomina::withoutGlobalScopes()->where('periodo_nomina_id', $periodo->id)->get();
        $this->assertCount(2, $pagos);

        // 3. Verifica PlanillaCcss consolidada generada
        $planilla = PlanillaCcss::withoutGlobalScopes()->where('periodo_nomina_id', $periodo->id)->first();
        $this->assertNotNull($planilla);
        $this->assertSame('2500000.00', (string) $planilla->total_salarios);
        $this->assertSame('266750.00', (string) $planilla->total_cuota_obrera);
        $this->assertSame('666750.00', (string) $planilla->total_cuota_patronal);

        // 4. Verifica AsientoContable balanceado (Debe === Haber === ₡3,166,750.00)
        $asiento = AsientoContable::withoutGlobalScopes()
            ->where('empresa_id', $this->empresaA->id)
            ->where('concepto', 'Asiento de planilla — Planilla Junio 2026')
            ->first();
        $this->assertNotNull($asiento);
        $this->assertSame((string) $asiento->total_debe, (string) $asiento->total_haber);
        $this->assertSame(0, bccomp((string) $asiento->total_debe, '3166750.00', 2));

        // 5. Exportar archivo plano SICERE vía API autenticado (text/plain + X-SICERE-SHA256)
        $sicereRes = $this->authenticatedJson(
            'GET',
            "/api/planillas-ccss/{$planilla->id}/sicere",
            [],
            $this->adminA
        );
        $sicereRes->assertOk();
        $this->assertStringContainsString('text/plain', (string) $sicereRes->headers->get('Content-Type'));
        $this->assertStringContainsString('attachment; filename="SICERE_', (string) $sicereRes->headers->get('Content-Disposition'));

        $contenido = (string) $sicereRes->getContent();
        $checksum = (string) $sicereRes->headers->get('X-SICERE-SHA256');
        $this->assertStringStartsWith('H|', $contenido);
        $this->assertStringContainsString("\nD|", $contenido);
        $this->assertStringContainsString("\nT|2|2500000.00|266750.00|666750.00|", $contenido);
        $this->assertSame(hash('sha256', $contenido), $checksum);

        // 6. Bloqueos de inmutabilidad tras procesamiento/envío/pago
        try {
            $periodoService->actualizar($this->empresaA->id, $periodo->id, ['nombre_periodo' => 'Alterado']);
            $this->fail('Debió bloquear modificación de período Procesado.');
        } catch (ValidationException $e) {
            $this->assertStringContainsString('modificar', mb_strtolower($e->getMessage()));
        }

        try {
            app(NominaEmpleadoService::class)->actualizar($nominas[0], ['bonificaciones' => 999]);
            $this->fail('Debió bloquear modificación de NominaEmpleado en período Procesado.');
        } catch (BusinessException $e) {
            $this->assertStringContainsString('procesado', mb_strtolower($e->getMessage()));
        }

        $planilla->update(['estado' => 'enviada']);
        try {
            app(PlanillaCcssService::class)->eliminar($planilla);
            $this->fail('Debió bloquear eliminación de PlanillaCcss enviada.');
        } catch (BusinessException $e) {
            $this->assertStringContainsString('enviada', mb_strtolower($e->getMessage()));
        }

        $pagos[0]->update(['estado' => 'pagado']);
        try {
            app(PagoNominaService::class)->eliminar($pagos[0]);
            $this->fail('Debió bloquear eliminación de PagoNomina pagado.');
        } catch (BusinessException $e) {
            $this->assertStringContainsString('pagado', mb_strtolower($e->getMessage()));
        }
    }

    #[Test]
    public function parametro_planilla_factory_creates_valid_regulatory_records(): void
    {
        $activo = ParametroPlanilla::factory()->create([
            'tipo' => ParametroPlanilla::TIPO_CCSS_OBRERO,
        ]);
        $inactivo = ParametroPlanilla::factory()->inactivo()->create();

        $this->assertDatabaseHas('parametros_planilla', [
            'id' => $activo->id,
            'tipo' => ParametroPlanilla::TIPO_CCSS_OBRERO,
            'activo' => true,
        ]);
        $this->assertFalse($inactivo->activo);
    }
}
