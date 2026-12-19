<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use App\Traits\BelongsToTenant;
use App\Traits\HasCustomSoftDeletes;
use App\Traits\HasAuditFields;
use App\Traits\HasActiveScope;
/** @use HasFactory<\Database\Factories\CajaChicaFactory> */
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CajaChica extends Model
{
    /** @use HasFactory<\Database\Factories\CajaChicaFactory> */
    use HasFactory;
    use BelongsToTenant;
    use HasCustomSoftDeletes;
    use HasAuditFields;
    use HasActiveScope;

    /**
     * La tabla asociada al modelo.
     */
    protected $table = 'caja_chica';

    /**
     * Nombre personalizado para los timestamps
     */
    public const CREATED_AT = 'creado_en';
    public const UPDATED_AT = 'actualizado_en';

    /**
     * Los atributos que son asignables masivamente.
     */
    protected $fillable = [
        'nombre',
        'monto_inicial',
        'saldo_actual',
        'responsable_id',
        'fecha_apertura',
        'fecha_cierre',
        'estado',
        'observaciones',
        'activo',
        'eliminado'
    ];

    /**
     * Los atributos que deben ser convertidos.
     */
    protected $casts = [
        'monto_inicial' => 'decimal:2',
        'saldo_actual' => 'decimal:2',
        'fecha_apertura' => 'date',
        'fecha_cierre' => 'date',
        'activo' => 'boolean',
        'eliminado' => 'boolean',
        'creado_en' => 'datetime',
        'actualizado_en' => 'datetime'
    ];

    /**
     * Estados permitidos para el fondo de caja chica.
     */
    public const ESTADO_ABIERTA = 'Abierta';
    public const ESTADO_CERRADA = 'Cerrada';
    public const ESTADO_LIQUIDADA = 'Liquidada';

    /**
     * Relación con la empresa.
     * @return \Illuminate\Database\Eloquent\Relations\BelongsTo<\App\Models\Empresa, $this>
     */
    public function empresa(): BelongsTo
    {
        return $this->belongsTo(Empresa::class, 'empresa_id')
                    ->withoutGlobalScopes();
    }

    /**
     * Relación con el empleado responsable.
     * @return \Illuminate\Database\Eloquent\Relations\BelongsTo<\App\Models\Empleado, $this>
     */
    public function responsable(): BelongsTo
    {
        return $this->belongsTo(Empleado::class, 'responsable_id');
    }

    /**
     * Relación con los movimientos de caja chica.
     * @return \Illuminate\Database\Eloquent\Relations\HasMany<\App\Models\MovimientoCajaChica, $this>
     */
    public function movimientos(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(MovimientoCajaChica::class, 'caja_chica_id');
    }

    /**
     * Scope para obtener fondos activos.
     * @param \Illuminate\Database\Eloquent\Builder<static> $query
     * @return \Illuminate\Database\Eloquent\Builder<static>
     */
    public function scopeActivos(\Illuminate\Database\Eloquent\Builder $query): \Illuminate\Database\Eloquent\Builder
    {
        return $query->where('activo', true)
                    ->where('eliminado', false);
    }

    /**
     * Scope para filtrar por estado.
     * @param \Illuminate\Database\Eloquent\Builder<static> $query
     * @return \Illuminate\Database\Eloquent\Builder<static>
     */
    public function scopePorEstado(Builder $query, mixed $estado): Builder
    {
        return $query->where('estado', $estado);
    }

    /**
     * Scope para filtrar fondos abiertos.
     * @param \Illuminate\Database\Eloquent\Builder<static> $query
     * @return \Illuminate\Database\Eloquent\Builder<static>
     */
    public function scopeAbiertas(\Illuminate\Database\Eloquent\Builder $query): \Illuminate\Database\Eloquent\Builder
    {
        return $query->where('estado', self::ESTADO_ABIERTA);
    }

    /**
     * Scope para filtrar por responsable.
     * @param \Illuminate\Database\Eloquent\Builder<static> $query
     * @return \Illuminate\Database\Eloquent\Builder<static>
     */
    public function scopePorResponsable(Builder $query, mixed $responsableId): Builder
    {
        return $query->where('responsable_id', $responsableId);
    }

    /**
     * Determina si el fondo está abierto.
     */
    public function estaAbierta(): bool
    {
        return $this->estado === self::ESTADO_ABIERTA;
    }

    /**
     * Determina si el fondo está cerrado.
     */
    public function estaCerrada(): bool
    {
        return $this->estado === self::ESTADO_CERRADA;
    }

    /**
     * Determina si el fondo está liquidado.
     */
    public function estaLiquidada(): bool
    {
        return $this->estado === self::ESTADO_LIQUIDADA;
    }
}
