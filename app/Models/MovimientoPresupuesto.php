<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use App\Traits\HasCustomSoftDeletes;
use App\Traits\HasAuditFields;
use App\Traits\HasActiveScope;
use Spatie\Multitenancy\Models\Concerns\UsesTenantConnection;
use App\Traits\BelongsToTenant;

class MovimientoPresupuesto extends Model
{
    /** @use HasFactory<\Database\Factories\MovimientoPresupuestoFactory> */
    use HasFactory;
    use UsesTenantConnection;
    use BelongsToTenant;
    use HasCustomSoftDeletes;
    use HasAuditFields;
    use HasActiveScope;

    public const CREATED_AT = 'creado_en';
    public const UPDATED_AT = 'actualizado_en';

    /**
     * La tabla asociada al modelo.
     *
     * @var string
     */
    protected $table = 'movimiento_presupuestos';

    /**
     * Los atributos que son asignables masivamente.
     *
     * @var list<string>
     */
    protected $fillable = [
        'sucursal_id',
        'detalle_presupuesto_id',
        'monto',
        'fecha',
        'descripcion',
        'tipo',
        'referencia_tipo',
        'referencia_id',
        'activo',
        'eliminado',
    ];

    /**
     * Los atributos que deben ser convertidos a tipos nativos.
     *
     * @var array<string, string>
     */
    protected $casts = [
        'monto' => 'decimal:2',
        'fecha' => 'date',
        'activo' => 'boolean',
        'eliminado' => 'boolean',
        'creado_en' => 'datetime',
        'actualizado_en' => 'datetime',
    ];

    /**
     * Get the detalle de presupuesto associated with the movimiento.
     * @return \Illuminate\Database\Eloquent\Relations\BelongsTo<\App\Models\DetallePresupuesto, $this>
     */
    public function detallePresupuesto(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(DetallePresupuesto::class);
    }

    /**
     * Get the parent referencia model (factura, compra, etc).
     * @return \Illuminate\Database\Eloquent\Relations\MorphTo<\Illuminate\Database\Eloquent\Model, $this>
     */
    public function referencia(): \Illuminate\Database\Eloquent\Relations\MorphTo
    {
        return $this->morphTo();
    }
}
