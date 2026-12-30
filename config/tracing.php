<?php

declare(strict_types=1);

use App\Support\AppVersion;

/**
 * Distributed Tracing & OpenTelemetry OTLP/HTTP Configuration (FASE 54 / FASE 64.1 — ADR-003).
 *
 * Senselab Core API combina propagación W3C Trace Context (`traceparent`, `tracestate`,
 * `X-Trace-Id`, `X-Span-Id`, `X-Parent-Span-Id`), correlación JSON estructurada en `php://stderr`
 * y exportación opcional OTLP/HTTP (`application/json`) mediante `open-telemetry/sdk` +
 * `open-telemetry/exporter-otlp` sin requerir `ext-grpc` ni `ext-protobuf`.
 */
return [
    'enabled' => (bool) env('TRACING_ENABLED', false),

    'service_name' => (string) env('TRACING_SERVICE_NAME', env('APP_NAME', 'senselab-core-api')),

    'service_version' => (string) env('APP_VERSION', AppVersion::CURRENT),

    'environment' => (string) env('APP_ENV', 'production'),

    'otel' => [
        'enabled' => (bool) env('OTEL_TRACING_ENABLED', false),
        'endpoint' => (string) env('OTEL_EXPORTER_OTLP_ENDPOINT', 'http://127.0.0.1:4318/v1/traces'),
        'headers' => (string) env('OTEL_EXPORTER_OTLP_HEADERS', ''),
        'timeout_ms' => max(100, (int) env('OTEL_EXPORTER_OTLP_TIMEOUT_MS', 2000)),
        'sample_ratio' => max(0.0, min(1.0, (float) env('OTEL_TRACES_SAMPLER_ARG', 1.0))),
        'service_namespace' => (string) env('OTEL_SERVICE_NAMESPACE', 'senselab'),
    ],

    'propagation' => [
        'headers' => [
            'traceparent' => 'traceparent',
            'tracestate' => 'tracestate',
            'trace_id' => 'X-Trace-Id',
            'span_id' => 'X-Span-Id',
            'parent_span_id' => 'X-Parent-Span-Id',
        ],
        'format' => 'w3c-trace-context',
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
