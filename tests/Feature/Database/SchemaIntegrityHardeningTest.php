<?php

declare(strict_types=1);

namespace Tests\Feature\Database;

use App\Models\ApiKey;
use App\Models\AsientoBloqueoTemporal;
use App\Models\AsientoContable;
use App\Models\AuditoriaActividad;
use App\Models\AuditLog;
use App\Models\BusAsiento;
use App\Models\BusPlantillaAsiento;
use App\Models\Cabys;
use App\Models\Cliente;
use App\Models\ComprobanteElectronicoFe;
use App\Models\ConciliacionBancaria;
use App\Models\Configuracion;
use App\Models\CuentaBancaria;
use App\Models\CuentaContable;
use App\Models\Departamento;
use App\Models\DetalleAsiento;
use App\Models\DetalleVenta;
use App\Models\FeLineaDetalle;
use App\Models\FeLineaImpuesto;
use App\Models\HaciendaComprobante;
use App\Models\HorarioRuta;
use App\Models\ModeloBus;
use App\Models\MovimientoPresupuesto;
use App\Models\Permiso;
use App\Models\Producto;
use App\Models\Rol;
use App\Models\Ruta;
use App\Models\RutaParada;
use App\Models\RutaTarifaTramo;
use App\Models\Subscription;
use App\Models\TenantDomain;
use App\Models\TenantUsage;
use App\Models\TipoCuenta;
use App\Models\TiqueteDetalle;
use App\Models\Usuario;
use App\Models\Venta;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class SchemaIntegrityHardeningTest extends TestCase
{
    #[Test]
    public function monetary_crc_18_2_and_tax_exoneration_100_percent_persist_without_overflow(): void
    {
        $empresa = $this->createEmpresa();
        $sucursal = $this->createSucursal($empresa);
        $usuario = $this->createUsuario(['empresa_id' => $empresa->id]);
        $cliente = Cliente::factory()->create(['empresa_id' => $empresa->id]);

        $venta = Venta::createForTenant($empresa->id, [
            'sucursal_id' => $sucursal->id,
            'usuario_id' => $usuario->id,
            'cliente_id' => $cliente->id,
            'forma_pago_id' => $this->getFormaPago()->id,
            'numero_documento' => 'FAC-BIG-' . uniqid(),
            'fecha_venta' => now(),
            'subtotal' => '221238938.05',
            'monto_impuesto' => '28761061.95',
            'monto_total_venta' => '250000000.00',
            'estado_venta' => 'Completada',
            'moneda' => 'CRC',
        ]);

        $this->assertSame('250000000.00', number_format((float) $venta->fresh()->monto_total_venta, 2, '.', ''));

        $tipoCuenta = TipoCuenta::firstOrCreate(
            ['nombre' => 'Activo Circulante Test'],
            ['naturaleza' => 'Deudora', 'activo' => true]
        );
        $cuenta = CuentaContable::createForTenant($empresa->id, [
            'tipo_cuenta_id' => $tipoCuenta->id,
            'codigo' => '1-01-99',
            'nombre' => 'Bancos CRC',
            'nivel' => 3,
            'acepta_movimientos' => true,
            'activo' => true,
        ]);
        $asiento = AsientoContable::createForTenant($empresa->id, [
            'usuario_id' => $usuario->id,
            'numero_asiento' => 'AS-BIG-' . uniqid(),
            'fecha_asiento' => now()->toDateString(),
            'concepto' => 'Asiento de 250M CRC',
            'total_debe' => '250000000.00',
            'total_haber' => '250000000.00',
            'estado' => 'Borrador',
        ]);
        $detalle = DetalleAsiento::create([
            'asiento_contable_id' => $asiento->id,
            'cuenta_contable_id' => $cuenta->id,
            'debe' => '250000000.00',
            'haber' => '0.00',
            'descripcion' => 'Débito 250M CRC',
            'activo' => true,
        ]);

        $this->assertSame('250000000.00', number_format((float) $detalle->fresh()->debe, 2, '.', ''));

        $comprobante = ComprobanteElectronicoFe::createForTenant($empresa->id, [
            'venta_id' => $venta->id,
            'clave' => '506' . now()->format('dmy') . str_pad((string) random_int(1, 999999999), 41, '0', STR_PAD_LEFT),
            'consecutivo' => '00100001010000000001',
            'tipo_documento' => '01',
            'fecha_emision' => now(),
            'receptor_nombre' => 'Cliente Exonerado',
            'receptor_tipo_identificacion' => '01',
            'receptor_numero_identificacion' => '112340567',
            'condicion_venta' => '01',
            'moneda' => 'CRC',
            'tipo_cambio' => '1.00000',
            'total_venta' => '100000.00000',
            'total_venta_neta' => '100000.00000',
            'total_comprobante' => '100000.00000',
            'estado' => 'pendiente',
        ]);

        $linea = FeLineaDetalle::create([
            'comprobante_id' => $comprobante->id,
            'numero_linea' => 1,
            'codigo' => '8314100000000',
            'codigo_cabys' => '8314100000000',
            'cantidad' => '1.000',
            'unidad_medida' => 'Unid',
            'detalle' => 'Servicio Exonerado 100%',
            'precio_unitario' => '100000.00000',
            'monto_total' => '100000.00000',
            'subtotal' => '100000.00000',
            'monto_total_linea' => '100000.00000',
        ]);

        $impuesto = FeLineaImpuesto::create([
            'linea_detalle_id' => $linea->id,
            'codigo' => '01',
            'codigo_tarifa' => '08',
            'tarifa' => '13.00',
            'monto' => '13000.00000',
            'exoneracion_tipo_documento' => '04',
            'exoneracion_numero_documento' => 'AL-0001-2026',
            'exoneracion_nombre_institucion' => '01',
            'exoneracion_fecha_emision' => now(),
            'exoneracion_porcentaje' => '100.00',
            'exoneracion_monto' => '13000.00000',
        ]);

        $this->assertSame('100.00', number_format((float) $impuesto->fresh()->exoneracion_porcentaje, 2, '.', ''));
    }

    #[Test]
    public function deleting_empresa_with_fiscal_records_fails_with_restrict_fk(): void
    {
        $empresa = $this->createEmpresa();
        $sucursal = $this->createSucursal($empresa);
        $usuario = $this->createUsuario(['empresa_id' => $empresa->id]);
        $cliente = Cliente::factory()->create(['empresa_id' => $empresa->id]);

        Venta::createForTenant($empresa->id, [
            'sucursal_id' => $sucursal->id,
            'usuario_id' => $usuario->id,
            'cliente_id' => $cliente->id,
            'forma_pago_id' => $this->getFormaPago()->id,
            'numero_documento' => 'FAC-RST-' . uniqid(),
            'fecha_venta' => now(),
            'subtotal' => '10000.00',
            'monto_impuesto' => '1300.00',
            'monto_total_venta' => '11300.00',
            'estado_venta' => 'Completada',
            'moneda' => 'CRC',
        ]);

        if (DB::getDriverName() === 'sqlite') {
            DB::statement('PRAGMA foreign_keys = ON');
        }

        $this->expectException(QueryException::class);
        DB::table('empresas')->where('id', $empresa->id)->delete();
    }

    #[Test]
    public function custom_soft_deletes_prevents_bulk_hard_delete_and_restores_cleanly(): void
    {
        $empresa = $this->createEmpresa();
        $usuario = $this->createUsuario(['empresa_id' => $empresa->id]);
        $this->actingAs($usuario);

        $producto = Producto::createForTenant($empresa->id, [
            'codigo' => 'SKU-SD-' . uniqid(),
            'nombre' => 'Producto SoftDelete',
            'precio_venta' => '5000.00',
            'precio_compra' => '3000.00',
            'activo' => true,
        ]);

        // Bulk Builder::where()->delete() MUST soft-delete instead of hard-deleting
        $affected = Producto::withoutGlobalScopes()
            ->where('id', $producto->id)
            ->delete();

        $this->assertSame(1, $affected);
        $this->assertNull(Producto::withoutGlobalScope(\App\Scopes\TenantScope::class)->find($producto->id));

        $trashed = Producto::withoutGlobalScope(\App\Scopes\TenantScope::class)
            ->withTrashed()
            ->find($producto->id);

        $this->assertNotNull($trashed);
        $this->assertTrue((bool) $trashed->eliminado);

        // Chained onlyTrashed() on Builder
        $onlyTrashedCount = Producto::withoutGlobalScope(\App\Scopes\TenantScope::class)
            ->onlyTrashed()
            ->where('id', $producto->id)
            ->count();
        $this->assertSame(1, $onlyTrashedCount);

        // restore() resets eliminado=false, activo=true, and $model->exists=true so save() updates cleanly
        $this->assertTrue($trashed->restore());
        $this->assertFalse((bool) $trashed->eliminado);
        $this->assertTrue((bool) $trashed->activo);
        $this->assertTrue($trashed->exists);

        $trashed->nombre = 'Producto Restaurado';
        $this->assertTrue($trashed->save());
        $this->assertSame('Producto Restaurado', $trashed->fresh()->nombre);

        // HasAuditFields does NOT double-encode JSON arrays and masks sensitive fields
        $audit = AuditoriaActividad::withoutGlobalScope(\App\Scopes\TenantScope::class)
            ->where('tabla', 'productos')
            ->where('registro_id', $producto->id)
            ->orderByDesc('id')
            ->first();

        $this->assertNotNull($audit);
        $this->assertIsArray($audit->datos_nuevos);
        $this->assertSame('Producto Restaurado', $audit->datos_nuevos['nombre'] ?? null);
    }

    #[Test]
    public function cancelled_ticket_releases_seat_and_soft_deleted_cuenta_contable_allows_code_reuse(): void
    {
        $empresa = $this->createEmpresa();
        $sucursal = $this->createSucursal($empresa);
        $usuario = $this->createUsuario(['empresa_id' => $empresa->id]);
        $cliente = Cliente::factory()->create(['empresa_id' => $empresa->id]);

        $ruta = Ruta::factory()->create(['empresa_id' => $empresa->id]);
        $paradaOrigen = RutaParada::factory()->create([
            'empresa_id' => $empresa->id,
            'ruta_id' => $ruta->id,
            'orden' => 1,
        ]);
        $paradaDestino = RutaParada::factory()->create([
            'empresa_id' => $empresa->id,
            'ruta_id' => $ruta->id,
            'orden' => 2,
        ]);
        $horario = HorarioRuta::factory()->create([
            'empresa_id' => $empresa->id,
            'ruta_id' => $ruta->id,
        ]);

        $producto = Producto::createForTenant($empresa->id, [
            'codigo' => 'TIQ-' . uniqid(),
            'nombre' => 'Boleto Bus',
            'precio_venta' => '3500.00',
            'precio_compra' => '0.00',
            'activo' => true,
        ]);

        $venta = Venta::createForTenant($empresa->id, [
            'sucursal_id' => $sucursal->id,
            'usuario_id' => $usuario->id,
            'cliente_id' => $cliente->id,
            'forma_pago_id' => $this->getFormaPago()->id,
            'numero_documento' => 'FAC-BUS-' . uniqid(),
            'fecha_venta' => now(),
            'subtotal' => '3500.00',
            'monto_impuesto' => '0.00',
            'monto_total_venta' => '3500.00',
            'estado_venta' => 'Completada',
            'moneda' => 'CRC',
        ]);

        $detalleVenta = DetalleVenta::create([
            'venta_id' => $venta->id,
            'producto_id' => $producto->id,
            'cantidad' => 1,
            'precio_unitario' => '3500.00',
            'subtotal_linea' => '3500.00',
            'activo' => true,
        ]);

        $tiquete1 = TiqueteDetalle::createForTenant($empresa->id, [
            'detalle_venta_id' => $detalleVenta->id,
            'horario_ruta_id' => $horario->id,
            'parada_origen_id' => $paradaOrigen->id,
            'parada_destino_id' => $paradaDestino->id,
            'asiento_numero' => '14A',
            'codigo_boleto' => 'BOL-1-' . uniqid(),
            'nombre_pasajero' => 'Pasajero Uno',
            'precio_final_tiquete' => '3500.00',
            'estado' => 'Emitido',
            'activo' => true,
        ]);

        // Selling the exact same seat+segment while active MUST fail unique constraint
        $duplicateFailed = false;
        try {
            TiqueteDetalle::createForTenant($empresa->id, [
                'detalle_venta_id' => $detalleVenta->id,
                'horario_ruta_id' => $horario->id,
                'parada_origen_id' => $paradaOrigen->id,
                'parada_destino_id' => $paradaDestino->id,
                'asiento_numero' => '14A',
                'codigo_boleto' => 'BOL-DUP-' . uniqid(),
                'nombre_pasajero' => 'Pasajero Duplicado',
                'precio_final_tiquete' => '3500.00',
                'estado' => 'Emitido',
                'activo' => true,
            ]);
        } catch (QueryException) {
            $duplicateFailed = true;
        }
        $this->assertTrue($duplicateFailed, 'Active duplicate seat on same segment must be rejected by DB.');

        // Mark first ticket as Cancelado -> same seat MUST now be sellable again
        $tiquete1->update(['estado' => 'Cancelado']);

        $tiquete2 = TiqueteDetalle::createForTenant($empresa->id, [
            'detalle_venta_id' => $detalleVenta->id,
            'horario_ruta_id' => $horario->id,
            'parada_origen_id' => $paradaOrigen->id,
            'parada_destino_id' => $paradaDestino->id,
            'asiento_numero' => '14A',
            'codigo_boleto' => 'BOL-2-' . uniqid(),
            'nombre_pasajero' => 'Pasajero Reasignado',
            'precio_final_tiquete' => '3500.00',
            'estado' => 'Emitido',
            'activo' => true,
        ]);
        $this->assertNotNull($tiquete2->id);

        // CuentaContable unique active (empresa_id, codigo) allows reuse after soft-delete
        $tipoCuenta = TipoCuenta::firstOrCreate(
            ['nombre' => 'Gastos Operativos Test'],
            ['naturaleza' => 'Deudora', 'activo' => true]
        );
        $cuenta1 = CuentaContable::createForTenant($empresa->id, [
            'tipo_cuenta_id' => $tipoCuenta->id,
            'codigo' => '5-01-01',
            'nombre' => 'Gasto Inicial',
            'nivel' => 3,
            'acepta_movimientos' => true,
            'activo' => true,
        ]);
        $cuenta1->delete();

        $cuenta2 = CuentaContable::createForTenant($empresa->id, [
            'tipo_cuenta_id' => $tipoCuenta->id,
            'codigo' => '5-01-01',
            'nombre' => 'Gasto Reutilizado',
            'nivel' => 3,
            'acepta_movimientos' => true,
            'activo' => true,
        ]);
        $this->assertNotSame($cuenta1->id, $cuenta2->id);
    }

    #[Test]
    public function configuracion_active_scopes_modelobus_timestamps_pivots_and_db_config_work_cleanly(): void
    {
        $empresa = $this->createEmpresa();
        $usuario = $this->createUsuario(['empresa_id' => $empresa->id]);

        // Configuracion::obtenerPorClave() works with activo/eliminado columns
        Configuracion::createForTenant($empresa->id, [
            'clave' => 'fe.ambiente_test',
            'valor' => 'stag',
            'tipo_dato' => Configuracion::TIPO_STRING,
            'descripcion' => 'Ambiente FE test',
            'activo' => true,
        ]);
        $this->assertSame('stag', Configuracion::obtenerPorClave($empresa->id, 'fe.ambiente_test'));

        // CuentaBancaria::activo() uses feminine column 'activa' without SQL error
        CuentaBancaria::createForTenant($empresa->id, [
            'banco' => 'BAC San José',
            'numero_cuenta' => 'CR05015202001026284066',
            'tipo_cuenta' => 'corriente',
            'moneda' => 'CRC',
            'saldo_actual' => '100000.00',
            'activa' => true,
        ]);
        $this->assertSame(1, CuentaBancaria::withoutGlobalScope(\App\Scopes\TenantScope::class)->where('empresa_id', $empresa->id)->activo()->count());

        // ModeloBus persists creado_en / actualizado_en timestamps
        $modeloBus = ModeloBus::create([
            'nombre' => 'Marcopolo Paradiso G8',
            'marca' => 'Marcopolo',
            'capacidad_estandar' => 56,
            'activo' => true,
        ]);
        $this->assertNotNull($modeloBus->fresh()->creado_en);
        $this->assertNotNull($modeloBus->fresh()->actualizado_en);

        // 4 withTimestamps('creado_en', 'actualizado_en') pivot relations operate without SQL errors
        $rol = Rol::create([
            'nombre' => 'Rol Pivot Test ' . uniqid(),
            'descripcion' => 'Test pivot timestamps',
            'activo' => true,
        ]);
        $permiso = Permiso::create([
            'nombre' => 'permiso.pivot.' . uniqid(),
            'slug' => 'permiso-pivot-' . uniqid(),
            'modulo' => 'testing',
            'descripcion' => 'Permiso pivot timestamps',
            'activo' => true,
        ]);

        $usuario->roles()->attach($rol->id);
        $rol->permisos()->attach($permiso->id);
        $this->assertSame(1, $usuario->roles()->count());
        $this->assertSame(1, $rol->usuarios()->count());
        $this->assertSame(1, $rol->permisos()->count());
        $this->assertSame(1, $permiso->roles()->count());

        // DB-10: no empty read/write arrays when DB_READ_WRITE_SPLIT=false & explicit InnoDB engine
        $mysqlConfig = config('database.connections.mysql');
        $this->assertSame('InnoDB', $mysqlConfig['engine']);
        if (! env('DB_READ_WRITE_SPLIT', false)) {
            $this->assertArrayNotHasKey('read', $mysqlConfig);
            $this->assertArrayNotHasKey('write', $mysqlConfig);
        }
    }

    #[Test]
    public function all_15_newly_created_factories_persist_cleanly(): void
    {
        $empresa = $this->createEmpresa();

        $this->assertNotNull(ApiKey::factory()->create(['empresa_id' => $empresa->id])->id);
        $this->assertNotNull(AuditLog::factory()->create()->id);
        $this->assertNotNull(Cabys::factory()->create()->id);
        $this->assertNotNull(Departamento::factory()->create()->id);
        $this->assertNotNull(Subscription::factory()->create(['empresa_id' => $empresa->id])->id);
        $this->assertNotNull(TenantDomain::factory()->create(['empresa_id' => $empresa->id])->id);
        $this->assertNotNull(TenantUsage::factory()->create()->id);

        $plantilla = BusPlantillaAsiento::factory()->create(['empresa_id' => $empresa->id]);
        $this->assertNotNull($plantilla->id);
        $this->assertNotNull(BusAsiento::factory()->create([
            'empresa_id' => $empresa->id,
            'plantilla_id' => $plantilla->id,
        ])->id);

        $ruta = Ruta::factory()->create(['empresa_id' => $empresa->id]);
        $parada1 = RutaParada::factory()->create(['empresa_id' => $empresa->id, 'ruta_id' => $ruta->id, 'orden' => 10]);
        $parada2 = RutaParada::factory()->create(['empresa_id' => $empresa->id, 'ruta_id' => $ruta->id, 'orden' => 20]);
        $this->assertNotNull(RutaTarifaTramo::factory()->create([
            'empresa_id' => $empresa->id,
            'ruta_id' => $ruta->id,
            'parada_origen_id' => $parada1->id,
            'parada_destino_id' => $parada2->id,
        ])->id);

        $horario = HorarioRuta::factory()->create(['empresa_id' => $empresa->id, 'ruta_id' => $ruta->id]);
        $this->assertNotNull(AsientoBloqueoTemporal::factory()->create([
            'empresa_id' => $empresa->id,
            'horario_ruta_id' => $horario->id,
        ])->id);

        $cuentaBancaria = CuentaBancaria::factory()->create(['empresa_id' => $empresa->id]);
        $this->assertNotNull(ConciliacionBancaria::factory()->create([
            'empresa_id' => $empresa->id,
            'cuenta_bancaria_id' => $cuentaBancaria->id,
        ])->id);

        $this->assertNotNull(HaciendaComprobante::factory()->create(['empresa_id' => $empresa->id])->id);
        $this->assertNotNull(MovimientoPresupuesto::factory()->create(['empresa_id' => $empresa->id])->id);
    }
}
