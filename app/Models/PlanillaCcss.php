<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use App\Traits\BelongsToTenant;
use App\Traits\HasCustomSoftDeletes;
use App\Traits\HasAuditFields;
/** @use HasFactory<\Database\Factories\PlanillaCcssFactory> */
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * Modelo para la tabla `planillas_ccss`.
 * Gestiona planillas de CCSS mensuales por empresa.
 *
 * @property bool $eliminado
 * @author Jeremy Arias Solano <deadmooncr@gmail.com>
 * @copyright 2025 Senselab
 */
class PlanillaCcss extends Model
{
    /** @use HasFactory<\Database\Factories\PlanillaCcssFactory> */
    use HasFactory;
    use BelongsToTenant;
    use HasCustomSoftDeletes;
    use HasAuditFields;

    protected $table = 'planillas_ccss';
    public $timestamps = true;

    public const CREATED_AT = 'creado_en';
    public const UPDATED_AT = 'actualizado_en';

    protected $fillable = [
        'periodo_nomina_id',
        'periodo',
        'fecha_generacion',
        'fecha_presentacion',
        'numero_planilla',
        'total_empleados',
        'total_salarios',
        'total_cuota_obrera',
        'total_cuota_patronal',
        'total_a_pagar',
        'archivo_xml',
        'archivo_pdf',
        'estado',
        'fecha_pago',
        'notas',
        'eliminado',
    ];

    protected $casts = [
        'fecha_generacion' => 'date',
        'fecha_presentacion' => 'date',
        'fecha_pago' => 'date',
        'total_empleados' => 'integer',
        'total_salarios' => 'decimal:2',
        'total_cuota_obrera' => 'decimal:2',
        'total_cuota_patronal' => 'decimal:2',
        'total_a_pagar' => 'decimal:2',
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
     * @return \Illuminate\Database\Eloquent\Relations\BelongsTo<\App\Models\PeriodoNomina, $this>
     */
    public function periodoNomina(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(PeriodoNomina::class);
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
    public function scopePagadas(\Illuminate\Database\Eloquent\Builder $query): \Illuminate\Database\Eloquent\Builder
    {
        return $query->where('estado', 'pagada');
    }

    /**
     * @param \Illuminate\Database\Eloquent\Builder<static> $query
     * @return \Illuminate\Database\Eloquent\Builder<static>
     */
    public function scopePorPeriodo(Builder $query, mixed $periodo): Builder
    {
        return $query->where('periodo', $periodo);
    }

    /* --------------------- Métodos --------------------- */

    public function esBorrador(): mixed
    {
        return $this->estado === 'borrador';
    }

    public function fuePagada(): mixed
    {
        return $this->estado === 'pagada';
    }

    public function calcularTotalCuotas(): mixed
    {
        return $this->total_cuota_obrera + $this->total_cuota_patronal;
    }

    public function marcarComoPagada(): void
    {
        $this->update([
            'estado' => 'pagada',
            'fecha_pago' => now(),
        ]);
    }
}
