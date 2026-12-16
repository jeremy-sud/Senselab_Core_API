<?php

declare(strict_types=1);

use App\Support\AppVersion;

/**
 * Lightweight W3C Trace Context Propagation Configuration (FASE 54 — DT-8).
 *
 * Senselab Core API utiliza propagación ligera compatible con W3C Trace Context
 * (`X-Trace-Id` 32 hex / `X-Span-Id` 16 hex / `X-Parent-Span-Id`) y correlación
 * JSON estructurada en `php://stderr` sin depender de un SDK OpenTelemetry externo.
 *
 * Se removieron claves fantasma de exportadores Jaeger/Zipkin/OTLP no instalados.
 */
return [
    'enabled' => (bool) env('TRACING_ENABLED', false),

    'service_name' => (string) env('TRACING_SERVICE_NAME', env('APP_NAME', 'senselab-core-api')),

    'service_version' => (string) env('APP_VERSION', AppVersion::CURRENT),

    'environment' => (string) env('APP_ENV', 'production'),

    'propagation' => [
        'headers' => [
            'trace_id' => 'X-Trace-Id',
            'span_id' => 'X-Span-Id',
            'parent_span_id' => 'X-Parent-Span-Id',
        ],
        'format' => 'w3c-lightweight',
    ],

    'redact_fields' => [
        'password',
        'password_hash',
        'token',
        'api_key',
        'secret',
        'authorization',
        'cookie',
        'credit_card',
        'cedula',
        'identificacion',
        'iban',
    ],
];
