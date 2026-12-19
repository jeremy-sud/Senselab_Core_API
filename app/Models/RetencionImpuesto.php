<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use App\Traits\BelongsToTenant;
use App\Traits\HasCustomSoftDeletes;
use App\Traits\HasAuditFields;
/** @use HasFactory<\Database\Factories\RetencionImpuestoFactory> */
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * Modelo para la tabla `retenciones_impuestos`.
 * Gestiona retenciones de impuestos (renta, IVA) aplicadas a proveedores.
 *
 * @author Jeremy Arias Solano <deadmooncr@gmail.com>
 * @copyright 2025 Senselab
 */
class RetencionImpuesto extends Model
{
    /** @use HasFactory<\Database\Factories\RetencionImpuestoFactory> */
    use HasFactory;
    use BelongsToTenant;
    use HasCustomSoftDeletes;
    use HasAuditFields;

    protected $table = 'retenciones_impuestos';
    public $timestamps = true;

    public const CREATED_AT = 'created_at';
    public const UPDATED_AT = 'updated_at';

    protected $fillable = [
        'proveedor_id',
        'compra_id',
        'venta_id',
        'tipo_retencion',
        'porcentaje_retencion',
        'monto_base',
        'monto_retenido',
        'numero_comprobante',
        'fecha_retencion',
        'periodo_declaracion',
        'declarado',
        'notas',
        'eliminado',
    ];

    protected $casts = [
        'porcentaje_retencion' => 'decimal:2',
        'monto_base' => 'decimal:2',
        'monto_retenido' => 'decimal:2',
        'fecha_retencion' => 'date',
        'declarado' => 'boolean',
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

    /**
     * @return \Illuminate\Database\Eloquent\Relations\BelongsTo<\App\Models\Proveedor, $this>
     */
    public function proveedor(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(Proveedor::class);
    }

    /* --------------------- Scopes --------------------- */

    /**
     * @param \Illuminate\Database\Eloquent\Builder<static> $query
     * @return \Illuminate\Database\Eloquent\Builder<static>
     */
    public function scopeDeclaradas(\Illuminate\Database\Eloquent\Builder $query): \Illuminate\Database\Eloquent\Builder
    {
        return $query->where('declarado', true);
    }

    /**
     * @param \Illuminate\Database\Eloquent\Builder<static> $query
     * @return \Illuminate\Database\Eloquent\Builder<static>
     */
    public function scopePendientesDeclaracion(\Illuminate\Database\Eloquent\Builder $query): \Illuminate\Database\Eloquent\Builder
    {
        return $query->where('declarado', false);
    }

    /**
     * @param \Illuminate\Database\Eloquent\Builder<static> $query
     * @return \Illuminate\Database\Eloquent\Builder<static>
     */
    public function scopePorTipo(Builder $query, mixed $tipo): Builder
    {
        return $query->where('tipo_retencion', $tipo);
    }

    /**
     * @param \Illuminate\Database\Eloquent\Builder<static> $query
     * @return \Illuminate\Database\Eloquent\Builder<static>
     */
    public function scopePorPeriodo(Builder $query, mixed $periodo): Builder
    {
        return $query->where('periodo_declaracion', $periodo);
    }

    /* --------------------- Métodos --------------------- */

    public function esRetencionRenta(): mixed
    {
        return $this->tipo_retencion === 'renta';
    }

    public function esRetencionIVA(): mixed
    {
        return $this->tipo_retencion === 'iva';
    }

    public function fueDeclarada(): mixed
    {
        return $this->declarado === true;
    }

    public function marcarComoDeclarada(): void
    {
        $this->update(['declarado' => true]);
    }
}
