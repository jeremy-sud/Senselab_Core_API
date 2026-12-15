<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\CuentaContable;
use App\Models\Empresa;
use App\Models\TipoCuenta;
use App\Models\Usuario;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Tests estrictos del módulo financiero (FASE 55 — QA-03 sin aserciones tautológicas).
 */
#[CoversClass(\App\Http\Controllers\API\AsientoContableController::class)]
#[CoversClass(\App\Http\Controllers\API\CuentaPorCobrarController::class)]
#[CoversClass(\App\Http\Controllers\API\CuentaPorPagarController::class)]
#[Group('financial')]
class FinancialModuleTest extends TestCase
{
    use RefreshDatabase;

    private Usuario $admin;
    private Empresa $empresa;
    private CuentaContable $cuentaDebe;
    private CuentaContable $cuentaHaber;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedRoles();
        $this->seedPermisos();

        $this->empresa = $this->createEmpresa();
        $this->admin = $this->createAdminUsuario([
            'empresa_id' => $this->empresa->id,
        ]);

        $tipoActivo = TipoCuenta::firstOrCreate(
            ['codigo' => '1'],
            ['nombre' => 'Activo', 'naturaleza' => 'Deudora', 'activo' => true, 'eliminado' => false]
        );
        $tipoIngreso = TipoCuenta::firstOrCreate(
            ['codigo' => '4'],
            ['nombre' => 'Ingresos', 'naturaleza' => 'Acreedora', 'activo' => true, 'eliminado' => false]
        );

        $this->cuentaDebe = CuentaContable::createForTenant($this->empresa->id, [
            'tipo_cuenta_id' => $tipoActivo->id,
            'codigo' => '1101-FIN',
            'nombre' => 'Caja General',
            'nivel' => 1,
            'permite_movimientos' => true,
            'activo' => true,
            'eliminado' => false,
        ]);

        $this->cuentaHaber = CuentaContable::createForTenant($this->empresa->id, [
            'tipo_cuenta_id' => $tipoIngreso->id,
            'codigo' => '4101-FIN',
            'nombre' => 'Ventas Gravadas',
            'nivel' => 1,
            'permite_movimientos' => true,
            'activo' => true,
            'eliminado' => false,
        ]);
    }

    // ── Asientos Contables ─────────────────────────────────────

    #[Test]
    public function test_puede_listar_asientos_contables(): void
    {
        $response = $this->authenticatedJson('GET', '/api/asientos-contables', [], $this->admin);

        $response->assertStatus(200)
            ->assertJsonStructure(['data']);
    }

    #[Test]
    public function test_requiere_autenticacion_para_asientos(): void
    {
        $this->getJson('/api/asientos-contables')->assertStatus(401);
    }

    #[Test]
    public function test_puede_crear_asiento_contable(): void
    {
        $data = [
            'fecha_asiento' => now()->toDateString(),
            'concepto' => 'Asiento de venta contado balanceado',
            'estado' => 'Borrador',
            'detalles' => [
                [
                    'cuenta_contable_id' => $this->cuentaDebe->id,
                    'debe' => 10000.00,
                    'haber' => 0.00,
                    'descripcion' => 'Ingreso a caja',
                ],
                [
                    'cuenta_contable_id' => $this->cuentaHaber->id,
                    'debe' => 0.00,
                    'haber' => 10000.00,
                    'descripcion' => 'Venta de mercadería',
                ],
            ],
        ];

        $response = $this->authenticatedJson('POST', '/api/asientos-contables', $data, $this->admin);

        $response->assertStatus(201);
        $this->assertDatabaseHas('asientos_contables', [
            'empresa_id' => $this->empresa->id,
            'concepto' => 'Asiento de venta contado balanceado',
        ]);
    }

    #[Test]
    public function test_asiento_debe_balancear_debe_haber(): void
    {
        $data = [
            'fecha_asiento' => now()->toDateString(),
            'concepto' => 'Asiento desbalanceado',
            'estado' => 'Borrador',
            'detalles' => [
                [
                    'cuenta_contable_id' => $this->cuentaDebe->id,
                    'debe' => 10000.00,
                    'haber' => 0.00,
                ],
                [
                    'cuenta_contable_id' => $this->cuentaHaber->id,
                    'debe' => 0.00,
                    'haber' => 5000.00,
                ],
            ],
        ];

        $response = $this->authenticatedJson('POST', '/api/asientos-contables', $data, $this->admin);

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['detalles']);
    }

    // ── Cuentas por Cobrar ─────────────────────────────────────

    #[Test]
    public function test_puede_listar_cuentas_por_cobrar(): void
    {
        $this->authenticatedJson('GET', '/api/cuentas-por-cobrar', [], $this->admin)
            ->assertStatus(200)
            ->assertJsonStructure(['data']);
    }

    #[Test]
    public function test_requiere_autenticacion_para_cuentas_por_cobrar(): void
    {
        $this->getJson('/api/cuentas-por-cobrar')->assertStatus(401);
    }

    #[Test]
    public function test_puede_consultar_cuentas_vencidas(): void
    {
        $this->authenticatedJson('GET', '/api/cuentas-por-cobrar/vencidas/list', [], $this->admin)
            ->assertStatus(200)
            ->assertJsonStructure(['data']);
    }

    #[Test]
    public function test_puede_consultar_cuentas_por_vencer(): void
    {
        $this->authenticatedJson('GET', '/api/cuentas-por-cobrar/por-vencer/list', [], $this->admin)
            ->assertStatus(200)
            ->assertJsonStructure(['data']);
    }

    #[Test]
    public function test_puede_consultar_resumen_por_estado(): void
    {
        $this->authenticatedJson('GET', '/api/cuentas-por-cobrar/resumen/por-estado', [], $this->admin)
            ->assertStatus(200);
    }

    // ── Cuentas por Pagar ──────────────────────────────────────

    #[Test]
    public function test_puede_listar_cuentas_por_pagar(): void
    {
        $this->authenticatedJson('GET', '/api/cuentas-por-pagar', [], $this->admin)
            ->assertStatus(200)
            ->assertJsonStructure(['data']);
    }

    #[Test]
    public function test_requiere_autenticacion_para_cuentas_por_pagar(): void
    {
        $this->getJson('/api/cuentas-por-pagar')->assertStatus(401);
    }

    #[Test]
    public function test_puede_consultar_cuentas_por_pagar_vencidas(): void
    {
        $this->authenticatedJson('GET', '/api/cuentas-por-pagar/vencidas/list', [], $this->admin)
            ->assertStatus(200)
            ->assertJsonStructure(['data']);
    }

    #[Test]
    public function test_puede_consultar_resumen_general_cuentas_por_pagar(): void
    {
        $this->authenticatedJson('GET', '/api/cuentas-por-pagar/resumen/general', [], $this->admin)
            ->assertStatus(200);
    }

    // ── Validaciones de datos ──────────────────────────────────

    #[Test]
    public function test_cuenta_por_cobrar_rechaza_datos_invalidos(): void
    {
        $this->authenticatedJson('POST', '/api/cuentas-por-cobrar', [], $this->admin)
            ->assertStatus(422);
    }

    #[Test]
    public function test_cuenta_por_pagar_rechaza_datos_invalidos(): void
    {
        $this->authenticatedJson('POST', '/api/cuentas-por-pagar', [], $this->admin)
            ->assertStatus(422);
    }

    #[Test]
    public function test_asiento_contable_rechaza_datos_invalidos(): void
    {
        $this->authenticatedJson('POST', '/api/asientos-contables', [], $this->admin)
            ->assertStatus(422);
    }
}
