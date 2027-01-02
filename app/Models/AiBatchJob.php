<?php

declare(strict_types=1);

namespace App\Models;

use App\Traits\BelongsToTenant;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Trabajo asíncrono de procesamiento IA en lote (OCR / CABYS — FASE 71.3).
 *
 * @property int $id
 * @property int $empresa_id
 * @property int|null $usuario_id
 * @property string $job_uuid
 * @property string $type
 * @property string $status
 * @property int $total_items
 * @property int $processed_items
 * @property int $failed_items
 * @property array<string, mixed> $payload
 * @property array<string, mixed>|null $results
 * @property string|null $error_message
 * @property string|null $webhook_url
 * @property \Carbon\Carbon|null $started_at
 * @property \Carbon\Carbon|null $completed_at
 * @property \Carbon\Carbon|null $created_at
 * @property \Carbon\Carbon|null $updated_at
 */
class AiBatchJob extends Model
{
    /** @use HasFactory<\Database\Factories\AiBatchJobFactory> */
    use HasFactory;
    use BelongsToTenant;

    public const TYPE_OCR_BATCH = 'ocr_batch';

    public const TYPE_CABYS_BATCH = 'cabys_batch';

    public const STATUS_QUEUED = 'queued';

    public const STATUS_PROCESSING = 'processing';

    public const STATUS_COMPLETED = 'completed';

    public const STATUS_FAILED = 'failed';

    protected $table = 'ai_batch_jobs';

    protected $fillable = [
        'usuario_id',
        'job_uuid',
        'type',
        'status',
        'total_items',
        'processed_items',
        'failed_items',
        'payload',
        'results',
        'error_message',
        'webhook_url',
        'started_at',
        'completed_at',
    ];

    protected $casts = [
        'total_items' => 'integer',
        'processed_items' => 'integer',
        'failed_items' => 'integer',
        'payload' => 'array',
        'results' => 'array',
        'started_at' => 'datetime',
        'completed_at' => 'datetime',
    ];

    /**
     * @return BelongsTo<Empresa, $this>
     */
    public function empresa(): BelongsTo
    {
        return $this->belongsTo(Empresa::class, 'empresa_id');
    }

    /**
     * @return BelongsTo<Usuario, $this>
     */
    public function usuario(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'usuario_id');
    }
}
