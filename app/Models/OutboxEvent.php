<?php

declare(strict_types=1);

namespace App\Models;

use App\Traits\BelongsToTenant;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * Evento persistido en el Outbox Transaccional (`outbox_events`) para entrega
 * garantizada at-least-once con backoff exponencial y DLQ auditable.
 */
class OutboxEvent extends Model
{
    /** @use HasFactory<\Database\Factories\OutboxEventFactory> */
    use HasFactory;
    use BelongsToTenant;

    public const STATUS_PENDING = 'pending';
    public const STATUS_PROCESSING = 'processing';
    public const STATUS_DISPATCHED = 'dispatched';
    public const STATUS_DEAD_LETTER = 'dead_letter';

    public const CHANNEL_WEBHOOK = 'webhook';
    public const CHANNEL_HACIENDA = 'hacienda';
    public const CHANNEL_DOMAIN = 'domain';

    protected $table = 'outbox_events';

    /** @var list<string> */
    protected $fillable = [
        'uuid',
        'aggregate_type',
        'aggregate_id',
        'event_type',
        'channel',
        'payload',
        'status',
        'attempts',
        'max_attempts',
        'available_at',
        'dispatched_at',
        'failed_at',
        'last_error',
    ];

    /** @var array<string, string> */
    protected $casts = [
        'payload' => 'array',
        'attempts' => 'integer',
        'max_attempts' => 'integer',
        'available_at' => 'datetime',
        'dispatched_at' => 'datetime',
        'failed_at' => 'datetime',
    ];
}
