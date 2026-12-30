<?php

declare(strict_types=1);

namespace App\Models;

use App\Services\Compliance\DataRetentionExecutionService;
use App\Support\Compliance\StatutoryRetentionRegistry;
use App\Traits\BelongsToTenant;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Modelo DataRetentionPolicy - Políticas de Retención de Datos (FASE 54 / FASE 61.3).
 *
 * Aislado por tenant mediante BelongsToTenant (`empresa_id` excluido de `$fillable`).
 * La validación CNPT/anti-SQLi y la ejecución DML delegan en `DataRetentionExecutionService`.
 *
 * @package App\Models
 */
class DataRetentionPolicy extends Model
{
    /** @use HasFactory<\Database\Factories\DataRetentionPolicyFactory> */
    use HasFactory;
    use BelongsToTenant;

    protected $table = 'data_retention_policies';

    /**
     * Operadores SQL estrictamente permitidos para condiciones de retención.
     *
     * @var list<string>
     */
    public const array ALLOWED_OPERATORS = [
        '=',
        '!=',
        '<',
        '>',
        '<=',
        '>=',
        '<>',
        'like',
        'not like',
        'is null',
        'is not null',
    ];

    protected $fillable = [
        'name',
        'description',
        'table_name',
        'columns',
        'conditions',
        'retention_days',
        'retention_period',
        'action_on_expiry',
        'archive_location',
        'anonymize_columns',
        'anonymize_strategy',
        'enabled',
        'auto_execute',
        'cron_expression',
        'last_execution_at',
        'rows_affected',
        'last_error',
        'metadata',
        'created_by',
    ];

    protected $casts = [
        'columns' => 'array',
        'conditions' => 'array',
        'anonymize_columns' => 'array',
        'metadata' => 'array',
        'enabled' => 'boolean',
        'auto_execute' => 'boolean',
        'last_execution_at' => 'datetime',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
    ];

    protected static function booted(): void
    {
        static::saving(static function (self $policy): void {
            $policy->validatePolicyRules();
        });
    }

    /**
     * @return \Illuminate\Database\Eloquent\Relations\BelongsTo<\App\Models\Empresa, $this>
     */
    public function empresa(): BelongsTo
    {
        return $this->belongsTo(Empresa::class, 'empresa_id');
    }

    /**
     * @return \Illuminate\Database\Eloquent\Relations\BelongsTo<\App\Models\Usuario, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'created_by');
    }

    /**
     * @param \Illuminate\Database\Eloquent\Builder<static> $query
     * @return \Illuminate\Database\Eloquent\Builder<static>
     */
    public function scopeActive(Builder $query): Builder
    {
        return $query->where('enabled', true);
    }

    /**
     * @param \Illuminate\Database\Eloquent\Builder<static> $query
     * @return \Illuminate\Database\Eloquent\Builder<static>
     */
    public function scopeAutoExecute(Builder $query): Builder
    {
        return $query->where('auto_execute', true)
            ->where('enabled', true);
    }

    /**
     * @param \Illuminate\Database\Eloquent\Builder<static> $query
     * @return \Illuminate\Database\Eloquent\Builder<static>
     */
    public function scopeForTable(Builder $query, string $table): Builder
    {
        return $query->where('table_name', $table);
    }

    /**
     * @param \Illuminate\Database\Eloquent\Builder<static> $query
     * @return \Illuminate\Database\Eloquent\Builder<static>
     */
    public function scopeNeverExecuted(Builder $query): Builder
    {
        return $query->whereNull('last_execution_at');
    }

    /**
     * @param \Illuminate\Database\Eloquent\Builder<static> $query
     * @return \Illuminate\Database\Eloquent\Builder<static>
     */
    public function scopeWithErrors(Builder $query): Builder
    {
        return $query->whereNotNull('last_error');
    }

    public function validatePolicyRules(): void
    {
        app(DataRetentionExecutionService::class)->validatePolicyRules($this);
    }

    public function getAffectedRecordsCount(): int
    {
        return app(DataRetentionExecutionService::class)->getAffectedRecordsCount($this);
    }

    /**
     * @return array<string, mixed>
     */
    public function execute(): array
    {
        return app(DataRetentionExecutionService::class)->execute($this);
    }

    /**
     * @return array<string, mixed>
     */
    public function getConfigurationJson(): array
    {
        return [
            'name' => $this->name,
            'table' => $this->table_name,
            'statutory_legal_hold' => StatutoryRetentionRegistry::isStatutoryTable((string) $this->table_name),
            'min_statutory_days' => StatutoryRetentionRegistry::minRetentionDays((string) $this->table_name),
            'retention' => [
                'days' => $this->retention_days,
                'period' => $this->retention_period,
            ],
            'action' => [
                'type' => $this->action_on_expiry,
                'archive_location' => $this->archive_location,
                'anonymize_columns' => $this->anonymize_columns,
            ],
            'execution' => [
                'auto' => $this->auto_execute,
                'cron' => $this->cron_expression,
                'last_run' => $this->last_execution_at?->toIso8601String(),
                'last_rows' => $this->rows_affected,
            ],
        ];
    }
}
