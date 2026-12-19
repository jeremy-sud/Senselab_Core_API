<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use App\Traits\BelongsToTenant;
use App\Traits\HasCustomSoftDeletes;
use App\Traits\HasAuditFields;
/** @use HasFactory<\Database\Factories\DeclaracionTributariaFactory> */
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * Modelo para la tabla `declaraciones_tributarias`.
 * Gestiona declaraciones de impuestos (IVA, Renta, etc.) ante Hacienda.
 *
 * @author Jeremy Arias Solano <deadmooncr@gmail.com>
 * @copyright 2025 Senselab
 */
class DeclaracionTributaria extends Model
{
    /** @use HasFactory<\Database\Factories\DeclaracionTributariaFactory> */
    use HasFactory;
    use BelongsToTenant;
    use HasCustomSoftDeletes;
    use HasAuditFields;

    protected $table = 'declaraciones_tributarias';
    public $timestamps = true;

    public const CREATED_AT = 'created_at';
    public const UPDATED_AT = 'updated_at';

    protected $fillable = [
        'tipo_declaracion',
        'periodo_fiscal',
        'fecha_inicio_periodo',
        'fecha_fin_periodo',
        'fecha_presentacion',
        'monto_base_imponible',
        'monto_impuesto',
        'monto_creditos',
        'monto_debitos',
        'monto_a_pagar',
        'monto_a_favor',
        'numero_confirmacion',
        'archivo_xml',
        'archivo_pdf',
        'estado',
        'notas',
        'eliminado',
    ];

    protected $casts = [
        'fecha_inicio_periodo' => 'date',
        'fecha_fin_periodo' => 'date',
        'fecha_presentacion' => 'date',
        'monto_base_imponible' => 'decimal:2',
        'monto_impuesto' => 'decimal:2',
        'monto_creditos' => 'decimal:2',
        'monto_debitos' => 'decimal:2',
        'monto_a_pagar' => 'decimal:2',
        'monto_a_favor' => 'decimal:2',
        'eliminado' => 'boolean',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
    ];

    /* --------------------- Relaciones --------------------- */

    /**
     * @return \Illuminate\Database\Eloquent\Relations\BelongsTo<\App\Models\Empresa, $this>
     */
    public function empresa(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(Empresa::class);
    }

    /* --------------------- Scopes --------------------- */

    /**
     * @param \Illuminate\Database\Eloquent\Builder<static> $query
     * @return \Illuminate\Database\Eloquent\Builder<static>
     */
    public function scopeBorradores(\Illuminate\Database\Eloquent\Builder $query): \Illuminate\Database\Eloquent\Builder
    {
        return $query->where('estado', 'borrador');
    }

    /**
     * @param \Illuminate\Database\Eloquent\Builder<static> $query
     * @return \Illuminate\Database\Eloquent\Builder<static>
     */
    public function scopeEnviadas(\Illuminate\Database\Eloquent\Builder $query): \Illuminate\Database\Eloquent\Builder
    {
        return $query->where('estado', 'enviada');
    }

    /**
     * @param \Illuminate\Database\Eloquent\Builder<static> $query
     * @return \Illuminate\Database\Eloquent\Builder<static>
     */
    public function scopeAceptadas(\Illuminate\Database\Eloquent\Builder $query): \Illuminate\Database\Eloquent\Builder
    {
        return $query->where('estado', 'aceptada');
    }

    /**
     * @param \Illuminate\Database\Eloquent\Builder<static> $query
     * @return \Illuminate\Database\Eloquent\Builder<static>
     */
    public function scopePorTipo(Builder $query, mixed $tipo): Builder
    {
        return $query->where('tipo_declaracion', $tipo);
    }

    /**
     * @param \Illuminate\Database\Eloquent\Builder<static> $query
     * @return \Illuminate\Database\Eloquent\Builder<static>
     */
    public function scopePorPeriodo(Builder $query, mixed $periodo): Builder
    {
        return $query->where('periodo_fiscal', $periodo);
    }

    /* --------------------- Métodos --------------------- */

    public function esIVA(): mixed
    {
        return $this->tipo_declaracion === 'D104';
    }

    public function esRenta(): mixed
    {
        return $this->tipo_declaracion === 'D101';
    }

    public function esBorrador(): mixed
    {
        return $this->estado === 'borrador';
    }

    public function fueAceptada(): mixed
    {
        return $this->estado === 'aceptada';
    }

    public function calcularSaldoNeto(): mixed
    {
        return $this->monto_a_pagar - $this->monto_a_favor;
    }
}
