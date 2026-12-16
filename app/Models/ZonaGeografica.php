<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use App\Traits\BelongsToTenant;
use App\Traits\HasCustomSoftDeletes;
use App\Traits\HasAuditFields;
use App\Traits\HasActiveScope;
/** @use HasFactory<\Database\Factories\ZonaGeograficaFactory> */
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * Modelo para la tabla `zonas_geograficas`.
 * Gestiona zonas geográficas (provincias, cantones, zonas de ventas, rutas).
 *
 * @author Jeremy Arias Solano <deadmooncr@gmail.com>
 * @copyright 2025 Senselab
 */
class ZonaGeografica extends Model
{
    /** @use HasFactory<\Database\Factories\ZonaGeograficaFactory> */
    use HasFactory;
    use BelongsToTenant;
    use HasCustomSoftDeletes;
    use HasAuditFields;
    use HasActiveScope;

    public const ACTIVE_COLUMN = 'activa';

    protected $table = 'zonas_geograficas';
    public $timestamps = true;

    public const CREATED_AT = 'creado_en';
    public const UPDATED_AT = 'actualizado_en';

    protected $fillable = [
        'codigo',
        'nombre',
        'tipo',
        'zona_padre_id',
        'provincias_incluidas',
        'vendedor_asignado_id',
        'activa',
        'eliminado',
    ];

    protected $casts = [
        'provincias_incluidas' => 'array',
        'activa' => 'boolean',
        'eliminado' => 'boolean',
        'creado_en' => 'datetime',
        'actualizado_en' => 'datetime',
    ];

    /* --------------------- Relaciones --------------------- */

    /**
     * @return \Illuminate\Database\Eloquent\Relations\BelongsTo<\App\Models\Empresa, $this>
     */
    public function empresa(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(Empresa::class);
    }

    /**
     * @return \Illuminate\Database\Eloquent\Relations\BelongsTo<\App\Models\ZonaGeografica, $this>
     */
    public function zonaPadre(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(ZonaGeografica::class, 'zona_padre_id');
    }

    /**
     * @return \Illuminate\Database\Eloquent\Relations\HasMany<\App\Models\ZonaGeografica, $this>
     */
    public function zonasHijas(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(ZonaGeografica::class, 'zona_padre_id');
    }

    /**
     * @return \Illuminate\Database\Eloquent\Relations\BelongsTo<\App\Models\Empleado, $this>
     */
    public function vendedorAsignado(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(Empleado::class, 'vendedor_asignado_id');
    }

    /* --------------------- Scopes --------------------- */

    /**
     * @param \Illuminate\Database\Eloquent\Builder<static> $query
     * @return \Illuminate\Database\Eloquent\Builder<static>
     */
    public function scopeActivas(\Illuminate\Database\Eloquent\Builder $query): \Illuminate\Database\Eloquent\Builder
    {
        return $query->where('activa', true)->where('eliminado', false);
    }

    /**
     * @param \Illuminate\Database\Eloquent\Builder<static> $query
     * @return \Illuminate\Database\Eloquent\Builder<static>
     */
    public function scopePorTipo(Builder $query, mixed $tipo): Builder
    {
        return $query->where('tipo', $tipo);
    }

    /**
     * @param \Illuminate\Database\Eloquent\Builder<static> $query
     * @return \Illuminate\Database\Eloquent\Builder<static>
     */
    public function scopeProvincias(\Illuminate\Database\Eloquent\Builder $query): \Illuminate\Database\Eloquent\Builder
    {
        return $query->where('tipo', 'provincia');
    }

    /**
     * @param \Illuminate\Database\Eloquent\Builder<static> $query
     * @return \Illuminate\Database\Eloquent\Builder<static>
     */
    public function scopeCantones(\Illuminate\Database\Eloquent\Builder $query): \Illuminate\Database\Eloquent\Builder
    {
        return $query->where('tipo', 'canton');
    }

    /**
     * @param \Illuminate\Database\Eloquent\Builder<static> $query
     * @return \Illuminate\Database\Eloquent\Builder<static>
     */
    public function scopeZonasVentas(\Illuminate\Database\Eloquent\Builder $query): \Illuminate\Database\Eloquent\Builder
    {
        return $query->where('tipo', 'zona_ventas');
    }

    /* --------------------- Métodos --------------------- */

    public function esProvincia(): mixed
    {
        return $this->tipo === 'provincia';
    }

    public function esCanton(): mixed
    {
        return $this->tipo === 'canton';
    }

    public function esZonaVentas(): mixed
    {
        return $this->tipo === 'zona_ventas';
    }

    public function tieneVendedorAsignado(): mixed
    {
        return !is_null($this->vendedor_asignado_id);
    }
}
