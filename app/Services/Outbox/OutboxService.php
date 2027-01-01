<?php

declare(strict_types=1);

namespace App\Services\Outbox;

use App\Jobs\Hacienda\EnviarComprobanteJob;
use App\Jobs\Hacienda\EnviarMensajeReceptorJob;
use App\Jobs\ProcessOutboxEventsJob;
use App\Models\Notificacion;
use App\Models\OutboxEvent;
use App\Models\Usuario;
use App\Services\WebhookDispatcherService;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Motor de Outbox Transaccional (`outbox_events` — FASE 68.2).
 *
 * Garantiza persistencia atómica de eventos junto a la transacción ERP/FE,
 * relay asíncrono tolerante a caídas de Redis con backoff exponencial y DLQ auditable.
 */
class OutboxService
{
    public function __construct(
        private readonly WebhookDispatcherService $webhookDispatcher
    ) {
    }

    /**
     * Registra un evento en `outbox_events` dentro de la transacción de BD activa
     * y agenda un disparo oportunista post-commit del worker `ProcessOutboxEventsJob`.
     *
     * @param  array<string, mixed>  $payload
     */
    public function record(
        int $empresaId,
        string $eventType,
        array $payload,
        string $aggregateType = 'domain',
        int|string|null $aggregateId = null,
        string $channel = OutboxEvent::CHANNEL_WEBHOOK,
        ?int $maxAttempts = null,
        bool $dispatchImmediately = true
    ): OutboxEvent {
        $resolvedMaxAttempts = $maxAttempts ?? max(1, (int) config('webhooks.outbox_max_attempts', 5));

        /** @var OutboxEvent $event */
        $event = OutboxEvent::withoutGlobalScopes()->forceCreate([
            'uuid' => (string) Str::uuid(),
            'empresa_id' => $empresaId,
            'aggregate_type' => $aggregateType,
            'aggregate_id' => $aggregateId !== null ? (string) $aggregateId : null,
            'event_type' => $eventType,
            'channel' => $channel,
            'payload' => $payload,
            'status' => OutboxEvent::STATUS_PENDING,
            'attempts' => 0,
            'max_attempts' => $resolvedMaxAttempts,
            'available_at' => now(),
        ]);

        if ($dispatchImmediately) {
            DB::afterCommit(static function () use ($event): void {
                try {
                    ProcessOutboxEventsJob::dispatch(100, $event->channel);
                } catch (\Throwable $e) {
                    // Fail-open intencional: el evento quedó persistido en BD y `outbox:relay` lo recuperará.
                    Log::warning('OutboxService: No se pudo encolar ProcessOutboxEventsJob tras commit; quedará para outbox:relay', [
                        'outbox_event_id' => $event->id,
                        'event_type' => $event->event_type,
                        'error' => $e->getMessage(),
                    ]);
                }
            });
        }

        return $event;
    }

    /**
     * Procesa un lote de eventos pendientes vencidos con bloqueo pesimista,
     * backoff exponencial y transición automática a `dead_letter`.
     *
     * @return array{processed: int, dispatched: int, retried: int, dead_lettered: int}
     */
    public function relayBatch(?int $limit = null, ?string $channel = null): array
    {
        $batchSize = max(1, min(500, $limit ?? (int) config('webhooks.outbox_batch_size', 100)));

        /** @var list<OutboxEvent> $claimed */
        $claimed = DB::transaction(static function () use ($batchSize, $channel): array {
            $query = OutboxEvent::withoutGlobalScopes()
                ->where('status', OutboxEvent::STATUS_PENDING)
                ->where('available_at', '<=', now())
                ->orderBy('id')
                ->limit($batchSize)
                ->lockForUpdate();

            if ($channel !== null && $channel !== '' && $channel !== 'all') {
                $query->where('channel', $channel);
            }

            $events = $query->get();
            if ($events->isEmpty()) {
                return [];
            }

            $result = [];
            foreach ($events as $event) {
                $event->forceFill([
                    'status' => OutboxEvent::STATUS_PROCESSING,
                    'attempts' => (int) $event->attempts + 1,
                ])->save();
                $result[] = $event;
            }

            return $result;
        });

        $stats = [
            'processed' => count($claimed),
            'dispatched' => 0,
            'retried' => 0,
            'dead_lettered' => 0,
        ];

        foreach ($claimed as $event) {
            try {
                $this->dispatchSingle($event);

                $event->forceFill([
                    'status' => OutboxEvent::STATUS_DISPATCHED,
                    'dispatched_at' => now(),
                    'last_error' => null,
                ])->save();

                $stats['dispatched']++;
            } catch (\Throwable $e) {
                $errorMessage = mb_substr($e->getMessage(), 0, 1000);

                if ((int) $event->attempts >= (int) $event->max_attempts) {
                    $event->forceFill([
                        'status' => OutboxEvent::STATUS_DEAD_LETTER,
                        'failed_at' => now(),
                        'last_error' => $errorMessage,
                    ])->save();

                    $this->notifyDeadLetter($event, $errorMessage);
                    $stats['dead_lettered']++;
                } else {
                    $delaySeconds = $this->calculateBackoffSeconds((int) $event->attempts);
                    $event->forceFill([
                        'status' => OutboxEvent::STATUS_PENDING,
                        'available_at' => now()->addSeconds($delaySeconds),
                        'last_error' => $errorMessage,
                    ])->save();

                    $stats['retried']++;
                }

                Log::warning('OutboxService: Error al despachar evento outbox', [
                    'outbox_event_id' => $event->id,
                    'uuid' => $event->uuid,
                    'empresa_id' => $event->empresa_id,
                    'event_type' => $event->event_type,
                    'attempts' => $event->attempts,
                    'max_attempts' => $event->max_attempts,
                    'status' => $event->status,
                    'error' => $errorMessage,
                ]);
            }
        }

        return $stats;
    }

