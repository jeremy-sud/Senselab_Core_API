<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use App\Traits\BelongsToTenant;
use App\Traits\HasCustomSoftDeletes;
/** @use HasFactory<\Database\Factories\BusUnidadFactory> */
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class BusUnidad extends Model
{
    /** @use HasFactory<\Database\Factories\BusUnidadFactory> */
    use HasFactory;
    use BelongsToTenant;
    use HasCustomSoftDeletes;

    /**
     * La tabla asociada al modelo.
     */
    protected $table = 'buses_unidades';

    /**
     * Nombre personalizado para los timestamps
     */
    public const CREATED_AT = 'creado_en';
    public const UPDATED_AT = 'actualizado_en';

    /**
     * Los atributos que son asignables masivamente.
     */
    protected $fillable = [
        'placa',
        'modelo_id',
        'capacidad_asientos',
        'cantidad_pisos',
        'plantilla_id',
        'layout_matriz_cache',
        'identificador_interno',
        'activo',
    ];

    /**
     * Los atributos que deben ser convertidos.
     */
    protected $casts = [
        'capacidad_asientos' => 'integer',
        'cantidad_pisos' => 'integer',
        'layout_matriz_cache' => 'array',
        'activo' => 'boolean',
        'eliminado' => 'boolean',
        'creado_en' => 'datetime',
        'actualizado_en' => 'datetime',
    ];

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
     * Relación con el modelo del bus.
     * @return \Illuminate\Database\Eloquent\Relations\BelongsTo<\App\Models\ModeloBus, $this>
     */
    public function modelo(): BelongsTo
    {
        return $this->belongsTo(ModeloBus::class, 'modelo_id');
    }

    /**
     * Scope para obtener unidades activas (no eliminadas).
     * @param \Illuminate\Database\Eloquent\Builder<static> $query
     * @return \Illuminate\Database\Eloquent\Builder<static>
     */
    public function scopeActivas(\Illuminate\Database\Eloquent\Builder $query): \Illuminate\Database\Eloquent\Builder
    {
        return $query->where('activo', true)
                    ->where('eliminado', false);
    }

    /**
     * Scope para buscar por placa.
     * @param \Illuminate\Database\Eloquent\Builder<static> $query
     * @return \Illuminate\Database\Eloquent\Builder<static>
     */
    public function scopePorPlaca(Builder $query, mixed $placa): Builder
    {
        return $query->where('placa', 'LIKE', "%{$placa}%");
    }

    /**
     * Scope para buscar por identificador interno.
     * @param \Illuminate\Database\Eloquent\Builder<static> $query
     * @return \Illuminate\Database\Eloquent\Builder<static>
     */
    public function scopePorIdentificador(Builder $query, mixed $identificador): Builder
    {
        return $query->where('identificador_interno', 'LIKE', "%{$identificador}%");
    }

    /**
     * Scope para filtrar por capacidad de asientos.
     * @param \Illuminate\Database\Eloquent\Builder<static> $query
     * @return \Illuminate\Database\Eloquent\Builder<static>
     */
    public function scopePorCapacidad(Builder $query, mixed $minimo, mixed $maximo = null): Builder
    {
        $query = $query->where('capacidad_asientos', '>=', $minimo);

        if ($maximo) {
            $query->where('capacidad_asientos', '<=', $maximo);
        }

        return $query;
    }

    /**
     * Obtiene el número de placa formateado.
     */
    public function getPrettyPlacaAttribute(): string
    {
        return strtoupper($this->placa);
    }

    /**
     * Obtiene la identificación completa del bus (placa + identificador interno).
     */
    public function getIdentificacionCompletaAttribute(): string
    {
        return $this->identificador_interno
            ? "{$this->placa} ({$this->identificador_interno})"
            : $this->placa;
    }

    /**
     * Relación: horarios/viajes programados asociados a la unidad.
     * @return \Illuminate\Database\Eloquent\Relations\BelongsTo<\App\Models\BusPlantillaAsiento, $this>
     */
    public function plantilla(): BelongsTo
    {
        return $this->belongsTo(BusPlantillaAsiento::class, 'plantilla_id');
    }

    /**
     * @return \Illuminate\Database\Eloquent\Relations\HasMany<\App\Models\BusAsiento, $this>
     */
    public function asientos(): HasMany
    {
        return $this->hasMany(BusAsiento::class, 'bus_id');
    }

    /**
     * @return \Illuminate\Database\Eloquent\Relations\HasMany<\App\Models\HorarioRuta, $this>
     */
    public function horariosRuta(): HasMany
    {
        return $this->hasMany(HorarioRuta::class, 'bus_id');
    }
}
