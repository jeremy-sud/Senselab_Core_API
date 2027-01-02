<?php

declare(strict_types=1);

return [
    'enabled' => (bool) env('IDEMPOTENCY_ENABLED', true),
    'header' => 'Idempotency-Key',
    'ttl_hours' => (int) env('IDEMPOTENCY_TTL_HOURS', 24),
    'lock_seconds' => (int) env('IDEMPOTENCY_LOCK_SECONDS', 30),
    'max_body_bytes' => (int) env('IDEMPOTENCY_MAX_BODY_BYTES', 262144),
];
