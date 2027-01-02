<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Cliente;
use App\Models\ComprobanteElectronicoFe;
use App\Models\ComprobanteRecibidoElectronico;
use App\Models\DeclaracionTributaria;
use App\Models\Empresa;
use App\Models\FeLineaDetalle;
use App\Models\FeLineaImpuesto;
use App\Models\OrdenCompra;
use App\Models\Producto;
use App\Models\Proveedor;
use App\Models\Rol;
use App\Models\Usuario;
use App\Models\Venta;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class TaxReportingDgtTest extends TestCase
{
    use RefreshDatabase;

    private Usuario $admin;
    private Empresa $empresa;
    private Cliente $clienteGrande;
    private Cliente $clientePequeno;
    private Proveedor $proveedorGrande;
    private Producto $producto;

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

        $this->clienteGrande = Cliente::createWithTenant([
            'empresa_id' => $this->empresa->id,
            'tipo_identificacion' => '02',
            'numero_identificacion' => '3-101-555111',
            'nombre' => 'Corporación Grande',
            'apellidos' => 'S.A.',
            'activo' => true,
            'eliminado' => false,
        ]);

        $this->clientePequeno = Cliente::createWithTenant([
            'empresa_id' => $this->empresa->id,
            'tipo_identificacion' => '01',
            'numero_identificacion' => '1-1234-5678',
            'nombre' => 'Cliente',
            'apellidos' => 'Menor',
            'activo' => true,
            'eliminado' => false,
        ]);

        $this->proveedorGrande = Proveedor::createWithTenant([
            'empresa_id' => $this->empresa->id,
            'tipo_identificacion' => '02',
            'numero_identificacion' => '3-101-999444',
            'nombre' => 'Mayorista Nacional S.A.',
            'activo' => true,
            'eliminado' => false,
        ]);

        $this->producto = $this->createProducto(['nombre' => 'Licencia ERP'], $this->empresa);
    }

    #[Test]
    public function consolida_d104_iva_debito_vs_credito_con_notas_de_credito_y_borrador(): void
    {
        // Factura Electrónica aceptada 13%: base 1,000,000 + IVA 130,000
        $fe = ComprobanteElectronicoFe::createForTenant($this->empresa->id, [
            'tipo_documento' => '01',
            'clave' => '50610112600310155511100100001010000000001100000001',
            'consecutivo' => '00100001010000000001',
            'fecha_emision' => '2026-11-10 10:00:00',
            'receptor_nombre' => 'Corporación Grande S.A.',
            'receptor_tipo_identificacion' => '02',
            'receptor_numero_identificacion' => '3101555111',
            'condicion_venta' => '01',
            'moneda' => 'CRC',
            'tipo_cambio' => '1.00000',
            'total_gravado' => '1000000.00000',
            'total_venta' => '1000000.00000',
            'total_venta_neta' => '1000000.00000',
            'total_impuesto' => '130000.00000',
            'total_comprobante' => '1130000.00000',
            'estado' => 'aceptado',
        ]);

        $linea = FeLineaDetalle::create([
            'comprobante_id' => $fe->id,
            'numero_linea' => 1,
            'codigo' => 'LIC-001',
            'codigo_cabys' => '8314100000000',
            'cantidad' => '1.000',
            'unidad_medida' => 'Unid',
            'detalle' => 'Licencia ERP',
            'precio_unitario' => '1000000.00000',
            'monto_total' => '1000000.00000',
            'subtotal' => '1000000.00000',
            'monto_total_linea' => '1130000.00000',
        ]);

        FeLineaImpuesto::create([
            'linea_detalle_id' => $linea->id,
            'codigo' => '01',
            'codigo_tarifa' => '08',
            'tarifa' => '13.00',
            'monto' => '130000.00000',
        ]);

        // Nota de crédito aceptada: base 100,000 + IVA 13,000 (reduce débito a 117,000)
        ComprobanteElectronicoFe::createForTenant($this->empresa->id, [
            'tipo_documento' => '03',
            'clave' => '50612112600310155511100100001030000000001100000002',
            'consecutivo' => '00100001030000000001',
            'fecha_emision' => '2026-11-12 11:00:00',
            'receptor_nombre' => 'Corporación Grande S.A.',
            'receptor_tipo_identificacion' => '02',
            'receptor_numero_identificacion' => '3101555111',
            'condicion_venta' => '01',
            'moneda' => 'CRC',
            'tipo_cambio' => '1.00000',
            'total_gravado' => '100000.00000',
            'total_venta' => '100000.00000',
            'total_venta_neta' => '100000.00000',
            'total_impuesto' => '13000.00000',
            'total_comprobante' => '113000.00000',
            'estado' => 'aceptado',
        ]);

        // Comprobante recibido aceptado: IVA crédito 50,000
        ComprobanteRecibidoElectronico::createWithTenant([
            'empresa_id' => $this->empresa->id,
            'proveedor_id' => $this->proveedorGrande->id,
            'clave_numerica' => '50628112600310199944400100001010000000001100000001',
            'fecha_emision' => '2026-11-15',
            'tipo_documento' => '01',
            'numero_cedula_emisor' => '3-101-999444',
            'nombre_emisor' => 'Mayorista Nacional S.A.',
            'monto_total' => 450000.00,
            'monto_impuesto' => 50000.00,
            'moneda' => 'CRC',
            'tipo_cambio' => '1.00000',
            'condicion_impuesto' => '01',
            'estado_validacion' => 'Aceptado',
            'mensaje_hacienda' => 'Aceptado',
            'activo' => true,
            'eliminado' => false,
        ]);

        // Orden de compra recibida: excluida del crédito fiscal IVA por Ley 9635 Art. 16 (crédito = 50,000 → a pagar = 67,000)
        OrdenCompra::createWithTenant([
            'empresa_id' => $this->empresa->id,
            'proveedor_id' => $this->proveedorGrande->id,
            'usuario_id' => $this->admin->id,
            'numero_orden' => 'OC-260001',
            'fecha_orden' => '2026-11-18',
            'moneda' => 'CRC',
            'subtotal' => 130769.23,
            'impuesto_total' => 17000.00,
            'total_orden' => 147769.23,
            'estado' => 'recibida_completa',
            'activo' => true,
            'eliminado' => false,
        ]);

        $response = $this->authenticatedJson(
            'GET',
            '/api/reporting/tributario/d104?anio=2026&mes=11&guardar_borrador=1',
            [],
            $this->admin
        );

        $response->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.formulario', 'D-104')
            ->assertJsonPath('data.periodo_fiscal', '2026-11')
            ->assertJsonPath('data.liquidacion.iva_debito_fiscal', 117000)
            ->assertJsonPath('data.liquidacion.iva_credito_fiscal', 50000)
            ->assertJsonPath('data.liquidacion.monto_a_pagar', 67000)
            ->assertJsonPath('data.liquidacion.saldo_a_favor', 0);

        $this->assertDatabaseHas('declaraciones_tributarias', [
            'empresa_id' => $this->empresa->id,
            'tipo_declaracion' => 'D104',
            'periodo_fiscal' => '2026-11',
            'estado' => 'borrador',
        ]);
        $this->assertNotNull(DeclaracionTributaria::where('periodo_fiscal', '2026-11')->first());
    }

    #[Test]
    public function consolida_d151_filtrando_umbral_2500000_y_exporta_csv(): void
    {
        $sucursal = $this->createSucursal($this->empresa);
        $formaPago = $this->getFormaPago();

        // Cliente grande: 3,000,000 (>= 2,500,000 → reportable)
        Venta::createWithTenant([
            'empresa_id' => $this->empresa->id,
            'sucursal_id' => $sucursal->id,
            'cliente_id' => $this->clienteGrande->id,
            'usuario_id' => $this->admin->id,
            'forma_pago_id' => $formaPago->id,
            'fecha_venta' => '2026-06-15',
            'tipo_comprobante' => 'factura',
            'numero_comprobante' => 'FE-151-1',
            'moneda' => 'CRC',
            'subtotal_bruto_total' => 3000000.00,
            'subtotal_neto_total' => 3000000.00,
            'monto_impuesto_total' => 390000.00,
            'monto_total_venta' => 3390000.00,
            'estado_venta' => 'Completada',
            'activo' => true,
            'eliminado' => false,
        ]);

        // Cliente pequeño: 500,000 (< 2,500,000 → excluido)
        Venta::createWithTenant([
            'empresa_id' => $this->empresa->id,
            'sucursal_id' => $sucursal->id,
            'cliente_id' => $this->clientePequeno->id,
            'usuario_id' => $this->admin->id,
            'forma_pago_id' => $formaPago->id,
            'fecha_venta' => '2026-06-20',
            'tipo_comprobante' => 'factura',
            'numero_comprobante' => 'FE-151-2',
            'moneda' => 'CRC',
            'subtotal_bruto_total' => 500000.00,
            'subtotal_neto_total' => 500000.00,
            'monto_impuesto_total' => 65000.00,
            'monto_total_venta' => 565000.00,
            'estado_venta' => 'Completada',
            'activo' => true,
            'eliminado' => false,
        ]);

        // Proveedor grande: 2,800,000 neto (>= 2,500,000 → reportable)
        OrdenCompra::createWithTenant([
            'empresa_id' => $this->empresa->id,
            'proveedor_id' => $this->proveedorGrande->id,
            'usuario_id' => $this->admin->id,
            'numero_orden' => 'OC-151-1',
            'fecha_orden' => '2026-07-01',
            'moneda' => 'CRC',
            'subtotal' => 2800000.00,
            'impuesto_total' => 364000.00,
            'total_orden' => 3164000.00,
            'estado' => 'recibida_completa',
            'activo' => true,
            'eliminado' => false,
        ]);

        $jsonRes = $this->authenticatedJson('GET', '/api/reporting/tributario/d151?anio=2026', [], $this->admin);
        $jsonRes->assertOk()
            ->assertJsonPath('data.resumen.clientes_reportables', 1)
            ->assertJsonPath('data.resumen.proveedores_reportables', 1)
            ->assertJsonPath('data.clientes.0.numero_identificacion', '3-101-555111')
            ->assertJsonPath('data.clientes.0.codigo_operacion', 'V')
            ->assertJsonPath('data.proveedores.0.numero_identificacion', '3-101-999444')
            ->assertJsonPath('data.proveedores.0.codigo_operacion', 'C');

        // Exportación CSV
        $csvRes = $this->authenticatedJson('GET', '/api/reporting/tributario/d151?anio=2026&formato=csv', [], $this->admin);
        $csvRes->assertOk();
        $this->assertStringContainsString('codigo_operacion,tipo_identificacion,numero_identificacion', (string) $csvRes->getContent());
        $this->assertStringContainsString('3-101-555111', (string) $csvRes->getContent());
        $this->assertStringContainsString('3-101-999444', (string) $csvRes->getContent());
        $this->assertStringNotContainsString('1-1234-5678', (string) $csvRes->getContent());
    }

    #[Test]
    public function d104_acepta_query_strings_booleanos_true_y_false_de_axios(): void
    {
        $this->authenticatedJson(
            'GET',
            '/api/reporting/tributario/d104?anio=2027&mes=1&guardar_borrador=false',
            [],
            $this->admin
        )
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.periodo_fiscal', '2027-01')
            ->assertJsonPath('data.declaracion_borrador_id', null);

        $this->authenticatedJson(
            'GET',
            '/api/reporting/tributario/d104?anio=2027&mes=1&guardar_borrador=true',
            [],
            $this->admin
        )
            ->assertOk()
            ->assertJsonPath('success', true);

        $this->authenticatedJson(
            'GET',
            '/api/reporting/tributario/d104?anio=2027&mes=1&guardar_borrador=invalido',
            [],
            $this->admin
        )
            ->assertStatus(422)
            ->assertJsonValidationErrors(['guardar_borrador']);
    }

    #[Test]
    public function resumen_anual_retorna_12_meses_y_exige_permiso_ver_reportes(): void
    {
        $res = $this->authenticatedJson('GET', '/api/reporting/tributario/resumen-anual?anio=2026', [], $this->admin);
        $res->assertOk()
            ->assertJsonPath('data.anio', 2026)
            ->assertJsonCount(12, 'data.d104_anual.meses');

        $sinPermisos = $this->createUsuario(['empresa_id' => $this->empresa->id]);
        \Illuminate\Support\Facades\Auth::forgetGuards();
        $this->authenticatedJson('GET', '/api/reporting/tributario/d104?anio=2026&mes=11', [], $sinPermisos)
            ->assertStatus(403);
    }
}
