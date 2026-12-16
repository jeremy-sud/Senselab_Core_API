<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
/** @use HasFactory<\Database\Factories\MovimientoCajaChicaFactory> */
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use App\Traits\HasCustomSoftDeletes;
use App\Traits\HasAuditFields;
use App\Traits\HasActiveScope;

class MovimientoCajaChica extends Model
{
    /** @use HasFactory<\Database\Factories\MovimientoCajaChicaFactory> */
    use HasFactory;
    use HasCustomSoftDeletes;
    use HasAuditFields;
    use HasActiveScope;

    /**
     * La tabla asociada al modelo.
     */
    protected $table = 'movimientos_caja_chica';

    /**
     * Nombre personalizado para los timestamps
     */
    public const CREATED_AT = 'creado_en';
    public const UPDATED_AT = 'actualizado_en';

    /**
     * Los atributos que son asignables masivamente.
     */
    protected $fillable = [
        'caja_chica_id',
        'fecha_movimiento',
        'tipo_movimiento',
        'monto',
        'numero_comprobante',
        'concepto',
        'cuenta_contable_id',
        'activo',
        'eliminado'
    ];

    /**
     * Los atributos que deben ser convertidos.
     */
    protected $casts = [
        'fecha_movimiento' => 'date',
        'monto' => 'decimal:2',
        'activo' => 'boolean',
        'eliminado' => 'boolean',
        'creado_en' => 'datetime',
        'actualizado_en' => 'datetime'
    ];

    /**
     * Tipos de movimientos permitidos.
     */
    public const TIPO_INGRESO = 'Ingreso';
    public const TIPO_EGRESO = 'Egreso';
    public const TIPO_REEMBOLSO = 'Reembolso';
    public const TIPO_AJUSTE = 'Ajuste';

    /**
     * Relación con la caja chica.
     * @return \Illuminate\Database\Eloquent\Relations\BelongsTo<\App\Models\CajaChica, $this>
     */
    public function cajaChica(): BelongsTo
    {
        return $this->belongsTo(CajaChica::class, 'caja_chica_id');
    }

    /**
     * Relación con la cuenta contable.
     * @return \Illuminate\Database\Eloquent\Relations\BelongsTo<\App\Models\CuentaContable, $this>
     */
    public function cuentaContable(): BelongsTo
    {
        return $this->belongsTo(CuentaContable::class, 'cuenta_contable_id');
    }

    /**
     * Scope para obtener movimientos activos.
     * @param \Illuminate\Database\Eloquent\Builder<static> $query
     * @return \Illuminate\Database\Eloquent\Builder<static>
     */
    public function scopeActivos(\Illuminate\Database\Eloquent\Builder $query): \Illuminate\Database\Eloquent\Builder
    {
        return $query->where('activo', true)
                    ->where('eliminado', false);
    }

    /**
     * Scope para filtrar por caja chica.
     * @param \Illuminate\Database\Eloquent\Builder<static> $query
     * @return \Illuminate\Database\Eloquent\Builder<static>
     */
    public function scopePorCaja(Builder $query, mixed $cajaChicaId): Builder
    {
        return $query->where('caja_chica_id', $cajaChicaId);
    }

    /**
     * Scope para filtrar por tipo de movimiento.
     * @param \Illuminate\Database\Eloquent\Builder<static> $query
     * @return \Illuminate\Database\Eloquent\Builder<static>
     */
    public function scopePorTipo(Builder $query, mixed $tipo): Builder
    {
        return $query->where('tipo_movimiento', $tipo);
    }

    /**
     * Scope para filtrar por rango de fechas.
     * @param \Illuminate\Database\Eloquent\Builder<static> $query
     * @return \Illuminate\Database\Eloquent\Builder<static>
     */
    public function scopeFechaBetween(Builder $query, mixed $start, mixed $end): Builder
    {
        return $query->whereBetween('fecha_movimiento', [$start, $end]);
    }

    /**
     * Determina si el movimiento es un ingreso.
     */
    public function esIngreso(): bool
    {
        return $this->tipo_movimiento === self::TIPO_INGRESO;
    }

    /**
     * Determina si el movimiento es un egreso.
     */
    public function esEgreso(): bool
    {
        return $this->tipo_movimiento === self::TIPO_EGRESO;
    }

    /**
     * Determina si el movimiento es un reembolso.
     */
    public function esReembolso(): bool
    {
        return $this->tipo_movimiento === self::TIPO_REEMBOLSO;
    }

    /**
     * Determina si el movimiento es un ajuste.
     */
    public function esAjuste(): bool
    {
        return $this->tipo_movimiento === self::TIPO_AJUSTE;
    }

    /**
     * Obtiene el monto con signo según el tipo de movimiento.
     */
    public function getMontoSignedAttribute(): float
    {
        if ($this->esEgreso()) {
            return -(float) $this->monto;
        }
        return (float) $this->monto;
    }
}
