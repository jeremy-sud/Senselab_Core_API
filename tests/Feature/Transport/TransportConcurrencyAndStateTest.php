<?php

declare(strict_types=1);

namespace Tests\Feature\Transport;

use App\Models\BusUnidad;
use App\Models\ComprobanteElectronicoFe;
use App\Models\DetalleVenta;
use App\Models\Empresa;
use App\Models\FeInformacionReferencia;
use App\Models\FeLineaDetalle;
use App\Models\HorarioRuta;
use App\Models\Producto;
use App\Models\Ruta;
use App\Models\TiqueteDetalle;
use App\Models\Usuario;
use App\Models\Venta;
use App\Services\HorarioRutaService;
use App\Services\TiqueteDetalleService;
use App\Services\TransportSeatHoldingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

#[Group('transport')]
class TransportConcurrencyAndStateTest extends TestCase
{
    use RefreshDatabase;

    private Empresa $empresa;
    private Usuario $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedRoles();
        $this->seedPermisos();
        $this->empresa = $this->createEmpresa([
            'nombre' => 'Transportes Pacífico S.A.',
            'num_identificacion_dgt' => '3101555666',
        ]);
        $this->admin = $this->createAdminUsuario(['empresa_id' => $this->empresa->id]);
    }

    /**
     * @return array{0: HorarioRuta, 1: DetalleVenta, 2: BusUnidad}
     */
    private function crearViajeConDetalleVenta(float $tarifa = 5000.0, int $capacidad = 40, ?int $disponibles = null): array
    {
        $ruta = Ruta::factory()->create([
            'empresa_id' => $this->empresa->id,
            'tarifa_base' => $tarifa,
        ]);
        $bus = BusUnidad::factory()->create([
            'empresa_id' => $this->empresa->id,
            'capacidad_asientos' => $capacidad,
        ]);
        $horario = HorarioRuta::factory()->create([
            'empresa_id' => $this->empresa->id,
            'ruta_id' => $ruta->id,
            'bus_id' => $bus->id,
            'fecha_salida' => now()->addDays(2)->toDateString(),
            'hora_salida' => '09:00:00',
            'asientos_disponibles' => $disponibles ?? $capacidad,
            'estado' => 'Programado',
        ]);

        $venta = Venta::factory()->create(['empresa_id' => $this->empresa->id]);
        $producto = Producto::factory()->create(['empresa_id' => $this->empresa->id]);
        $detalle = DetalleVenta::factory()->create([
            'venta_id' => $venta->id,
            'producto_id' => $producto->id,
        ]);

        return [$horario, $detalle, $bus];
    }

    #[Test]
    public function asientos_cambiados_y_reembolsados_quedan_disponibles_para_reventa_y_seatmap(): void
    {
        [$horario, $detalle] = $this->crearViajeConDetalleVenta(4500.0, 40, 40);

        TiqueteDetalle::createForTenant($this->empresa->id, [
            'detalle_venta_id' => $detalle->id,
            'horario_ruta_id' => $horario->id,
            'asiento_numero' => '3',
            'codigo_boleto' => 'TIG-CAMB-001',
            'nombre_pasajero' => 'Pasajero Cambiado',
            'precio_final_tiquete' => 4500.00,
            'estado' => 'Cambiado',
            'activo' => true,
            'eliminado' => false,
        ]);

        TiqueteDetalle::createForTenant($this->empresa->id, [
            'detalle_venta_id' => $detalle->id,
            'horario_ruta_id' => $horario->id,
            'asiento_numero' => '4',
            'codigo_boleto' => 'TIG-REEM-001',
            'nombre_pasajero' => 'Pasajero Reembolsado',
            'precio_final_tiquete' => 4500.00,
            'estado' => 'Reembolsado',
            'activo' => true,
            'eliminado' => false,
        ]);

        // 1. TransportSeatHoldingService::getSeatMap() debe reportar 0 ocupados y 40 disponibles
        $seatMap = app(TransportSeatHoldingService::class)->getSeatMap($horario->id);
        $this->assertSame(0, $seatMap['summary']['booked']);
        $this->assertSame(40, $seatMap['summary']['available']);

        // 2. HorarioRutaService::asientosDisponibles() debe reportar 0 vendidos
        $disp = app(HorarioRutaService::class)->asientosDisponibles($horario);
        $this->assertSame(0, $disp['tiquetes_vendidos']);
        $this->assertSame(40, $disp['asientos_disponibles']);

        // 3. TiqueteDetalleService::mapaAsientos() debe reportar 0 ocupados
        $this->empresa->makeCurrent();
        $mapa = app(TiqueteDetalleService::class)->mapaAsientos($horario->id);
        $this->assertSame(0, $mapa['total_ocupados']);

        // 4. Ambos asientos (#3 y #4) deben poder revenderse sin conflicto
        $this->authenticatedJson('POST', '/api/tiquetes-detalle', [
            'detalle_venta_id' => $detalle->id,
            'horario_ruta_id' => $horario->id,
            'asiento_numero' => '3',
            'nombre_pasajero' => 'Nuevo Comprador 3',
            'precio_final_tiquete' => 4500.00,
        ], $this->admin)->assertStatus(201);

        $this->authenticatedJson('POST', '/api/tiquetes-detalle', [
            'detalle_venta_id' => $detalle->id,
            'horario_ruta_id' => $horario->id,
            'asiento_numero' => '4',
            'nombre_pasajero' => 'Nuevo Comprador 4',
            'precio_final_tiquete' => 4500.00,
        ], $this->admin)->assertStatus(201);
    }

    #[Test]
    public function change_trip_rechaza_asiento_inexistente_en_bus_y_viaje_agotado(): void
    {
        [$tripOrigen, $detalle] = $this->crearViajeConDetalleVenta(5000.0, 40, 39);
        [$tripDestino] = $this->crearViajeConDetalleVenta(5000.0, 40, 40);
        [$tripAgotado] = $this->crearViajeConDetalleVenta(5000.0, 40, 0);

        TiqueteDetalle::createForTenant($this->empresa->id, [
            'detalle_venta_id' => $detalle->id,
            'horario_ruta_id' => $tripOrigen->id,
            'asiento_numero' => '5',
            'codigo_boleto' => 'TIG-SEAT-CHK1',
            'nombre_pasajero' => 'Luis Castro',
            'identificacion_pasajero' => '1-1111-3333',
            'precio_final_tiquete' => 5000.00,
            'estado' => 'Vendido',
            'estado_pago' => 'pagado',
            'activo' => true,
            'eliminado' => false,
        ]);

        // Asiento #99 fuera de capacidad física del bus (40) -> 422
        $this->postJson('/api/v1/transport/tickets/change-trip', [
            'codigo_boleto' => 'TIG-SEAT-CHK1',
            'identificacion_pasajero' => '1-1111-3333',
            'nuevo_horario_ruta_id' => $tripDestino->id,
            'nuevo_asiento_numero' => '99',
        ])->assertStatus(422);

        // Viaje destino con asientos_disponibles = 0 -> 422
        $this->postJson('/api/v1/transport/tickets/change-trip', [
            'codigo_boleto' => 'TIG-SEAT-CHK1',
            'identificacion_pasajero' => '1-1111-3333',
            'nuevo_horario_ruta_id' => $tripAgotado->id,
            'nuevo_asiento_numero' => '10',
        ])->assertStatus(422);
    }

    #[Test]
    public function change_trip_ajusta_disponibilidad_bloquea_clonacion_y_emite_nota_credito_fe_tipo_03_real(): void
    {
        [$tripOrigen, $detalle] = $this->crearViajeConDetalleVenta(6000.0, 40, 39);
        [$tripBarato] = $this->crearViajeConDetalleVenta(4500.0, 40, 40);

        $tiqueteOriginal = TiqueteDetalle::createForTenant($this->empresa->id, [
            'detalle_venta_id' => $detalle->id,
            'horario_ruta_id' => $tripOrigen->id,
            'asiento_numero' => '8',
            'codigo_boleto' => 'TIG-NCFE-0001',
            'nombre_pasajero' => 'Sofía Jiménez',
            'identificacion_pasajero' => '1-1234-5678',
            'precio_final_tiquete' => 6000.00,
            'estado' => 'Vendido',
            'estado_pago' => 'pagado',
            'activo' => true,
            'eliminado' => false,
        ]);

        $res = $this->postJson('/api/v1/transport/tickets/change-trip', [
            'codigo_boleto' => 'TIG-NCFE-0001',
            'identificacion_pasajero' => '1-1234-5678',
            'nuevo_horario_ruta_id' => $tripBarato->id,
            'nuevo_asiento_numero' => '14',
        ]);

        $res->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('comprobante_cambio.tipo_liquidacion', 'saldo_a_favor')
            ->assertJsonPath('comprobante_cambio.saldo_a_favor', 1500)
            ->assertJsonPath('comprobante_cambio.nota_credito.tipo_documento', '03');

        // 1. Disponibilidad ajustada atómicamente (+1 origen, -1 destino)
        $tripOrigen->refresh();
        $tripBarato->refresh();
        $this->assertSame(40, (int) $tripOrigen->asientos_disponibles);
        $this->assertSame(39, (int) $tripBarato->asientos_disponibles);

        // 2. Nota de Crédito Electrónica REAL persistida en BD (nunca string falso 'NC-TIG-...')
        $ncId = (int) $res->json('comprobante_cambio.nota_credito.comprobante_fe_id');
        $consecutivo = (string) $res->json('comprobante_cambio.nota_credito.consecutivo');
        $clave = (string) $res->json('comprobante_cambio.nota_credito.clave');

        $this->assertGreaterThan(0, $ncId);
        $this->assertStringNotContainsString('NC-TIG-', $consecutivo);
        $this->assertSame(20, strlen($consecutivo));
        $this->assertSame(50, strlen($clave));

        $nc = ComprobanteElectronicoFe::withoutGlobalScopes()->find($ncId);
        $this->assertNotNull($nc);
        $this->assertSame('03', $nc->tipo_documento);
        $this->assertSame($this->empresa->id, (int) $nc->empresa_id);
        $this->assertSame(0, bccomp((string) $nc->total_comprobante, '1500.00000', 2));
        $this->assertSame(1, FeLineaDetalle::where('comprobante_id', $nc->id)->count());
        $this->assertSame(1, FeInformacionReferencia::where('comprobante_id', $nc->id)->where('codigo', '02')->count());

        // 3. Reintentar el mismo cambio con el boleto original ya Cambiado -> 422 (cero clonación)
        $tiqueteOriginal->refresh();
        $this->assertSame('Cambiado', $tiqueteOriginal->estado);
        $this->postJson('/api/v1/transport/tickets/change-trip', [
            'codigo_boleto' => 'TIG-NCFE-0001',
            'identificacion_pasajero' => '1-1234-5678',
            'nuevo_horario_ruta_id' => $tripBarato->id,
            'nuevo_asiento_numero' => '15',
        ])->assertStatus(422);
    }

    #[Test]
    public function tiquete_detalle_respeta_hold_ajeno_y_cancela_idempotentemente_sin_inflar_capacidad(): void
    {
        [$horario, $detalle] = $this->crearViajeConDetalleVenta(4500.0, 40, 40);

        // Otro cliente retiene asiento #15 por 10 minutos
        app(TransportSeatHoldingService::class)->holdSeat(
            $horario->id,
            '15',
            'session-cliente-externo',
            null,
            '192.0.2.10'
        );

        // Admin intentando vender el asiento #15 sin poseer la sesión del hold -> 409 Conflict
        $this->authenticatedJson('POST', '/api/tiquetes-detalle', [
            'detalle_venta_id' => $detalle->id,
            'horario_ruta_id' => $horario->id,
            'asiento_numero' => '15',
            'nombre_pasajero' => 'Intruso',
            'precio_final_tiquete' => 4500.00,
        ], $this->admin)->assertStatus(409);

        // Con la misma sesión titular del hold -> 201 y decrementa asientos_disponibles
        $createRes = $this->withHeaders(['X-Session-Id' => 'session-cliente-externo'])
            ->authenticatedJson('POST', '/api/tiquetes-detalle', [
                'detalle_venta_id' => $detalle->id,
                'horario_ruta_id' => $horario->id,
                'asiento_numero' => '15',
                'nombre_pasajero' => 'Titular del Hold',
                'precio_final_tiquete' => 4500.00,
            ], $this->admin);

        $createRes->assertStatus(201);
        $tiqueteId = (int) $createRes->json('data.id');

        $horario->refresh();
        $this->assertSame(39, (int) $horario->asientos_disponibles);

        // Cancelar primera vez -> 40 disponibles
        $this->authenticatedJson('POST', "/api/tiquetes-detalle/{$tiqueteId}/cancelar", [], $this->admin)
            ->assertOk();
        $horario->refresh();
        $this->assertSame(40, (int) $horario->asientos_disponibles);

        // Cancelar segunda vez (idempotente) -> NO debe inflar a 41!
        $this->authenticatedJson('POST', "/api/tiquetes-detalle/{$tiqueteId}/cancelar", [], $this->admin)
            ->assertOk();
        $horario->refresh();
        $this->assertSame(40, (int) $horario->asientos_disponibles);
    }
}
