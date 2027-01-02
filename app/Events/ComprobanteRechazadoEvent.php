<?php

declare(strict_types=1);

namespace App\Events;

class ComprobanteRechazadoEvent extends WebhookEvent
{
    /**
     * @param array<string, mixed> $payload
     */
    public function __construct(int $empresaId, array $payload, bool $persistedInOutbox = false)
    {
        parent::__construct('comprobante.rechazado', $empresaId, $payload, $persistedInOutbox);
    }
}
