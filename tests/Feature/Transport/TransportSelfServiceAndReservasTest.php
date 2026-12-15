<?php

declare(strict_types=1);

namespace Tests\Feature\Transport;

use App\Models\BusUnidad;
use App\Models\Cliente;
use App\Models\DetalleVenta;
use App\Models\Empresa;
use App\Models\HorarioRuta;
use App\Models\Reserva;
use App\Models\Ruta;
use App\Models\TiqueteDetalle;
use App\Models\Usuario;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Cobertura integral de Reservas (incluyendo ReservaPolicy reparada en FASE 55)
 * y Transporte Self-Service (Seat Holding, Change Trip, Verify Failed Booking).
 */
#[Group('transport')]
class TransportSelfServiceAndReservasTest extends TestCase
{
    use RefreshDatabase;

    private Empresa $empresaA;
    private Empresa $empresaB;
    private Usuario $adminA;
    private Usuario $adminB;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedRoles();
        $this->seedPermisos();

        $this->empresaA = $this->createEmpresa(['nombre' => 'Transportes A S.A.']);
        $this->empresaB = $this->createEmpresa(['nombre' => 'Transportes B S.A.']);

        $this->adminA = $this->createAdminUsuario(['empresa_id' => $this->empresaA->id]);
        $this->adminB = $this->createAdminUsuario(['empresa_id' => $this->empresaB->id]);
    }

    #[Test]
    public function reservas_crud_completo_y_aislamiento_cross_tenant(): void
    {
        $clienteA = Cliente::factory()->create(['empresa_id' => $this->empresaA->id]);

        // POST /api/reservas → 201
        $createRes = $this->authenticatedJson('POST', '/api/reservas', [
            'cliente_id' => $clienteA->id,
            'servicio' => 'Charter San José - Liberia',
            'fecha_inicio' => now()->addDays(3)->format('Y-m-d H:i:s'),
            'fecha_fin' => now()->addDays(3)->addHours(4)->format('Y-m-d H:i:s'),
            'estado' => 'pendiente',
            'monto_total' => 75000.00,
            'notas' => 'Reserva corporativa',
        ], $this->adminA);

        $createRes->assertStatus(201);
        $reservaId = (int) $createRes->json('data.id');
        $this->assertGreaterThan(0, $reservaId);

        // GET /api/reservas → 200 y contiene la reserva
        $this->authenticatedJson('GET', '/api/reservas', [], $this->adminA)
            ->assertStatus(200)
            ->assertJsonFragment(['servicio' => 'Charter San José - Liberia']);

        // GET /api/reservas/{id} por mismo tenant → 200
        $this->authenticatedJson('GET', "/api/reservas/{$reservaId}", [], $this->adminA)
            ->assertStatus(200)
            ->assertJsonPath('data.id', $reservaId);

        // GET /api/reservas/{id} por otro tenant → 404 (scope BelongsToTenant)
        $this->authenticatedJson('GET', "/api/reservas/{$reservaId}", [], $this->adminB)
            ->assertStatus(404);

        // PUT /api/reservas/{id} → 200
        $this->authenticatedJson('PUT', "/api/reservas/{$reservaId}", [
            'estado' => 'confirmada',
            'notas' => 'Confirmada por operaciones',
        ], $this->adminA)
            ->assertStatus(200)
            ->assertJsonPath('data.estado', 'confirmada');

        // DELETE /api/reservas/{id} → 200 (soft delete)
        $this->authenticatedJson('DELETE', "/api/reservas/{$reservaId}", [], $this->adminA)
            ->assertStatus(200);

        $this->assertSoftDeleted('reservas', ['id' => $reservaId], null, 'eliminado_en');
    }

    #[Test]
    public function seat_holding_retiene_detecta_conflicto_y_libera_con_token_criptografico(): void
    {
        $ruta = Ruta::factory()->create(['empresa_id' => $this->empresaA->id, 'tarifa_base' => 4500]);
        $bus = BusUnidad::factory()->create(['empresa_id' => $this->empresaA->id, 'capacidad_asientos' => 40]);
        $trip = HorarioRuta::factory()->create([
            'empresa_id' => $this->empresaA->id,
            'ruta_id' => $ruta->id,
            'bus_id' => $bus->id,
            'fecha_salida' => now()->addDays(2)->toDateString(),
            'hora_salida' => '08:00:00',
            'asientos_disponibles' => 40,
            'estado' => 'Programado',
        ]);

        // 1. Obtener mapa de asientos
        $mapRes = $this->getJson("/api/v1/transport/trips/{$trip->id}/seatmap");
        $mapRes->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.summary.total_seats', 40)
            ->assertJsonPath('data.summary.available', 40);

        // 2. Retener asiento #5 (session-1)
        $holdRes = $this->postJson("/api/v1/transport/trips/{$trip->id}/hold-seat", [
            'seat_number' => '5',
            'session_id' => 'sess-user-1',
        ]);
        $holdRes->assertStatus(200)
            ->assertJsonPath('data.status', 'locked');

        $tokenBloqueo = (string) $holdRes->json('data.token_bloqueo');
        $this->assertNotEmpty($tokenBloqueo);

        // 3. Otra sesión intenta retener asiento #5 → 409 Conflict
        $this->postJson("/api/v1/transport/trips/{$trip->id}/hold-seat", [
            'seat_number' => '5',
            'session_id' => 'sess-user-2',
        ])->assertStatus(409);

        // 4. Liberar con token inválido → 403
        $this->postJson("/api/v1/transport/trips/{$trip->id}/release-seat", [
            'seat_number' => '5',
            'token_bloqueo' => 'token-forjado-invalido',
        ])->assertStatus(403);

        // 5. Liberar con token válido → 200
        $this->postJson("/api/v1/transport/trips/{$trip->id}/release-seat", [
            'seat_number' => '5',
            'token_bloqueo' => $tokenBloqueo,
        ])->assertStatus(200)
            ->assertJsonPath('data.released', true);
    }

    #[Test]
    public function verify_failed_booking_audita_y_exige_evidencia_antes_de_reemitir(): void
    {
        // Referencia inexistente: audit responde 200 con no_verificado
        $auditRes = $this->authenticatedJson('POST', '/api/v1/transport/tickets/verify-failed-booking', [
            'referencia_pasarela' => 'PAY-UNKNOWN-999',
            'action' => 'audit',
        ], $this->adminA);

        $auditRes->assertStatus(200)
            ->assertJsonPath('auditoria.estado_cobro', 'no_verificado')
            ->assertJsonPath('auditoria.estado_emision', 'no_emitido');

        // Reissue sin cobro verificado → 422
        $this->authenticatedJson('POST', '/api/v1/transport/tickets/verify-failed-booking', [
            'referencia_pasarela' => 'PAY-UNKNOWN-999',
            'action' => 'reissue',
        ], $this->adminA)->assertStatus(422);

        // Refund sin registro previo → 404
        $this->authenticatedJson('POST', '/api/v1/transport/tickets/verify-failed-booking', [
            'referencia_pasarela' => 'PAY-UNKNOWN-999',
            'action' => 'refund',
        ], $this->adminA)->assertStatus(404);
    }

    #[Test]
    public function change_trip_cambia_boleto_con_anticipacion_valida(): void
    {
        $ruta = Ruta::factory()->create(['empresa_id' => $this->empresaA->id, 'tarifa_base' => 5000]);
        $bus = BusUnidad::factory()->create(['empresa_id' => $this->empresaA->id, 'capacidad_asientos' => 40]);

        $tripOrigen = HorarioRuta::factory()->create([
            'empresa_id' => $this->empresaA->id,
            'ruta_id' => $ruta->id,
            'bus_id' => $bus->id,
            'fecha_salida' => now()->addDays(2)->toDateString(),
            'hora_salida' => '09:00:00',
            'asientos_disponibles' => 39,
            'estado' => 'Programado',
        ]);

        $tripDestino = HorarioRuta::factory()->create([
            'empresa_id' => $this->empresaA->id,
            'ruta_id' => $ruta->id,
            'bus_id' => $bus->id,
            'fecha_salida' => now()->addDays(3)->toDateString(),
            'hora_salida' => '14:00:00',
            'asientos_disponibles' => 40,
            'estado' => 'Programado',
        ]);

        $detalleVenta = DetalleVenta::factory()->create();

        $tiquete = TiqueteDetalle::createForTenant($this->empresaA->id, [
            'detalle_venta_id' => $detalleVenta->id,
            'horario_ruta_id' => $tripOrigen->id,
            'asiento_numero' => '10',
            'codigo_boleto' => 'TIG-TEST0001',
            'nombre_pasajero' => 'Ana Rojas',
            'identificacion_pasajero' => '1-1234-5678',
            'precio_final_tiquete' => 5000.00,
            'estado' => 'Vendido',
            'estado_pago' => 'pagado',
            'activo' => true,
            'eliminado' => false,
        ]);

        $res = $this->postJson('/api/v1/transport/tickets/change-trip', [
            'codigo_boleto' => 'TIG-TEST0001',
            'identificacion_pasajero' => '1-1234-5678',
            'nuevo_horario_ruta_id' => $tripDestino->id,
            'nuevo_asiento_numero' => '12',
        ]);

        $res->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonPath('boleto_nuevo.asiento_numero', '12')
            ->assertJsonPath('boleto_nuevo.horario_ruta_id', $tripDestino->id);

        $tiquete->refresh();
        $this->assertSame('Cambiado', $tiquete->estado);
    }
}
