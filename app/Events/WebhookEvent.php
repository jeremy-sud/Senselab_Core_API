<?php

declare(strict_types=1);

namespace App\Events;

use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * Evento base para webhooks.
 *
 * Todos los eventos que deben disparar webhooks extienden esta clase.
 * Contiene el nombre del evento, los datos del payload, el empresa_id y
 * el indicador `persistedInOutbox` para evitar doble entrega cuando el servicio
 * ya registró el evento en `outbox_events` dentro de la transacción de BD.
 */
abstract class WebhookEvent
{
    use Dispatchable;
    use InteractsWithSockets;
    use SerializesModels;

    /**
     * @param string $evento Nombre del evento (e.g. 'venta.creada')
     * @param int $empresaId ID de la empresa (tenant)
     * @param array<string, mixed> $payload Datos del evento
     * @param bool $persistedInOutbox True si ya fue persistido en outbox_events (FASE 68.2)
     */
    public function __construct(
        public readonly string $evento,
        public readonly int $empresaId,
        public readonly array $payload,
        public readonly bool $persistedInOutbox = false,
    ) {
    }
}
