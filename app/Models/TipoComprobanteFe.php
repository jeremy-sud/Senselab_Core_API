<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use App\Traits\HasCustomSoftDeletes;
use App\Traits\HasAuditFields;
use App\Traits\HasActiveScope;
/** @use HasFactory<\Database\Factories\TipoComprobanteFeFactory> */
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * Modelo para la tabla `tipos_comprobantes_fe`.
 * Catálogo de tipos de comprobantes según DGT Costa Rica.
 *
 * @author Jeremy Arias Solano <deadmooncr@gmail.com>
 * @copyright 2025 Senselab
 */
class TipoComprobanteFe extends Model
{
    /** @use HasFactory<\Database\Factories\TipoComprobanteFeFactory> */
    use HasFactory;
    use HasCustomSoftDeletes;
    use HasAuditFields;
    use HasActiveScope;

    protected $table = 'tipos_comprobantes_fe';
    public $timestamps = true;

    public const CREATED_AT = 'created_at';
    public const UPDATED_AT = 'updated_at';

    protected $fillable = [
        'codigo_dgt',
        'nombre',
        'descripcion',
        'requiere_referencia',
        'permite_exportacion',
        'activo',
        'eliminado',
    ];

    protected $casts = [
        'requiere_referencia' => 'boolean',
        'permite_exportacion' => 'boolean',
        'activo' => 'boolean',
        'eliminado' => 'boolean',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
    ];

    /* --------------------- Scopes --------------------- */

    /**
     * @param \Illuminate\Database\Eloquent\Builder<static> $query
     * @return \Illuminate\Database\Eloquent\Builder<static>
     */
    public function scopeActivos(\Illuminate\Database\Eloquent\Builder $query): \Illuminate\Database\Eloquent\Builder
    {
        return $query->where('activo', true)->where('eliminado', false);
    }

    /**
     * @param \Illuminate\Database\Eloquent\Builder<static> $query
     * @return \Illuminate\Database\Eloquent\Builder<static>
     */
    public function scopePorCodigo(Builder $query, mixed $codigo): Builder
    {
        return $query->where('codigo_dgt', $codigo);
    }

    /**
     * @param \Illuminate\Database\Eloquent\Builder<static> $query
     * @return \Illuminate\Database\Eloquent\Builder<static>
     */
    public function scopeQueRequierenReferencia(\Illuminate\Database\Eloquent\Builder $query): \Illuminate\Database\Eloquent\Builder
    {
        return $query->where('requiere_referencia', true);
    }

    /**
     * @param \Illuminate\Database\Eloquent\Builder<static> $query
     * @return \Illuminate\Database\Eloquent\Builder<static>
     */
    public function scopePermiteExportacion(\Illuminate\Database\Eloquent\Builder $query): \Illuminate\Database\Eloquent\Builder
    {
        return $query->where('permite_exportacion', true);
    }

    /* --------------------- Métodos --------------------- */

    public function esFacturaElectronica(): mixed
    {
        return $this->codigo_dgt === '01';
    }

    public function esNotaCredito(): mixed
    {
        return $this->codigo_dgt === '03';
    }

    public function esNotaDebito(): mixed
    {
        return $this->codigo_dgt === '02';
    }

    public function esTiquete(): mixed
    {
        return $this->codigo_dgt === '04';
    }
}
