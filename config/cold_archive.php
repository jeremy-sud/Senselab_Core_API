<?php

declare(strict_types=1);

/**
 * Configuración de Archivado Frío Cifrado S3 y Escalabilidad de Tablas de Alto Crecimiento (FASE 64.2 — ADR-003).
 *
 * Compatible con MySQL 8.0 InnoDB (preserva FKs `RESTRICT` donde `PARTITION BY` es incompatible)
 * y con el piso estatutario de retención CNPT Costa Rica (5 años / 1,826 días).
 */
return [
    'disk' => (string) env('COLD_ARCHIVE_DISK', 'private'),

    'prefix' => trim((string) env('COLD_ARCHIVE_PREFIX', 'cold-archives'), '/'),

    'chunk_size' => max(50, (int) env('COLD_ARCHIVE_CHUNK_SIZE', 500)),

    'webhook_retention_days' => max(7, (int) env('COLD_ARCHIVE_WEBHOOK_RETENTION_DAYS', 90)),

    'partition_threshold_rows' => max(100000, (int) env('COLD_ARCHIVE_PARTITION_THRESHOLD_ROWS', 10000000)),

    'tables' => [
        'audit_logs' => [
            'date_column' => 'created_at',
            'mark_archived_column' => 'is_archived',
            'archived_at_column' => 'archived_at',
            'default_archive_days' => 365,
        ],
        'auditoria_actividades' => [
            'date_column' => 'creado_en',
            'mark_archived_column' => null,
            'archived_at_column' => null,
            'default_archive_days' => 365,
        ],
        'webhook_logs' => [
            'date_column' => 'creado_en',
            'mark_archived_column' => null,
            'archived_at_column' => null,
            'default_archive_days' => null, // usa webhook_retention_days
        ],
    ],
];
