<?php

declare(strict_types=1);

return [
    'signature_tolerance_seconds' => (int) env('WEBHOOK_SIGNATURE_TOLERANCE_SECONDS', 300),
    'circuit_breaker_threshold' => (int) env('WEBHOOK_CIRCUIT_BREAKER_THRESHOLD', 10),
    'outbox_batch_size' => (int) env('OUTBOX_RELAY_BATCH_SIZE', 100),
    'outbox_max_attempts' => (int) env('OUTBOX_MAX_ATTEMPTS', 5),
    'outbox_base_backoff_seconds' => (int) env('OUTBOX_BASE_BACKOFF_SECONDS', 30),
];
