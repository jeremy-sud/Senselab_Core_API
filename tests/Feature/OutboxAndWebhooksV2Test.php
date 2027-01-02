<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Jobs\DeliverWebhookJob;
use App\Jobs\ProcessOutboxEventsJob;
use App\Models\Notificacion;
use App\Models\OutboxEvent;
use App\Models\Producto;
use App\Models\Proveedor;
use App\Models\Rol;
use App\Models\Usuario;
use App\Models\Webhook;
use App\Services\Http\SafeWebhookHttpClient;
use App\Services\OrdenCompraService;
use App\Services\Outbox\OutboxService;
use App\Services\WebhookDispatcherService;
use App\Support\Webhooks\WebhookSignature;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Mockery;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class OutboxAndWebhooksV2Test extends TestCase
{
    private function createAdmin(): Usuario
    {
        $this->seedRoles();
        $this->seedPermisos();
        $adminRole = Rol::where('nombre', 'Administrador')->firstOrFail();
        $this->assignAllPermissionsToRole($adminRole);

        return $this->createUsuario([], ['Administrador']);
    }

    #[Test]
    public function transactional_outbox_rolls_back_with_db_transaction_and_relays_on_commit(): void
    {
        Queue::fake();
        $admin = $this->createAdmin();

        // 1. Si la transacción hace rollback, el evento outbox NO debe persistirse
        try {
            DB::transaction(function () use ($admin): void {
                app(OutboxService::class)->record(
                    $admin->empresa_id,
                    'venta.creada',
                    ['venta_id' => 999],
                    'venta',
                    999,
                    OutboxEvent::CHANNEL_WEBHOOK
                );
                throw new \RuntimeException('Fallo forzado para rollback');
            });
        } catch (\RuntimeException) {
            // Esperado
        }

        $this->assertSame(0, OutboxEvent::withoutGlobalScopes()->count());
        Queue::assertNothingPushed();

        // 2. Si la transacción hace commit, el outbox persiste y `outbox:relay` lo despacha
        $webhook = Webhook::factory()->for($admin->empresa)->create([
            'eventos' => ['orden_compra.creada', 'orden_compra.aprobada'],
            'activo' => true,
        ]);

        $proveedor = Proveedor::factory()->create(['empresa_id' => $admin->empresa_id]);
        $producto = Producto::factory()->create(['empresa_id' => $admin->empresa_id]);

        $this->actingAs($admin, 'sanctum');
        $orden = app(OrdenCompraService::class)->crear(
            [
                'empresa_id' => $admin->empresa_id,
                'proveedor_id' => $proveedor->id,
                'usuario_id' => $admin->id,
                'fecha_orden' => '2027-01-01',
                'moneda' => 'CRC',
            ],
            [
                [
                    'producto_id' => $producto->id,
                    'cantidad' => 2,
                    'precio_unitario' => 1000,
                    'porcentaje_impuesto' => 13,
                ],
            ]
        );

        app(OrdenCompraService::class)->aprobar($orden);

        $this->assertDatabaseHas('outbox_events', [
            'empresa_id' => $admin->empresa_id,
            'event_type' => 'orden_compra.creada',
            'status' => OutboxEvent::STATUS_PENDING,
        ]);
        $this->assertDatabaseHas('outbox_events', [
            'empresa_id' => $admin->empresa_id,
            'event_type' => 'orden_compra.aprobada',
            'status' => OutboxEvent::STATUS_PENDING,
        ]);

        Queue::assertPushed(ProcessOutboxEventsJob::class);

        // Ejecutar relay CLI
        $this->artisan('outbox:relay --limit=50 --channel=webhook')->assertExitCode(0);

        $this->assertSame(
            2,
            OutboxEvent::withoutGlobalScopes()
                ->where('empresa_id', $admin->empresa_id)
                ->where('status', OutboxEvent::STATUS_DISPATCHED)
                ->count()
        );

        Queue::assertPushed(DeliverWebhookJob::class, static fn (DeliverWebhookJob $job): bool => $job->webhookId === $webhook->id && $job->evento === 'orden_compra.creada');
        Queue::assertPushed(DeliverWebhookJob::class, static fn (DeliverWebhookJob $job): bool => $job->webhookId === $webhook->id && $job->evento === 'orden_compra.aprobada');
    }

    #[Test]
    public function outbox_applies_backoff_transitions_to_dead_letter_and_supports_dlq_api_retry(): void
    {
        Queue::fake();
        $admin = $this->createAdmin();

        $event = OutboxEvent::factory()->create([
            'empresa_id' => $admin->empresa_id,
            'event_type' => 'comprobante.rechazado',
            'channel' => OutboxEvent::CHANNEL_WEBHOOK,
            'status' => OutboxEvent::STATUS_PENDING,
            'attempts' => 1,
            'max_attempts' => 2,
            'available_at' => now()->subMinute(),
        ]);

        $failingDispatcher = Mockery::mock(WebhookDispatcherService::class);
        $failingDispatcher->shouldReceive('despachar')
            ->once()
            ->andThrow(new \RuntimeException('Redis connection refused'));

        $outboxService = new OutboxService($failingDispatcher);
        $stats = $outboxService->relayBatch(50, OutboxEvent::CHANNEL_WEBHOOK);

        $this->assertSame(1, $stats['processed']);
        $this->assertSame(1, $stats['dead_lettered']);

        $event->refresh();
        $this->assertSame(OutboxEvent::STATUS_DEAD_LETTER, $event->status);
        $this->assertNotNull($event->failed_at);
        $this->assertStringContainsString('Redis connection refused', (string) $event->last_error);

        // Verificar notificación generada al admin
        $this->assertDatabaseHas('notificaciones', [
            'empresa_id' => $admin->empresa_id,
            'usuario_id' => $admin->id,
        ]);

        // Listar DLQ vía API
        $dlqList = $this->authenticatedJson('GET', '/api/webhooks/outbox/dead-letters', [], $admin);
        $dlqList->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.id', $event->id);

        // Reencolar DLQ vía API
        $retryRes = $this->authenticatedJson('POST', "/api/webhooks/outbox/{$event->id}/retry", [], $admin);
        $retryRes->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.status', OutboxEvent::STATUS_PENDING)
            ->assertJsonPath('data.attempts', 0);
    }

    #[Test]
    public function webhook_v2_signature_prevents_replay_and_circuit_breaker_auto_pauses_after_10_failures(): void
    {
        $admin = $this->createAdmin();
        $secret = Str::random(64);
        $payloadJson = '{"evento":"venta.creada","datos":{"id":1}}';

        // 1. Verificación criptográfica anti-replay
        $signed = WebhookSignature::sign($payloadJson, $secret, 1767225600);
        $this->assertStringStartsWith('t=1767225600,v1=', $signed['header']);
        $this->assertTrue(WebhookSignature::verify($payloadJson, $signed['header'], $secret, 300, 1767225700));
        $this->assertFalse(WebhookSignature::verify($payloadJson, $signed['header'], $secret, 300, 1767226000)); // >300s replay
        $this->assertFalse(WebhookSignature::verify('{"tampered":true}', $signed['header'], $secret, 300, 1767225700));

        // 2. Verificar catálogo expandido de 13 eventos vía API
        $eventosRes = $this->authenticatedJson('GET', '/api/webhooks/eventos-disponibles', [], $admin);
        $eventosRes->assertOk();
        $eventos = $eventosRes->json('data');
        $this->assertIsArray($eventos);
        $this->assertCount(13, $eventos);
        $this->assertContains('orden_compra.creada', $eventos);
        $this->assertContains('comprobante.aceptado', $eventos);
        $this->assertContains('comprobante.rechazado', $eventos);
        $this->assertContains('nota_credito.emitida', $eventos);
        $this->assertContains('nomina.procesada', $eventos);
        $this->assertContains('pago_cxc.registrado', $eventos);

        // 3. Circuit breaker: webhook en 9 fallos previos -> el 10.º fallo terminal lo auto-pausa y notifica al admin
        $webhook = Webhook::factory()->for($admin->empresa)->create([
            'nombre' => 'Endpoint Inestable',
            'url' => 'https://partner.example.com/hook',
            'secret' => $secret,
            'eventos' => ['venta.creada'],
            'max_reintentos' => 1,
            'activo' => true,
            'consecutive_failures' => 9,
        ]);

        $capturedHeaders = [];
        $mockClient = Mockery::mock(SafeWebhookHttpClient::class);
        $mockClient->shouldReceive('validateUrl')
            ->once()
            ->andReturn(['valid' => true, 'error_key' => null]);
        $mockClient->shouldReceive('postJson')
            ->once()
            ->andReturnUsing(function (string $url, string $body, array $headers) use (&$capturedHeaders, $secret): array {
                $capturedHeaders = $headers;
                $this->assertTrue(WebhookSignature::verify($body, (string) ($headers['X-Webhook-Signature'] ?? ''), $secret, 300));

                return [
                    'exitoso' => false,
                    'codigo_respuesta' => 502,
                    'latencia_ms' => 45,
                    'respuesta' => null,
                    'error' => 'Bad Gateway 502',
                    'bloqueado_ssrf' => false,
                ];
            });

        $job = new DeliverWebhookJob($webhook->id, 'venta.creada', ['venta_id' => 77], $admin->empresa_id, 1, 1);
        $job->handle($mockClient);

        $this->assertArrayHasKey('X-Webhook-Timestamp', $capturedHeaders);
        $this->assertStringStartsWith('t=' . $capturedHeaders['X-Webhook-Timestamp'] . ',v1=', (string) $capturedHeaders['X-Webhook-Signature']);

        $webhook->refresh();
        $this->assertFalse((bool) $webhook->activo);
        $this->assertSame(10, (int) $webhook->consecutive_failures);
        $this->assertNotNull($webhook->auto_paused_at);
        $this->assertSame('Bad Gateway 502', $webhook->last_failure_reason);

        // Notificación creada para el administrador del tenant
        $this->assertTrue(
            Notificacion::withoutGlobalScopes()
                ->where('empresa_id', $admin->empresa_id)
                ->where('usuario_id', $admin->id)
                ->where('titulo', 'like', '%Webhook auto-pausado%')
                ->exists()
        );

        // Reactivar webhook vía endpoint API -> limpia contador y auto_paused_at
        $reactivate = $this->authenticatedJson('POST', "/api/webhooks/{$webhook->id}/reactivar", [], $admin);
        $reactivate->assertOk()
            ->assertJsonPath('data.activo', true)
            ->assertJsonPath('data.consecutive_failures', 0)
            ->assertJsonPath('data.auto_paused_at', null);
    }
}
