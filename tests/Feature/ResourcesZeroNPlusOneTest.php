<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Http\Resources\DetalleEntradaInventarioResource;
use App\Http\Resources\DetallePresupuestoResource;
use App\Http\Resources\DetalleSalidaInventarioResource;
use App\Http\Resources\EntradaInventarioResource;
use App\Http\Resources\HorarioRutaResource;
use App\Http\Resources\NotificacionResource;
use App\Http\Resources\PagoNominaResource;
use App\Http\Resources\SalidaInventarioResource;
use App\Http\Resources\TipoCuentaResource;
use App\Http\Resources\TiqueteDetalleResource;
use App\Models\Almacen;
use App\Models\BusUnidad;
use App\Models\Cargo;
use App\Models\CategoriaProducto;
use App\Models\CuentaContable;
use App\Models\DetalleEntradaInventario;
use App\Models\DetallePresupuesto;
use App\Models\DetalleSalidaInventario;
use App\Models\Empleado;
use App\Models\Empresa;
use App\Models\EntradaInventario;
use App\Models\HorarioRuta;
use App\Models\ModeloBus;
use App\Models\Notificacion;
use App\Models\PagoNomina;
use App\Models\PeriodoNomina;
use App\Models\Presupuesto;
use App\Models\Producto;
use App\Models\Ruta;
use App\Models\SalidaInventario;
use App\Models\Sucursal;
use App\Models\TipoCuenta;
use App\Models\TiqueteDetalle;
use App\Models\UnidadMedida;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Certificación estricta 0 N+1 sobre los 10 API Resources auditados en PERF-08 (FASE 57 — v6.0.0 GA).
 *
 * Activa `Model::preventLazyLoading(true)` en modo de excepción real (sin silenciar en log)
 * para garantizar que ningún Resource dispare lazy loading si la relación no fue eager-loaded.
 */
class ResourcesZeroNPlusOneTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // Activar excepción estricta LazyLoadingViolationException en cada test de esta suite
        Model::preventLazyLoading(true);
        Model::handleLazyLoadingViolationUsing(static function (Model $model, string $relation): void {
            throw new \Illuminate\Database\LazyLoadingViolationException($model, $relation);
        });
    }

    protected function tearDown(): void
    {
        Model::handleLazyLoadingViolationUsing(null);
        parent::tearDown();
    }

    #[Test]
    public function all_10_audited_resources_serialize_without_lazy_loading_violations(): void
    {
        $empresa = Empresa::factory()->create();
        $empresa->makeCurrent();

        $usuario = $this->createAdminUsuario(['empresa_id' => $empresa->id]);

        // 1. NotificacionResource (relación polimórfica `entidad`)
        $notificacion = Notificacion::factory()->create([
            'empresa_id' => $empresa->id,
            'usuario_id' => $usuario->id,
        ]);
        $notificacionFresh = Notificacion::withoutGlobalScopes()->findOrFail($notificacion->id);
        $notifData = (new NotificacionResource($notificacionFresh))->toArray(Request::create('/api/notificaciones'));
        $this->assertSame($notificacion->id, $notifData['id']);

        // 2. HorarioRutaResource (bus + bus.modelo)
        $modeloBus = ModeloBus::factory()->create();
        $bus = BusUnidad::factory()->create([
            'empresa_id' => $empresa->id,
            'modelo_id' => $modeloBus->id,
        ]);
        $ruta = Ruta::factory()->create(['empresa_id' => $empresa->id]);
        $horario = HorarioRuta::factory()->create([
            'empresa_id' => $empresa->id,
            'ruta_id' => $ruta->id,
            'bus_id' => $bus->id,
        ]);

        // Sin eager loading: 0 lazy loads
        $horarioBare = HorarioRuta::withoutGlobalScopes()->findOrFail($horario->id);
        $horarioBareData = (new HorarioRutaResource($horarioBare))->toArray(Request::create('/api/horarios-rutas'));
        $this->assertSame(0, $horarioBareData['porcentaje_ocupacion']);

        // Con `bus` pero sin `bus.modelo`: 0 lazy loads
        $horarioWithBusOnly = HorarioRuta::withoutGlobalScopes()->with('bus')->findOrFail($horario->id);
        $horarioBusData = (new HorarioRutaResource($horarioWithBusOnly))->toArray(Request::create('/api/horarios-rutas'));
        $this->assertSame($bus->id, $horarioBusData['bus']['id']);
        $this->assertNull($horarioBusData['bus']['modelo']);

        // 3. TipoCuentaResource (?include_cuentas=1 sin eager loading)
        $tipoCuenta = TipoCuenta::factory()->create();
        $tipoBare = TipoCuenta::findOrFail($tipoCuenta->id);
        $tipoData = (new TipoCuentaResource($tipoBare))->toArray(Request::create('/api/tipos-cuentas?include_cuentas=1'));
        $this->assertSame($tipoCuenta->id, $tipoData['id']);

        // 4. TiqueteDetalleResource (horarioRuta sin ruta ni bus cargados)
        $tiquete = TiqueteDetalle::factory()->create([
            'empresa_id' => $empresa->id,
            'horario_ruta_id' => $horario->id,
        ]);
        $tiquetePartial = TiqueteDetalle::withoutGlobalScopes()->with('horarioRuta')->findOrFail($tiquete->id);
        $tiqueteData = (new TiqueteDetalleResource($tiquetePartial))->toArray(Request::create('/api/tiquetes-detalle'));
        $this->assertNull($tiqueteData['horario_ruta']['ruta']);
        $this->assertNull($tiqueteData['horario_ruta']['bus']);

        // 5 & 7. SalidaInventarioResource + DetalleSalidaInventarioResource
        $sucursal = Sucursal::factory()->create(['empresa_id' => $empresa->id]);
        $almacen = Almacen::factory()->create([
            'empresa_id' => $empresa->id,
            'sucursal_id' => $sucursal->id,
        ]);
        $unidad = UnidadMedida::factory()->create();
        $categoria = CategoriaProducto::factory()->create();
        $producto = Producto::factory()->create([
            'empresa_id' => $empresa->id,
            'unidad_medida_id' => $unidad->id,
            'categoria_id' => $categoria->id,
        ]);

        $salida = SalidaInventario::factory()->create([
            'empresa_id' => $empresa->id,
            'almacen_id' => $almacen->id,
        ]);
        $detalleSalida = DetalleSalidaInventario::factory()->create([
            'salida_inventario_id' => $salida->id,
            'producto_id' => $producto->id,
        ]);

        $salidaPartial = SalidaInventario::withoutGlobalScopes()->with(['almacen', 'detalles'])->findOrFail($salida->id);
        $salidaData = (new SalidaInventarioResource($salidaPartial))->toArray(Request::create('/api/salidas-inventario'));
        $this->assertNull($salidaData['almacen']['sucursal']);
        $this->assertNull($salidaData['detalles'][0]['producto']);

        $detSalidaPartial = DetalleSalidaInventario::withoutGlobalScopes()->with('producto')->findOrFail($detalleSalida->id);
        $detSalidaData = (new DetalleSalidaInventarioResource($detSalidaPartial))->toArray(Request::create('/api/detalles-salida'));
        $this->assertNull($detSalidaData['producto']['unidad_medida']);
        $this->assertNull($detSalidaData['producto']['categoria']);

        // 6 & 8. EntradaInventarioResource + DetalleEntradaInventarioResource
        $entrada = EntradaInventario::factory()->create([
            'empresa_id' => $empresa->id,
            'almacen_id' => $almacen->id,
        ]);
        $detalleEntrada = DetalleEntradaInventario::factory()->create([
            'entrada_inventario_id' => $entrada->id,
            'producto_id' => $producto->id,
        ]);

        $entradaPartial = EntradaInventario::withoutGlobalScopes()->with(['almacen', 'detalles'])->findOrFail($entrada->id);
        $entradaData = (new EntradaInventarioResource($entradaPartial))->toArray(Request::create('/api/entradas-inventario'));
        $this->assertNull($entradaData['almacen']['sucursal']);
        $this->assertNull($entradaData['detalles'][0]['producto']);

        $detEntradaPartial = DetalleEntradaInventario::withoutGlobalScopes()->with('producto')->findOrFail($detalleEntrada->id);
        $detEntradaData = (new DetalleEntradaInventarioResource($detEntradaPartial))->toArray(Request::create('/api/detalles-entrada'));
        $this->assertNull($detEntradaData['producto']['unidad_medida']);
        $this->assertNull($detEntradaData['producto']['categoria']);

        // 9. PagoNominaResource (empleado sin cargo)
        $cargo = Cargo::factory()->create();
        $empleado = Empleado::factory()->create([
            'empresa_id' => $empresa->id,
            'cargo_id' => $cargo->id,
        ]);
        $periodo = PeriodoNomina::factory()->create(['empresa_id' => $empresa->id]);
        $pagoNomina = PagoNomina::factory()->create([
            'empresa_id' => $empresa->id,
            'empleado_id' => $empleado->id,
            'periodo_nomina_id' => $periodo->id,
        ]);

        $pagoPartial = PagoNomina::withoutGlobalScopes()->with('empleado')->findOrFail($pagoNomina->id);
        $pagoData = (new PagoNominaResource($pagoPartial))->toArray(Request::create('/api/pagos-nomina'));
        $this->assertNull($pagoData['empleado']['cargo']);

        // 10. DetallePresupuestoResource (cuentaContable sin tipoCuenta)
        $cuenta = CuentaContable::factory()->create([
            'empresa_id' => $empresa->id,
            'tipo_cuenta_id' => $tipoCuenta->id,
        ]);
        $presupuesto = Presupuesto::factory()->create(['empresa_id' => $empresa->id]);
        $detPresupuesto = DetallePresupuesto::factory()->create([
            'presupuesto_id' => $presupuesto->id,
            'cuenta_contable_id' => $cuenta->id,
        ]);

        $detPresPartial = DetallePresupuesto::withoutGlobalScopes()->with('cuentaContable')->findOrFail($detPresupuesto->id);
        $detPresData = (new DetallePresupuestoResource($detPresPartial))->toArray(Request::create('/api/detalles-presupuesto'));
        $this->assertNull($detPresData['cuenta_contable']['tipo_cuenta']);
    }

    #[Test]
    public function fase_22_dead_artifacts_remain_removed_and_sticky_database_config_active(): void
    {
        $this->assertFileDoesNotExist(base_path('app/Traits/UseReadReplica.php'));
        $this->assertFileDoesNotExist(base_path('config/horizon.php'));
        $this->assertFileExists(base_path('docs/architecture/ADR-003-runtime-queues-scalability-v6.md'));
        $this->assertNull(config('database.connections.mysql_read'));
        $this->assertTrue((bool) config('database.connections.mysql.sticky'));
    }
}
