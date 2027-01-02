<?php

declare(strict_types=1);

namespace App\Models;

use App\Traits\BelongsToTenant;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Registro durable de consumo y costo FinOps de IA por inquilino (FASE 71.2 — B-08).
 *
 * @property int $id
 * @property int $empresa_id
 * @property int|null $usuario_id
 * @property string $provider
 * @property string $module
 * @property string $model
 * @property int $prompt_tokens
 * @property int $completion_tokens
 * @property int $total_tokens
 * @property int $latency_ms
 * @property string $estimated_cost_usd
 * @property bool $cache_hit
 * @property string $status
 * @property string|null $error_code
 * @property array<string, mixed>|null $metadata
 * @property \Carbon\Carbon|null $created_at
 */
class AiUsageLog extends Model
{
    /** @use HasFactory<\Database\Factories\AiUsageLogFactory> */
    use HasFactory;
    use BelongsToTenant;

    public const UPDATED_AT = null;

    protected $table = 'ai_usage_logs';

    protected $fillable = [
        'usuario_id',
        'provider',
        'module',
        'model',
        'prompt_tokens',
        'completion_tokens',
        'total_tokens',
        'latency_ms',
        'estimated_cost_usd',
        'cache_hit',
        'status',
        'error_code',
        'metadata',
        'created_at',
    ];

    protected $casts = [
        'prompt_tokens' => 'integer',
        'completion_tokens' => 'integer',
        'total_tokens' => 'integer',
        'latency_ms' => 'integer',
        'estimated_cost_usd' => 'decimal:6',
        'cache_hit' => 'boolean',
        'metadata' => 'array',
        'created_at' => 'datetime',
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
