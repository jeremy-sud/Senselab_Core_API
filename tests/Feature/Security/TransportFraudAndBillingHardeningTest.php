<?php

declare(strict_types=1);

namespace Tests\Feature\Security;

use App\Models\BusUnidad;
use App\Models\DetalleVenta;
use App\Models\HorarioRuta;
use App\Models\ModeloBus;
use App\Models\Producto;
use App\Models\Ruta;
use App\Models\Subscription;
use App\Models\TiqueteDetalle;
use App\Models\Venta;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class TransportFraudAndBillingHardeningTest extends TestCase
{
    use RefreshDatabase;

    private function createTripForEmpresa(int $empresaId, float $tarifaBase = 5000.0): HorarioRuta
    {
        $modelo = ModeloBus::create([
            'nombre' => 'Volvo Test ' . $empresaId . '-' . random_int(100, 999),
            'marca' => 'Volvo',
            'capacidad_asientos' => 40,
            'activo' => true,
            'eliminado' => false,
        ]);

        $bus = BusUnidad::createForTenant($empresaId, [
            'modelo_id' => $modelo->id,
            'placa' => 'BUS-' . random_int(1000, 9999),
            'capacidad_asientos' => 40,
            'activo' => true,
            'eliminado' => false,
        ]);

        $ruta = Ruta::createWithTenant([
            'empresa_id' => $empresaId,
            'codigo' => 'RT-' . random_int(100, 999),
            'nombre' => 'San José - Liberia',
            'origen' => 'San José',
            'destino' => 'Liberia',
            'tarifa_base' => $tarifaBase,
            'activo' => true,
            'eliminado' => false,
        ]);

        return HorarioRuta::createWithTenant([
            'empresa_id' => $empresaId,
            'ruta_id' => $ruta->id,
            'bus_id' => $bus->id,
            'fecha_salida' => now()->addDays(2)->format('Y-m-d'),
            'hora_salida' => '10:00:00',
            'estado' => 'Programado',
            'activo' => true,
            'eliminado' => false,
        ]);
    }

    #[Test]
    public function verify_failed_booking_requiere_autenticacion_y_no_permite_reemision_sin_cobro_verificado(): void
    {
        // Sin token -> 401
        $unauth = $this->postJson('/api/v1/transport/tickets/verify-failed-booking', [
            'referencia_pasarela' => 'FAKE-REF-999',
            'action' => 'reissue',
        ]);
        $unauth->assertStatus(401);

        // Con usuario autenticado con permiso editar-rutas pero referencia inexistente -> 422 (no emite boleto gratis)
        $this->seedRoles();
        $this->seedPermisos();
        $empresa = $this->createEmpresa();
        $admin = $this->createUsuario(['empresa_id' => $empresa->id], ['Administrador']);
        $trip = $this->createTripForEmpresa($empresa->id, 6000.0);

        $res = $this->authenticatedJson('POST', '/api/v1/transport/tickets/verify-failed-booking', [
            'referencia_pasarela' => 'FAKE-REF-999',
            'action' => 'reissue',
            'horario_ruta_id' => $trip->id,
            'asiento_numero' => '12',
        ], $admin);

        $res->assertStatus(422);
        $this->assertDatabaseMissing('tiquetes_detalle', ['pasarela_referencia' => 'FAKE-REF-999']);
    }

    #[Test]
    public function change_trip_bloquea_cambio_cross_tenant_y_deja_pendiente_pago_si_tarifa_es_mayor(): void
    {
        $empresaA = $this->createEmpresa(['nombre' => 'Transportes A']);
        $empresaB = $this->createEmpresa(['nombre' => 'Transportes B']);

        $tripA1 = $this->createTripForEmpresa($empresaA->id, 4000.0);
        $tripA2Expensive = $this->createTripForEmpresa($empresaA->id, 9500.0);
        $tripB = $this->createTripForEmpresa($empresaB->id, 4000.0);

        $ventaA = Venta::factory()->create(['empresa_id' => $empresaA->id]);
        $productoA = Producto::factory()->create(['empresa_id' => $empresaA->id]);
        $detalleVentaA = DetalleVenta::factory()->create([
            'venta_id' => $ventaA->id,
            'producto_id' => $productoA->id,
        ]);

        $ticket = TiqueteDetalle::createWithTenant([
            'empresa_id' => $empresaA->id,
            'detalle_venta_id' => $detalleVentaA->id,
            'horario_ruta_id' => $tripA1->id,
            'asiento_numero' => '5',
            'codigo_boleto' => 'TIG-TEST-0001',
            'nombre_pasajero' => 'Luis Mora',
            'identificacion_pasajero' => '1-1111-2222',
            'precio_final_tiquete' => 4000.0,
            'estado' => 'Vendido',
            'estado_pago' => 'pagado',
            'activo' => true,
            'eliminado' => false,
        ]);

        // 1. Intento de cambio hacia viaje de Empresa B -> 403
        $crossTenant = $this->postJson('/api/v1/transport/tickets/change-trip', [
            'codigo_boleto' => 'TIG-TEST-0001',
            'identificacion_pasajero' => '1-1111-2222',
            'nuevo_horario_ruta_id' => $tripB->id,
            'nuevo_asiento_numero' => '8',
        ]);
        $crossTenant->assertStatus(403);

        // 2. Intento de cambio por ID numérico en lugar de codigo_boleto -> 404
        $byNumericId = $this->postJson('/api/v1/transport/tickets/change-trip', [
            'codigo_boleto' => (string) $ticket->id,
            'identificacion_pasajero' => '1-1111-2222',
            'nuevo_horario_ruta_id' => $tripA2Expensive->id,
            'nuevo_asiento_numero' => '8',
        ]);
        $byNumericId->assertStatus(404);

        // 3. Cambio legítimo dentro de Empresa A con tarifa superior -> PendientePago / pendiente
        $upgradeTrip = $this->postJson('/api/v1/transport/tickets/change-trip', [
            'codigo_boleto' => 'TIG-TEST-0001',
            'identificacion_pasajero' => '1-1111-2222',
            'nuevo_horario_ruta_id' => $tripA2Expensive->id,
            'nuevo_asiento_numero' => '9',
        ]);
        $upgradeTrip->assertOk()
            ->assertJsonPath('boleto_nuevo.estado', 'PendientePago');

        $nuevoId = $upgradeTrip->json('boleto_nuevo.id');
        $this->assertDatabaseHas('tiquetes_detalle', [
            'id' => $nuevoId,
            'empresa_id' => $empresaA->id,
            'estado' => 'PendientePago',
            'estado_pago' => 'pendiente',
        ]);
    }

    #[Test]
    public function seat_hold_limita_a_6_asientos_y_release_exige_token_bloqueo_o_titular(): void
    {
        $empresa = $this->createEmpresa();
        $trip = $this->createTripForEmpresa($empresa->id, 5000.0);
        $sessionId = 'sess_limit_test_01';

        $tokens = [];
        for ($i = 1; $i <= 6; $i++) {
            $res = $this->postJson("/api/v1/transport/trips/{$trip->id}/hold-seat", [
                'seat_number' => (string) $i,
                'passenger_session_id' => $sessionId,
            ]);
            $res->assertOk();
            $tokens[$i] = (string) $res->json('data.token_bloqueo');
            $this->assertNotSame('', $tokens[$i]);
        }

        // 7º asiento en el mismo viaje para la misma sesión -> 429
        $seventh = $this->postJson("/api/v1/transport/trips/{$trip->id}/hold-seat", [
            'seat_number' => '7',
            'passenger_session_id' => $sessionId,
        ]);
        $seventh->assertStatus(429);

        // Intentar liberar asiento #1 sin token_bloqueo ni autenticación -> 403
        $unauthRelease = $this->postJson("/api/v1/transport/trips/{$trip->id}/release-seat", [
            'seat_number' => '1',
            'passenger_session_id' => $sessionId,
        ]);
        $unauthRelease->assertStatus(403);

        // Liberar asiento #1 con token_bloqueo incorrecto -> 403
        $wrongTokenRelease = $this->postJson("/api/v1/transport/trips/{$trip->id}/release-seat", [
            'seat_number' => '1',
            'token_bloqueo' => '00000000-0000-0000-0000-000000000000',
        ]);
        $wrongTokenRelease->assertStatus(403);

        // Liberar asiento #1 con token_bloqueo válido -> 200
        $validRelease = $this->postJson("/api/v1/transport/trips/{$trip->id}/release-seat", [
            'seat_number' => '1',
            'token_bloqueo' => $tokens[1],
        ]);
        $validRelease->assertOk()
            ->assertJsonPath('data.released', true);
    }

    #[Test]
    public function billing_ignora_header_forjado_y_rechaza_upgrade_sin_stripe_en_staging_o_produccion(): void
    {
        $this->seedRoles();
        $this->seedPermisos();

        $empresa1 = $this->createEmpresa(['nombre' => 'Empresa Uno']);
        $empresa2 = $this->createEmpresa(['nombre' => 'Empresa Dos']);

        $userEmpresa2 = $this->createUsuario(['empresa_id' => $empresa2->id], ['Administrador']);
        $token = $userEmpresa2->createToken('test-billing')->plainTextToken;

        Subscription::createWithTenant([
            'tenant_id' => 'sl_tenant_' . str_pad((string) $empresa1->id, 6, '0', STR_PAD_LEFT),
            'empresa_id' => $empresa1->id,
            'usuario_id' => $userEmpresa2->id,
            'plan' => 'enterprise',
            'status' => 'active',
            'max_users' => 999999,
            'max_invoices_month' => 999999,
            'max_ai_queries_month' => 999999,
            'current_period_end' => now()->addYear(),
        ]);

        // 1. Header forjado X-Senselab-Tenant-Id apuntando a empresa 1 DEBE ser ignorado
        $profile = $this->withHeaders([
            'Authorization' => 'Bearer ' . $token,
            'Accept' => 'application/json',
            'X-Senselab-Tenant-Id' => 'sl_tenant_' . str_pad((string) $empresa1->id, 6, '0', STR_PAD_LEFT),
        ])->getJson('/api/v5/tenant/billing');

        $profile->assertOk()
            ->assertJsonPath('user.empresa_id', $empresa2->id)
            ->assertJsonPath('user.tenant_id', 'sl_tenant_' . str_pad((string) $empresa2->id, 6, '0', STR_PAD_LEFT))
            ->assertJsonPath('user.subscription.plan', 'starter');

        // 2. En staging/production sin Stripe configurado, upgradeSubscription retorna 503 (sin bypass Enterprise)
        config(['services.stripe.secret' => '']);
        $originalEnv = $this->app['env'];
        $this->app['env'] = 'staging';

        try {
            $upgrade = $this->withHeaders([
                'Authorization' => 'Bearer ' . $token,
                'Accept' => 'application/json',
            ])->postJson('/api/v5/billing/subscription/upgrade', [
                'plan' => 'enterprise',
            ]);

            $upgrade->assertStatus(503);
        } finally {
            $this->app['env'] = $originalEnv;
        }

        // 3. Suscripción inactiva incluso en plan enterprise debe ser bloqueada con 402 en EnforceTenantPlanLimits
        Subscription::createWithTenant([
            'tenant_id' => 'sl_tenant_' . str_pad((string) $empresa2->id, 6, '0', STR_PAD_LEFT),
            'empresa_id' => $empresa2->id,
            'usuario_id' => $userEmpresa2->id,
            'plan' => 'enterprise',
            'status' => 'inactive',
            'max_users' => 999999,
            'max_invoices_month' => 999999,
            'max_ai_queries_month' => 999999,
            'current_period_end' => now()->addYear(),
        ]);

        $blockedAi = $this->withHeaders([
            'Authorization' => 'Bearer ' . $token,
            'Accept' => 'application/json',
        ])->postJson('/api/ai/chat', ['message' => 'test']);

        $blockedAi->assertStatus(402)
            ->assertJsonPath('error_code', 'PLAN_SUBSCRIPTION_INACTIVE');
    }
}
