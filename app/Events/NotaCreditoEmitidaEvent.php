<?php

declare(strict_types=1);

namespace App\Events;

class NotaCreditoEmitidaEvent extends WebhookEvent
{
    /**
     * @param array<string, mixed> $payload
     */
    public function __construct(int $empresaId, array $payload, bool $persistedInOutbox = false)
    {
        parent::__construct('nota_credito.emitida', $empresaId, $payload, $persistedInOutbox);
    }
}
