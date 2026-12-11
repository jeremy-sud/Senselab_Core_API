<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\ConciliacionBancaria;
use App\Models\CuentaBancaria;
use App\Models\Empresa;
use App\Models\MovimientoBancario;
use App\Models\Rol;
use App\Models\Usuario;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class ConciliacionBancariaTest extends TestCase
{
    use RefreshDatabase;

    private Usuario $admin;
    private Empresa $empresa;
    private CuentaBancaria $cuenta;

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

        $this->cuenta = CuentaBancaria::createWithTenant([
            'empresa_id' => $this->empresa->id,
            'banco' => 'BAC Credomatic',
            'numero_cuenta' => '901234567',
            'iban' => 'CR05010200009012345678',
            'tipo_cuenta' => 'corriente',
            'moneda' => 'CRC',
            'saldo_actual' => 500000.00,
            'activa' => true,
            'es_principal' => true,
            'eliminado' => false,
        ]);
    }

    #[Test]
    public function importa_extracto_csv_bncr_bcr_bac_sin_duplicados(): void
    {
        $csv = implode("\n", [
            'fecha;referencia;descripcion;credito;debito',
            '25/11/2026;SINPE-001122;Pago factura FE-100;250000.00;0',
            '26/11/2026;ACH-334455;Pago proveedor OC-01;0;120000.00',
        ]);

        $res1 = $this->authenticatedJson('POST', '/api/conciliaciones/importar-extracto', [
            'cuenta_bancaria_id' => $this->cuenta->id,
            'banco' => 'BAC',
            'csv_content' => $csv,
        ], $this->admin);

        $res1->assertStatus(201)
            ->assertJsonPath('data.total_leidas', 2)
            ->assertJsonPath('data.importadas', 2)
            ->assertJsonPath('data.duplicadas', 0);

        // Reimportar el mismo CSV debe detectar 2 duplicadas y 0 nuevas
        $res2 = $this->authenticatedJson('POST', '/api/conciliaciones/importar-extracto', [
            'cuenta_bancaria_id' => $this->cuenta->id,
            'banco' => 'BAC',
            'csv_content' => $csv,
        ], $this->admin);

        $res2->assertStatus(201)
            ->assertJsonPath('data.importadas', 0)
            ->assertJsonPath('data.duplicadas', 2);
    }

    #[Test]
    public function ejecuta_conciliacion_1_a_1_sinpe_y_ventana_de_fechas(): void
    {
        // Mov 1: Coincide 1:1 exacto por referencia SINPE + monto
        $movExacto = MovimientoBancario::createWithTenant([
            'empresa_id' => $this->empresa->id,
            'cuenta_bancaria_id' => $this->cuenta->id,
            'fecha_movimiento' => '2026-11-20',
            'tipo_movimiento' => 'transferencia_entrada',
            'numero_referencia' => '000SINPE998877',
            'descripcion' => 'Cobro cliente SINPE',
            'monto' => 350000.00,
            'conciliado' => false,
            'eliminado' => false,
        ]);

        // Mov 2: Sin referencia coincidente, pero coincide por monto + dirección + ±2 días
        $movVentana = MovimientoBancario::createWithTenant([
            'empresa_id' => $this->empresa->id,
            'cuenta_bancaria_id' => $this->cuenta->id,
            'fecha_movimiento' => '2026-11-21',
            'tipo_movimiento' => 'transferencia_salida',
            'numero_referencia' => 'INT-LOCAL-1',
            'descripcion' => 'Transferencia ACH proveedor',
            'monto' => 85000.00,
            'conciliado' => false,
            'eliminado' => false,
        ]);

        $csvBanco = implode("\n", [
            'fecha,referencia,descripcion,credito,debito',
            '20/11/2026,SINPE-998877,SINPE MOVIL CLIENTE,350000.00,0',
            '22/11/2026,ACH-BANCO-88,TRANSFERENCIA ACH SALIENTE,0,85000.00',
            '25/11/2026,COM-01,COMISION MANTENIMIENTO,0,5000.00',
        ]);

        $res = $this->authenticatedJson('POST', '/api/conciliaciones/ejecutar', [
            'cuenta_bancaria_id' => $this->cuenta->id,
            'banco' => 'BNCR',
            'saldo_banco' => 495000.00,
            'periodo_inicio' => '2026-11-01',
            'periodo_fin' => '2026-11-30',
            'csv_content' => $csvBanco,
        ], $this->admin);

        $res->assertStatus(201)
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.estadisticas.total_extracto', 3)
            ->assertJsonPath('data.estadisticas.total_conciliados', 2)
            ->assertJsonPath('data.estadisticas.pendientes_extracto', 1)
            ->assertJsonPath('data.estadisticas.pendientes_libros', 0)
            ->assertJsonPath('data.estadisticas.diferencia', -5000)
            ->assertJsonPath('data.estadisticas.estado', 'con_diferencias');

        $this->assertTrue((bool) $movExacto->fresh()->conciliado);
        $this->assertTrue((bool) $movVentana->fresh()->conciliado);
        $this->assertEquals(1, ConciliacionBancaria::where('empresa_id', $this->empresa->id)->count());

        // Consultar listado y detalle
        $concilId = (int) $res->json('data.conciliacion.id');
        $this->authenticatedJson('GET', '/api/conciliaciones', [], $this->admin)
            ->assertOk()
            ->assertJsonCount(1, 'data.data');
        $this->authenticatedJson('GET', "/api/conciliaciones/{$concilId}", [], $this->admin)
            ->assertOk()
            ->assertJsonPath('data.id', $concilId);
    }

    #[Test]
    public function permite_conciliacion_manual_y_aisla_cuentas_por_inquilino_y_rbac(): void
    {
        $mov = MovimientoBancario::createWithTenant([
            'empresa_id' => $this->empresa->id,
            'cuenta_bancaria_id' => $this->cuenta->id,
            'fecha_movimiento' => '2026-11-27',
            'tipo_movimiento' => 'deposito',
            'numero_referencia' => 'DEP-777',
            'descripcion' => 'Depósito en efectivo',
            'monto' => 40000.00,
            'conciliado' => false,
            'eliminado' => false,
        ]);

        $this->authenticatedJson('GET', "/api/conciliaciones/cuenta/{$this->cuenta->id}/pendientes", [], $this->admin)
            ->assertOk()
            ->assertJsonCount(1, 'data');

        $this->authenticatedJson('POST', "/api/conciliaciones/movimientos/{$mov->id}/conciliar", [
            'notas' => 'Verificado contra boleta bancaria',
        ], $this->admin)
            ->assertOk()
            ->assertJsonPath('data.conciliado', true);

        // Usuario de otra empresa no puede consultar ni conciliar cuenta ajena
        $otraEmpresa = $this->createEmpresa(['nombre' => 'Empresa Externa S.A.', 'email' => 'ext-banco@test.com']);
        $adminExterno = $this->createUsuario(['empresa_id' => $otraEmpresa->id], ['Administrador']);
        \Illuminate\Support\Facades\Auth::forgetGuards();

        $this->authenticatedJson('GET', "/api/conciliaciones/cuenta/{$this->cuenta->id}/pendientes", [], $adminExterno)
            ->assertStatus(404);

        // Usuario sin permisos recibe 403
        $sinPermisos = $this->createUsuario(['empresa_id' => $this->empresa->id]);
        \Illuminate\Support\Facades\Auth::forgetGuards();
        $this->authenticatedJson('GET', '/api/conciliaciones', [], $sinPermisos)
            ->assertStatus(403);
    }
}