    /**
     * Lista los eventos en Dead Letter Queue (DLQ) del inquilino.
     *
     * @return LengthAwarePaginator<int, OutboxEvent>
     */
    public function listarDeadLetters(int $empresaId, int $perPage = 20): LengthAwarePaginator
    {
        return OutboxEvent::withoutGlobalScopes()
            ->where('empresa_id', $empresaId)
            ->where('status', OutboxEvent::STATUS_DEAD_LETTER)
            ->orderByDesc('failed_at')
            ->orderByDesc('id')
            ->paginate(max(1, min(100, $perPage)));
    }

    /**
     * Reencola un evento desde DLQ (`dead_letter` -> `pending`) de forma auditable.
     */
    public function reencolarDeadLetter(int $empresaId, int $eventId): ?OutboxEvent
    {
        /** @var OutboxEvent|null $event */
        $event = OutboxEvent::withoutGlobalScopes()
            ->where('empresa_id', $empresaId)
            ->where('id', $eventId)
            ->where('status', OutboxEvent::STATUS_DEAD_LETTER)
            ->first();

        if (! $event instanceof OutboxEvent) {
            return null;
        }

        $event->forceFill([
            'status' => OutboxEvent::STATUS_PENDING,
            'attempts' => 0,
            'available_at' => now(),
            'failed_at' => null,
            'last_error' => null,
        ])->save();

        try {
            ProcessOutboxEventsJob::dispatch(50, $event->channel);
        } catch (\Throwable $e) {
            Log::warning('OutboxService: DLQ reencolado en BD; pendiente de outbox:relay', [
                'outbox_event_id' => $event->id,
                'error' => $e->getMessage(),
            ]);
        }

        return $event->fresh() ?? $event;
    }

    private function dispatchSingle(OutboxEvent $event): void
    {
        /** @var array<string, mixed> $payload */
        $payload = $event->payload;

        if ($event->channel === OutboxEvent::CHANNEL_WEBHOOK) {
            $this->webhookDispatcher->despachar(
                (string) $event->event_type,
                (int) $event->empresa_id,
                $payload
            );

            return;
        }

        if ($event->channel === OutboxEvent::CHANNEL_HACIENDA) {
            $jobType = (string) ($payload['job_type'] ?? '');

            if ($jobType === 'enviar_comprobante') {
                EnviarComprobanteJob::dispatch(
                    (int) ($payload['comprobante_id'] ?? 0),
                    (int) ($payload['certificado_id'] ?? 0),
                    (int) $event->empresa_id
                );

                return;
            }

            if ($jobType === 'enviar_mensaje_receptor') {
                EnviarMensajeReceptorJob::dispatch(
                    (int) ($payload['comprobante_recibido_id'] ?? 0),
                    (int) $event->empresa_id,
                    (string) ($payload['ambiente'] ?? 'sandbox')
                );

                return;
            }

            throw new \RuntimeException("Tipo de trabajo Hacienda no soportado en outbox: '{$jobType}'.");
        }

        Log::info('OutboxService: Evento de dominio procesado', [
            'outbox_event_id' => $event->id,
            'event_type' => $event->event_type,
            'empresa_id' => $event->empresa_id,
        ]);
    }

    private function calculateBackoffSeconds(int $attempts): int
    {
        $base = max(5, (int) config('webhooks.outbox_base_backoff_seconds', 30));
        $exponent = max(0, $attempts - 1);

        return (int) min(3600, $base * (2 ** $exponent));
    }

    private function notifyDeadLetter(OutboxEvent $event, string $errorMessage): void
    {
        try {
            $admins = Usuario::withoutGlobalScopes()
                ->where('empresa_id', $event->empresa_id)
                ->where('activo', true)
                ->whereHas('roles', static function ($q): void {
                    $q->whereIn('nombre', ['Administrador', 'Super Administrador']);
                })
                ->limit(10)
                ->get(['id']);

            if ($admins->isEmpty()) {
                $admins = Usuario::withoutGlobalScopes()
                    ->where('empresa_id', $event->empresa_id)
                    ->where('activo', true)
                    ->limit(3)
                    ->get(['id']);
            }

            foreach ($admins as $admin) {
                Notificacion::createForTenant((int) $event->empresa_id, [
                    'usuario_id' => $admin->id,
                    'tipo' => Notificacion::TIPO_ERROR,
                    'titulo' => "Evento outbox movido a DLQ ({$event->event_type})",
                    'mensaje' => mb_substr("El evento #{$event->id} ({$event->event_type}) agotó {$event->max_attempts} intentos: {$errorMessage}", 0, 500),
                    'datos' => [
                        'outbox_event_id' => $event->id,
                        'uuid' => $event->uuid,
                        'event_type' => $event->event_type,
                        'channel' => $event->channel,
                    ],
                    'url' => '/configuracion/webhooks',
                    'prioridad' => Notificacion::PRIORIDAD_ALTA,
                    'leida' => false,
                ]);
            }
        } catch (\Throwable $e) {
            Log::warning('OutboxService: Falló notificación de evento DLQ', [
                'outbox_event_id' => $event->id,
                'error' => $e->getMessage(),
            ]);
        }
    }
}
