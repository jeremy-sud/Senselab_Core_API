<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Almacen;
use App\Models\AsientoContable;
use App\Models\Cliente;
use App\Models\CuentaContable;
use App\Models\DetalleAsiento;
use App\Models\Empresa;
use App\Models\InventarioProducto;
use App\Models\Producto;
use App\Models\Subscription;
use App\Models\Usuario;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class CoreRoutesAndAiIntegrityTest extends TestCase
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

        // Otorgar permisos adicionales de módulos extendidos al rol admin de prueba
        $permisosExtra = [
            'ver-buses',
            'ver-tipos_cambio',
            'ver-cajas',
            'editar-cajas',
            'ver-caja_chica',
            'editar-caja_chica',
            'ver-etiquetas',
            'ver-catalogos',
            'ver-comprobantes_recibidos',
            'ver-facturacion_electronica',
        ];
        $rolAdmin = $this->admin->roles()->first();
        if ($rolAdmin) {
            $ids = [];
            foreach ($permisosExtra as $slug) {
                $p = \App\Models\Permiso::firstOrCreate(
                    ['slug' => $slug],
                    ['nombre' => $slug, 'modulo' => 'general', 'activo' => true, 'eliminado' => false]
                );
                $ids[] = $p->id;
            }
            $rolAdmin->permisos()->syncWithoutDetaching($ids);
            \Illuminate\Support\Facades\Cache::flush();
        }

        // Habilitar cuota amplia de IA para pruebas de endpoints /api/ai/*
        Subscription::updateOrCreate(
            ['tenant_id' => 'sl_tenant_' . str_pad((string) $this->empresa->id, 6, '0', STR_PAD_LEFT)],
            [
                'empresa_id' => $this->empresa->id,
                'usuario_id' => $this->admin->id,
                'plan' => 'business',
                'status' => 'active',
                'max_users' => 999,
                'max_invoices_month' => 9999,
                'max_ai_queries_month' => 9999,
                'current_period_end' => now()->addYear(),
            ]
        );
    }

    #[Test]
    public function todas_las_rutas_registradas_apuntan_a_metodos_reales(): void
    {
        $rotas = [];

        foreach (Route::getRoutes() as $route) {
            $action = $route->getActionName();
            if ($action === 'Closure' || !str_contains($action, '@')) {
                continue;
            }

            [$class, $method] = explode('@', $action, 2);
            if (!class_exists($class) || !method_exists($class, $method)) {
                $rotas[] = implode('|', $route->methods()) . " /{$route->uri()} -> {$action}";
            }
        }

        $this->assertSame([], $rotas, 'Se detectaron rutas rotas en la aplicación: ' . implode(', ', $rotas));
    }

    #[Test]
    public function endpoints_ai_ocr_y_chat_responden_correctamente(): void
    {
        $this->authenticatedJson('GET', '/api/ai/ocr/status', [], $this->admin)
            ->assertOk()
            ->assertJsonPath('success', true);

        $this->authenticatedJson('GET', '/api/ai/ocr/capabilities', [], $this->admin)
            ->assertOk()
            ->assertJsonPath('success', true);

        $this->authenticatedJson('GET', '/api/ai/ocr/schema', [], $this->admin)
            ->assertOk()
            ->assertJsonPath('success', true);

        $this->authenticatedJson('GET', '/api/ai/chat/status', [], $this->admin)
            ->assertOk()
            ->assertJsonPath('success', true);

        $this->authenticatedJson('DELETE', '/api/ai/chat/history', [], $this->admin)
            ->assertOk()
            ->assertJsonPath('success', true);
    }

    #[Test]
    public function endpoints_restaurados_de_productos_clientes_contabilidad_y_usuarios_funcionan(): void
    {
        $almacen = Almacen::createWithTenant([
            'empresa_id' => $this->empresa->id,
            'nombre' => 'Bodega Central',
            'codigo' => 'BOD-01',
            'activo' => true,
            'eliminado' => false,
        ]);

        $producto = Producto::factory()->create([
            'empresa_id' => $this->empresa->id,
            'codigo' => 'SKU-FASE30',
            'stock_minimo' => 5,
            'activo' => true,
            'eliminado' => false,
        ]);

        InventarioProducto::create([
            'producto_id' => $producto->id,
            'almacen_id' => $almacen->id,
            'stock_actual' => 25,
            'costo_promedio' => 1500,
        ]);

        $this->authenticatedJson('GET', "/api/productos/{$producto->id}/stock", [], $this->admin)
            ->assertOk()
            ->assertJsonPath('data.producto_id', $producto->id)
            ->assertJsonPath('data.stock_total', 25)
            ->assertJsonPath('data.bajo_stock', false);

        $this->authenticatedJson('GET', '/api/productos/buscar/codigo?codigo=SKU-FASE30', [], $this->admin)
            ->assertOk()
            ->assertJsonPath('data.id', $producto->id);

        $cliente = Cliente::createWithTenant([
            'empresa_id' => $this->empresa->id,
            'tipo_identificacion' => '01',
            'numero_identificacion' => '1-1111-2222',
            'nombre' => 'Cliente',
            'apellidos' => 'Fase 30',
            'email' => 'cliente30@test.com',
            'limite_credito' => 500000,
            'activo' => true,
            'eliminado' => false,
        ]);

        $this->authenticatedJson('GET', "/api/clientes/{$cliente->id}/saldo", [], $this->admin)
            ->assertOk()
            ->assertJsonPath('data.cliente_id', $cliente->id)
            ->assertJsonPath('data.saldo_pendiente', 0);

        $this->authenticatedJson('GET', '/api/clientes/buscar/identificacion?numero_identificacion=1-1111-2222', [], $this->admin)
            ->assertOk()
            ->assertJsonPath('data.id', $cliente->id);

        $cuentaDebe = CuentaContable::factory()->create([
            'empresa_id' => $this->empresa->id,
            'codigo' => '1101-F30',
            'nombre' => 'Caja General F30',
            'permite_movimientos' => true,
            'activo' => true,
            'eliminado' => false,
        ]);
        $cuentaHaber = CuentaContable::factory()->create([
            'empresa_id' => $this->empresa->id,
            'codigo' => '4101-F30',
            'nombre' => 'Ingresos Operativos F30',
            'permite_movimientos' => true,
            'activo' => true,
            'eliminado' => false,
        ]);

        $asiento = AsientoContable::createWithTenant([
            'empresa_id' => $this->empresa->id,
            'usuario_id' => $this->admin->id,
            'numero_asiento' => 'ASI-2026-000099',
            'fecha_asiento' => now()->toDateString(),
            'concepto' => 'Asiento de prueba Fase 30',
            'tipo_asiento' => 'Manual',
            'total_debe' => 10000,
            'total_haber' => 10000,
            'estado' => 'Borrador',
            'activo' => true,
            'eliminado' => false,
        ]);

        DetalleAsiento::create([
            'asiento_contable_id' => $asiento->id,
            'cuenta_contable_id' => $cuentaDebe->id,
            'descripcion' => 'Cargo caja',
            'debe' => 10000,
            'haber' => 0,
            'activo' => true,
            'eliminado' => false,
        ]);
        DetalleAsiento::create([
            'asiento_contable_id' => $asiento->id,
            'cuenta_contable_id' => $cuentaHaber->id,
            'descripcion' => 'Abono ingresos',
            'debe' => 0,
            'haber' => 10000,
            'activo' => true,
            'eliminado' => false,
        ]);

        $this->authenticatedJson('GET', "/api/asientos-contables/{$asiento->id}/validar", [], $this->admin)
            ->assertOk()
            ->assertJsonPath('data.balanceado', true);

        $this->authenticatedJson('POST', "/api/asientos-contables/{$asiento->id}/mayorizar", [], $this->admin)
            ->assertOk()
            ->assertJsonPath('data.estado', 'Mayorizado');

        // Self-toggle bloqueado con 422
        $this->authenticatedJson('POST', "/api/usuarios/{$this->admin->id}/toggle-activo", [], $this->admin)
            ->assertStatus(422);

        $otroUsuario = $this->createUsuario([
            'empresa_id' => $this->empresa->id,
            'email' => 'operador30@test.com',
            'activo' => true,
        ], ['Usuario']);

        $this->authenticatedJson('POST', "/api/usuarios/{$otroUsuario->id}/toggle-activo", [], $this->admin)
            ->assertOk()
            ->assertJsonPath('data.activo', false);

        // Resúmenes de inventario y flota (flota exige permiso ver-buses)
        $this->authenticatedJson('GET', '/api/entradas-inventario/resumen/por-tipo', [], $this->admin)->assertOk();
        $this->authenticatedJson('GET', '/api/entradas-inventario/pendientes/list', [], $this->admin)->assertOk();
        $this->authenticatedJson('GET', '/api/salidas-inventario/resumen/por-tipo', [], $this->admin)->assertOk();
        $this->authenticatedJson('GET', '/api/salidas-inventario/pendientes/list', [], $this->admin)->assertOk();

        $permisoBuses = \App\Models\Permiso::firstOrCreate(
            ['slug' => 'ver-buses'],
            ['nombre' => 'Ver Buses', 'modulo' => 'transporte', 'activo' => true, 'eliminado' => false]
        );
        $this->admin->roles()->first()?->permisos()->syncWithoutDetaching([$permisoBuses->id]);
        \Illuminate\Support\Facades\Cache::flush();
        \Illuminate\Support\Facades\Auth::forgetGuards();
        $this->admin->refresh();

        $this->authenticatedJson('GET', '/api/buses-unidades/resumen/flota', [], $this->admin)->assertOk();
    }

    #[Test]
    public function endpoints_restaurados_de_finanzas_cajas_tipos_cambio_y_catalogos_funcionan(): void
    {
        // PDF real de ventas
        $pdfResponse = $this->authenticatedJson('POST', '/api/ventas/reportes/pdf', [], $this->admin);
        $pdfResponse->assertOk()
            ->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringStartsWith('%PDF-', (string) $pdfResponse->getContent());

        // Tipo de cambio + conversión exacta con bcmath
        \App\Models\TipoCambioHistorial::create([
            'fecha' => now()->toDateString(),
            'moneda_origen' => 'USD',
            'moneda_destino' => 'CRC',
            'tasa_compra' => 505.00,
            'tasa_venta' => 515.50,
            'fuente' => 'BCCR',
        ]);

        $this->authenticatedJson('GET', '/api/tipos-cambio/vigente?moneda_origen=USD&moneda_destino=CRC', [], $this->admin)
            ->assertOk()
            ->assertJsonPath('data.fuente', 'BCCR');

        $this->authenticatedJson('POST', '/api/tipos-cambio/convertir', [
            'monto' => 100,
            'moneda_origen' => 'USD',
            'moneda_destino' => 'CRC',
            'tipo_tasa' => 'venta',
        ], $this->admin)
            ->assertOk()
            ->assertJsonPath('data.monto_convertido', 51550);

        $this->authenticatedJson('GET', '/api/tipos-cambio/moneda?moneda_origen=USD&moneda_destino=CRC', [], $this->admin)->assertOk();
        $this->authenticatedJson('GET', '/api/tipos-cambio/tendencia?moneda_origen=USD&moneda_destino=CRC', [], $this->admin)->assertOk();

        // Caja + toggleActivo
        $sucursal = $this->createSucursal($this->empresa);
        $caja = \App\Models\Caja::createWithTenant([
            'empresa_id' => $this->empresa->id,
            'sucursal_id' => $sucursal->id,
            'nombre' => 'Caja Fase 31',
            'activo' => true,
            'eliminado' => false,
        ]);

        $this->authenticatedJson('GET', '/api/cajas/activas/list', [], $this->admin)->assertOk();
        $this->authenticatedJson('GET', "/api/cajas/sucursal/{$sucursal->id}", [], $this->admin)->assertOk();
        $this->authenticatedJson('POST', "/api/cajas/{$caja->id}/toggle-activo", [], $this->admin)
            ->assertOk()
            ->assertJsonPath('data.activo', false);

        // Caja chica: abiertas, liquidar, reabrir, resumen
        $empleado = \App\Models\Empleado::factory()->create([
            'empresa_id' => $this->empresa->id,
        ]);
        $cajaChica = \App\Models\CajaChica::createWithTenant([
            'empresa_id' => $this->empresa->id,
            'nombre' => 'Fondo Operativo 31',
            'monto_inicial' => 100000,
            'saldo_actual' => 85000,
            'responsable_id' => $empleado->id,
            'fecha_apertura' => now()->toDateString(),
            'estado' => 'Abierta',
            'activo' => true,
            'eliminado' => false,
        ]);

        $this->authenticatedJson('GET', '/api/caja-chica/abiertas/list', [], $this->admin)->assertOk();
        $this->authenticatedJson('GET', "/api/caja-chica/responsable/{$empleado->id}", [], $this->admin)->assertOk();
        $this->authenticatedJson('POST', "/api/caja-chica/{$cajaChica->id}/liquidar", [], $this->admin)
            ->assertOk()
            ->assertJsonPath('data.estado', 'Liquidada');
        $this->authenticatedJson('POST', "/api/caja-chica/{$cajaChica->id}/reabrir", [], $this->admin)
            ->assertOk()
            ->assertJsonPath('data.estado', 'Abierta');
        $this->authenticatedJson('GET', '/api/caja-chica/resumen/por-estado', [], $this->admin)->assertOk();

        // Resúmenes y catálogos restantes
        $this->authenticatedJson('GET', '/api/cuentas-por-pagar/por-vencer/list', [], $this->admin)->assertOk();
        $this->authenticatedJson('GET', '/api/comprobantes-recibidos-electronicos/resumen/por-estado', [], $this->admin)->assertOk();
        $this->authenticatedJson('GET', '/api/empleados/activos/list', [], $this->admin)->assertOk();
        $this->authenticatedJson('GET', '/api/etiquetas/todas/list', [], $this->admin)->assertOk();
        $this->authenticatedJson('GET', '/api/etiquetas/estadisticas/uso', [], $this->admin)->assertOk();
        $this->authenticatedJson('GET', '/api/etiquetas/buscar?q=vip', [], $this->admin)->assertOk();
        $this->authenticatedJson('GET', '/api/cabys/categoria/43', [], $this->admin)->assertOk();
    }
}
