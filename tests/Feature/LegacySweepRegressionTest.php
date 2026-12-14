<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Http\Resources\AlmacenResource;
use App\Http\Resources\CajaResource;
use App\Http\Resources\ClienteResource;
use App\Http\Resources\OrdenCompraResource;
use App\Http\Resources\ProductoResource;
use App\Http\Resources\ProveedorResource;
use App\Models\Almacen;
use App\Models\AuditLog;
use App\Models\Caja;
use App\Models\Cliente;
use App\Models\DetalleOrdenCompra;
use App\Models\Empresa;
use App\Models\InventarioProducto;
use App\Models\OrdenCompra;
use App\Models\Producto;
use App\Models\Proveedor;
use App\Models\Sucursal;
use App\Models\Usuario;
use App\Services\AlmacenService;
use App\Services\AuditService;
use App\Services\EncryptionService;
use App\Services\RateLimitingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class LegacySweepRegressionTest extends TestCase
{
    use RefreshDatabase;

    protected Usuario $usuario;
    protected Empresa $empresa;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        $this->seedRoles();
        $this->seedPermisos();
        $this->usuario = $this->createAdminUsuario();
        $this->empresa = $this->usuario->empresa;
    }

    #[Test]
    public function disco_private_esta_configurado_en_filesystems_y_permite_almacenamiento_seguro(): void
    {
        Storage::fake('private');
        $disk = Storage::disk('private');

        $this->assertTrue($disk->put('certificados_fe/test.p12', 'contenido-cifrado'));
        $this->assertSame('contenido-cifrado', $disk->get('certificados_fe/test.p12'));
        $this->assertNotNull(config('filesystems.disks.private'));
        $this->assertSame('private', config('filesystems.disks.private.visibility'));
    }

    #[Test]
    public function audit_service_get_statistics_no_muta_el_query_builder_y_respeta_eventos(): void
    {
        // Limpiar registros de auditoría generados por AuditObserver durante setUp()
        AuditLog::withoutGlobalScopes()->delete();

        AuditLog::create([
            'user_id' => $this->usuario->id,
            'user_email' => $this->usuario->email,
            'user_name' => $this->usuario->nombre,
            'action' => 'created',
            'auditable_type' => Cliente::class,
            'auditable_id' => 1,
            'change_reason' => 'Test created',
            'involves_sensitive_data' => false,
        ]);
        AuditLog::create([
            'user_id' => $this->usuario->id,
            'user_email' => $this->usuario->email,
            'user_name' => $this->usuario->nombre,
            'action' => 'updated',
            'auditable_type' => Producto::class,
            'auditable_id' => 2,
            'change_reason' => 'Test updated',
            'involves_sensitive_data' => true,
        ]);

        $stats = AuditService::getStatistics($this->empresa->id);

        $this->assertSame(2, $stats['total_events']);
        $this->assertSame(1, (int) $stats['events_by_type']['created']);
        $this->assertSame(1, (int) $stats['events_by_type']['updated']);
        $this->assertSame(1, (int) $stats['events_by_model'][Cliente::class]);
        $this->assertSame(1, (int) $stats['events_by_model'][Producto::class]);
        $this->assertSame(1, $stats['critical_events']);
        $this->assertCount(2, $stats['recent_events']);

        // Verifica soporte de listas ['created', 'updated', 'deleted'] en audit.models
        $this->assertTrue(AuditService::shouldAudit(\App\Models\Venta::class, 'created'));
        $this->assertFalse(AuditService::shouldAudit(\App\Models\Venta::class, 'viewed'));
    }

    #[Test]
    public function encryption_service_calcula_hmac_deterministico_y_tolera_campos_ausentes(): void
    {
        Config::set('encryption.options.use_hashed_lookup', true);
        Config::set('encryption.options.hash_algorithm', 'sha256');
        Config::set('encryption.options.hash_column_suffix', '_hash');
        Config::set('encryption.models.DemoModel', [
            'cedula' => ['enabled' => true],
            'cuenta_iban' => ['enabled' => true],
        ]);

        // cuenta_iban no se envía -> NO debe lanzar Undefined array key
        $encrypted = EncryptionService::encryptFields(['cedula' => '3101102835'], 'DemoModel');

        $this->assertNotSame('3101102835', $encrypted['cedula']);
        $this->assertArrayHasKey('cedula_hash', $encrypted);
        $this->assertArrayNotHasKey('cuenta_iban', $encrypted);

        $searchHash = EncryptionService::getHashForSearch('DemoModel', 'cedula', '3101102835');
        $this->assertSame($encrypted['cedula_hash'], $searchHash);
    }

    #[Test]
    public function rate_limiting_service_calcula_reset_in_y_soporta_guests(): void
    {
        $request = Request::create('/api/test', 'GET', [], [], [], ['REMOTE_ADDR' => '198.51.100.10']);

        $this->assertSame('198.51.100.10', RateLimitingService::getIdentifier($request));
        $this->assertSame(1, RateLimitingService::increment($request, 'api'));
        $this->assertGreaterThan(0, RateLimitingService::resetIn($request, 'api'));
    }

    #[Test]
    public function resources_antiguos_exponen_columnas_reales_sin_n_mas_uno_y_almacen_service_excluye_eliminados(): void
    {
        $sucursal = Sucursal::factory()->create(['empresa_id' => $this->empresa->id]);
        $almacenActivo = Almacen::factory()->create([
            'empresa_id' => $this->empresa->id,
            'sucursal_id' => $sucursal->id,
            'es_principal' => true,
            'eliminado' => false,
        ]);
        Almacen::factory()->create([
            'empresa_id' => $this->empresa->id,
            'sucursal_id' => $sucursal->id,
            'es_principal' => false,
            'eliminado' => true,
        ]);

        // AlmacenService::listar() excluye eliminados
        $listed = app(AlmacenService::class)->listar(['empresa_id' => $this->empresa->id]);
        $this->assertSame(1, $listed->total());

        $producto = Producto::factory()->create([
            'empresa_id' => $this->empresa->id,
            'precio_compra' => 1500.00,
            'precio_venta' => 2500.00,
            'controla_inventario' => true,
        ]);
        InventarioProducto::factory()->create([
            'almacen_id' => $almacenActivo->id,
            'producto_id' => $producto->id,
            'stock_actual' => 10,
            'costo_promedio' => 1500.00,
        ]);

        $almacenActivo->load(['sucursal', 'inventariosProductos']);
        $producto->load(['inventarios']);

        $req = Request::create('/');
        DB::enableQueryLog();
        DB::flushQueryLog();
        $almacenArr = (new AlmacenResource($almacenActivo))->toArray($req);
        $productoArr = (new ProductoResource($producto))->toArray($req);
        $queries = DB::getQueryLog();
        DB::disableQueryLog();

        $this->assertCount(0, $queries, 'AlmacenResource y ProductoResource no deben disparar queries N+1');
        $this->assertSame(15000.0, $almacenArr['valor_total_inventario']);
        $this->assertSame(1500.0, $productoArr['precio_compra']);
        $this->assertSame(1500.0, $productoArr['precio_costo']);
        $this->assertSame(10.0, $productoArr['stock_total']);

        $cliente = Cliente::factory()->create([
            'empresa_id' => $this->empresa->id,
            'numero_identificacion' => '3101102835',
            'plazo_credito_dias' => 30,
        ]);
        $clienteArr = (new ClienteResource($cliente))->toArray($req);
        $this->assertSame('3101102835', $clienteArr['numero_identificacion']);
        $this->assertSame('3101102835', $clienteArr['identificacion']);
        $this->assertSame(30, $clienteArr['plazo_credito_dias']);

        $proveedor = Proveedor::factory()->create([
            'empresa_id' => $this->empresa->id,
            'numero_identificacion' => '3102999888',
            'plazo_credito_dias' => 45,
        ]);
        $proveedorArr = (new ProveedorResource($proveedor))->toArray($req);
        $this->assertSame('3102999888', $proveedorArr['numero_identificacion']);
        $this->assertSame(45, $proveedorArr['plazo_credito_dias']);

        $orden = OrdenCompra::factory()->create([
            'empresa_id' => $this->empresa->id,
            'proveedor_id' => $proveedor->id,
            'usuario_id' => $this->usuario->id,
            'subtotal' => 10000,
            'impuesto_total' => 1300,
            'total_orden' => 11300,
        ]);
        DetalleOrdenCompra::factory()->create([
            'orden_compra_id' => $orden->id,
            'producto_id' => $producto->id,
            'cantidad' => 2,
            'precio_unitario' => 5000,
            'subtotal_linea' => 10000,
            'monto_impuesto' => 1300,
            'total_linea' => 11300,
        ]);
        $orden->load(['proveedor', 'detalles']);

        DB::enableQueryLog();
        DB::flushQueryLog();
        $ordenArr = (new OrdenCompraResource($orden))->toArray($req);
        $ordenQueries = DB::getQueryLog();
        DB::disableQueryLog();

        $this->assertCount(0, $ordenQueries, 'OrdenCompraResource no debe disparar N+1 cuando producto no está eager-loaded');
        $this->assertSame(11300.0, $ordenArr['total_orden']);
        $this->assertSame(11300.0, $ordenArr['total']);
        $this->assertSame(1300.0, $ordenArr['impuesto_total']);

        $caja = Caja::factory()->create([
            'empresa_id' => $this->empresa->id,
            'sucursal_id' => $sucursal->id,
        ]);
        $cajaArr = (new CajaResource($caja))->toArray($req);
        $this->assertSame($this->empresa->id, $cajaArr['empresa_id']);
    }
}
