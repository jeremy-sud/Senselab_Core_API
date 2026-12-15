<?php

declare(strict_types=1);

namespace App\Models;

use App\Exceptions\BusinessException;
use App\Traits\BelongsToTenant;
use App\Traits\HasActiveScope;
use App\Traits\HasAuditFields;
use App\Traits\HasCustomSoftDeletes;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Detalle de nómina por empleado en un período.
 * Endurecido en FASE 56 (DOM-12 / Regla 1): aislado por tenant vía `BelongsToTenant`
 * (`empresa_id` excluido de `$fillable`) y totales exactos en `bcmath` con rechazo de `salario_neto < 0`.
 */
class NominaEmpleado extends Model
{
    /** @use HasFactory<\Database\Factories\NominaEmpleadoFactory> */
    use HasFactory;
    use BelongsToTenant;
    use HasCustomSoftDeletes;
    use HasAuditFields;
    use HasActiveScope;

    protected $table = 'nomina_empleados';

    public const CREATED_AT = 'creado_en';
    public const UPDATED_AT = 'actualizado_en';

    /** @var list<string> */
    protected $fillable = [
        'periodo_nomina_id',
        'empleado_id',
        'salario_bruto',
        'horas_extras',
        'monto_horas_extras',
        'bonificaciones',
        'total_devengado',
        'deducciones_ccss',
        'deducciones_impuesto_renta',
        'otras_deducciones',
        'total_deducciones',
        'salario_neto',
        'observaciones',
        'activo',
        'eliminado',
    ];

    /** @var array<string, string> */
    protected $casts = [
        'salario_bruto' => 'decimal:2',
        'horas_extras' => 'decimal:2',
        'monto_horas_extras' => 'decimal:2',
        'bonificaciones' => 'decimal:2',
        'total_devengado' => 'decimal:2',
        'deducciones_ccss' => 'decimal:2',
        'deducciones_impuesto_renta' => 'decimal:2',
        'otras_deducciones' => 'decimal:2',
        'total_deducciones' => 'decimal:2',
        'salario_neto' => 'decimal:2',
        'activo' => 'boolean',
        'eliminado' => 'boolean',
        'creado_en' => 'datetime',
        'actualizado_en' => 'datetime',
    ];

    /**
     * @return BelongsTo<PeriodoNomina, $this>
     */
    public function periodoNomina(): BelongsTo
    {
        return $this->belongsTo(PeriodoNomina::class);
    }

    /**
     * @return BelongsTo<Empleado, $this>
     */
    public function empleado(): BelongsTo
    {
        return $this->belongsTo(Empleado::class);
    }

    /**
     * @param Builder<NominaEmpleado> $query
     * @return Builder<NominaEmpleado>
     */
    public function scopeActivos(Builder $query): Builder
    {
        return $query->where('activo', true)->where('eliminado', false);
    }

    /**
     * @param Builder<NominaEmpleado> $query
     * @return Builder<NominaEmpleado>
     */
    public function scopePorPeriodo(Builder $query, mixed $periodoId): Builder
    {
        return $query->where('periodo_nomina_id', $periodoId);
    }

    /**
     * @param Builder<NominaEmpleado> $query
     * @return Builder<NominaEmpleado>
     */
    public function scopePorEmpleado(Builder $query, mixed $empleadoId): Builder
    {
        return $query->where('empleado_id', $empleadoId);
    }

    protected static function boot(): void
    {
        parent::boot();

        // Auto-derivar empresa_id desde período o empleado cuando se crea fuera de petición HTTP autenticada
        static::creating(static function (NominaEmpleado $nomina): void {
            if (empty($nomina->getAttribute('empresa_id'))) {
                $empresaId = null;
                $periodoId = $nomina->getAttribute('periodo_nomina_id');
                $empleadoId = $nomina->getAttribute('empleado_id');

                if (! empty($periodoId)) {
                    $empresaId = PeriodoNomina::withoutGlobalScopes()
                        ->where('id', $periodoId)
                        ->value('empresa_id');
                }

                if ($empresaId === null && ! empty($empleadoId)) {
                    $empresaId = Empleado::withoutGlobalScopes()
                        ->where('id', $empleadoId)
                        ->value('empresa_id');
                }

                if ($empresaId !== null) {
                    $nomina->setAttribute('empresa_id', (int) $empresaId);
                }
            }
        });

        // Cálculo exacto en bcmath con prohibición de salario neto negativo (DOM-12)
        static::saving(static function (NominaEmpleado $nomina): void {
            /** @var numeric-string $bruto */
            $bruto = bcadd((string) ($nomina->salario_bruto ?? '0'), '0', 2);
            /** @var numeric-string $extras */
            $extras = bcadd((string) ($nomina->monto_horas_extras ?? '0'), '0', 2);
            /** @var numeric-string $bonif */
            $bonif = bcadd((string) ($nomina->bonificaciones ?? '0'), '0', 2);
            /** @var numeric-string $ccss */
            $ccss = bcadd((string) ($nomina->deducciones_ccss ?? '0'), '0', 2);
            /** @var numeric-string $renta */
            $renta = bcadd((string) ($nomina->deducciones_impuesto_renta ?? '0'), '0', 2);
            /** @var numeric-string $otras */
            $otras = bcadd((string) ($nomina->otras_deducciones ?? '0'), '0', 2);

            $totalDevengado = bcadd(bcadd($bruto, $extras, 2), $bonif, 2);
            $totalDeducciones = bcadd(bcadd($ccss, $renta, 2), $otras, 2);
            $salarioNeto = bcsub($totalDevengado, $totalDeducciones, 2);

            if (bccomp($salarioNeto, '0.00', 2) < 0) {
                throw new BusinessException(
                    "El salario neto ({$salarioNeto}) no puede ser negativo; las deducciones ({$totalDeducciones}) superan el total devengado ({$totalDevengado})."
                );
            }

            $nomina->total_devengado = $totalDevengado;
            $nomina->total_deducciones = $totalDeducciones;
            $nomina->salario_neto = $salarioNeto;
        });
    }
}
