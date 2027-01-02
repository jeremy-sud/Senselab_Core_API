<?php

declare(strict_types=1);

namespace App\Events;

class NominaProcesadaEvent extends WebhookEvent
{
    /**
     * @param array<string, mixed> $payload
     */
    public function __construct(int $empresaId, array $payload, bool $persistedInOutbox = false)
    {
        parent::__construct('nomina.procesada', $empresaId, $payload, $persistedInOutbox);
    }
}
