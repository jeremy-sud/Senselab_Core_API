<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use App\Traits\HasCustomSoftDeletes;
use App\Traits\HasAuditFields;
use App\Traits\HasActiveScope;
/** @use HasFactory<\Database\Factories\DeduccionLegalFactory> */
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * Modelo para la tabla `deducciones_legales`.
 * Catálogo de deducciones legales aplicables a nómina (CCSS, INS, LPT, etc.).
 *
 * @author Jeremy Arias Solano <deadmooncr@gmail.com>
 * @copyright 2025 Senselab
 */
class DeduccionLegal extends Model
{
    /** @use HasFactory<\Database\Factories\DeduccionLegalFactory> */
    use HasFactory;
    use HasCustomSoftDeletes;
    use HasAuditFields;
    use HasActiveScope;

    public const ACTIVE_COLUMN = 'activa';

    protected $table = 'deducciones_legales';
    public $timestamps = true;

    public const CREATED_AT = 'created_at';
    public const UPDATED_AT = 'updated_at';

    protected $fillable = [
        'codigo',
        'nombre',
        'descripcion',
        'tipo',
        'porcentaje_base',
        'monto_fijo',
        'aplica_sobre',
        'es_obligatoria',
        'activa',
        'eliminado',
    ];

    protected $casts = [
        'porcentaje_base' => 'decimal:3',
        'monto_fijo' => 'decimal:2',
        'es_obligatoria' => 'boolean',
        'activa' => 'boolean',
        'eliminado' => 'boolean',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
    ];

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
    public function scopeObligatorias(\Illuminate\Database\Eloquent\Builder $query): \Illuminate\Database\Eloquent\Builder
    {
        return $query->where('es_obligatoria', true);
    }

    /**
     * @param \Illuminate\Database\Eloquent\Builder<static> $query
     * @return \Illuminate\Database\Eloquent\Builder<static>
     */
    public function scopePorTipo(Builder $query, mixed $tipo): Builder
    {
        return $query->where('tipo', $tipo);
    }

    /* --------------------- Métodos --------------------- */

    public function esCCSS(): mixed
    {
        return in_array($this->tipo, ['ccss_obrero', 'ccss_patronal']);
    }

    public function esINS(): mixed
    {
        return in_array($this->tipo, ['ins_laboral', 'ins_lpt']);
    }

    public function calcularMonto(mixed $salario): string
    {
        if ($this->monto_fijo !== null) {
            return bcadd((string) $this->monto_fijo, '0', 2);
        }

        if ($this->porcentaje_base !== null) {
            $salarioRaw = (string) $salario;
            /** @var numeric-string $salarioStr */
            $salarioStr = is_numeric($salarioRaw) ? $salarioRaw : '0';
            $pctStr = (string) $this->porcentaje_base;

            $raw = bcdiv(bcmul($salarioStr, $pctStr, 6), '100', 6);
            $halfStep = str_starts_with($raw, '-') ? '-0.005' : '0.005';

            return bcadd($raw, $halfStep, 2);
        }

        return '0.00';
    }

    public function esObligatoria(): mixed
    {
        return $this->es_obligatoria === true;
    }
}
