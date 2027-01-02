<?php

declare(strict_types=1);

namespace App\Events;

class FacturaEmitidaEvent extends WebhookEvent
{
    /**
     * @param array<string, mixed> $payload
     */
    public function __construct(int $empresaId, array $payload, bool $persistedInOutbox = false)
    {
        parent::__construct('factura.emitida', $empresaId, $payload, $persistedInOutbox);
    }
}
