<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
/** @use HasFactory<\Database\Factories\PagoFactory> */
use Illuminate\Database\Eloquent\Factories\HasFactory;
use App\Traits\BelongsToTenant;
use App\Traits\HasCustomSoftDeletes;
use App\Traits\HasAuditFields;
use App\Traits\HasActiveScope;
use Illuminate\Support\Str;

/**
 * Modelo para la tabla `pagos`.
 * Se crea a partir del CREATE TABLE obtenido de la base de datos.
 */
class Pago extends Model
{
    /** @use HasFactory<\Database\Factories\PagoFactory> */
    use HasFactory;
    use BelongsToTenant;
    use HasCustomSoftDeletes;
    use HasAuditFields;
    use HasActiveScope;

    protected $table = 'pagos';

    public $timestamps = true;

    /**
     * Nombres personalizados de las marcas de tiempo.
     */
    public const CREATED_AT = 'creado_en';
    public const UPDATED_AT = 'actualizado_en';

    protected $fillable = [
        'orden_compra_id',
        'cuenta_por_pagar_id',
        'proveedor_id',
        'cliente_id',
        'cuenta_por_cobrar_id',
        'forma_pago_id',
        'fecha_pago',
        'monto',
        'moneda',
        'descripcion',
        'referencia',
        'estado',
        'activo',
        'eliminado',
        'creado_en',
        'actualizado_en',
    ];

    protected $casts = [
        'fecha_pago' => 'datetime',
        'monto' => 'decimal:2',
        'activo' => 'boolean',
        'eliminado' => 'boolean',
    ];

    /**


     * @var array<string, mixed>


     */

    public static $rules = [
        'empresa_id' => 'required|exists:empresas,id',
        'forma_pago_id' => 'required|exists:formas_pago,id',
        'fecha_pago' => 'required|date',
        'monto' => 'required|numeric|min:0.01',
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
     * @return \Illuminate\Database\Eloquent\Relations\BelongsTo<\App\Models\OrdenCompra, $this>
     */
    public function ordenCompra(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(OrdenCompra::class, 'orden_compra_id');
    }

    /**
     * @return \Illuminate\Database\Eloquent\Relations\BelongsTo<\App\Models\CuentaPorPagar, $this>
     */
    public function cuentaPorPagar(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(CuentaPorPagar::class, 'cuenta_por_pagar_id');
    }

    /**
     * @return \Illuminate\Database\Eloquent\Relations\BelongsTo<\App\Models\Proveedor, $this>
     */
    public function proveedor(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(Proveedor::class);
    }

    /**
     * @return \Illuminate\Database\Eloquent\Relations\BelongsTo<\App\Models\Cliente, $this>
     */
    public function cliente(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(Cliente::class);
    }

    /**
     * @return \Illuminate\Database\Eloquent\Relations\BelongsTo<\App\Models\CuentaPorCobrar, $this>
     */
    public function cuentaPorCobrar(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(CuentaPorCobrar::class, 'cuenta_por_cobrar_id');
    }

    /**
     * @return \Illuminate\Database\Eloquent\Relations\BelongsTo<\App\Models\FormaPago, $this>
     */
    public function formaPago(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(FormaPago::class, 'forma_pago_id');
    }

    /* --------------------- Scopes --------------------- */
    /**
     * @return \Illuminate\Database\Eloquent\Builder<static>
     */
    public function scopeActivos(mixed $q): Builder
    {
        return $q->where('activo', true)->where('eliminado', false);
    }

    /**
     * @return \Illuminate\Database\Eloquent\Builder<static>
     */
    public function scopePorEmpresa(mixed $q, mixed $empresaId): Builder
    {
        return $q->where('empresa_id', $empresaId);
    }

    /**
     * @return \Illuminate\Database\Eloquent\Builder<static>
     */
    public function scopeRecientes(mixed $q, mixed $limit = 10): Builder
    {
        return $q->orderBy('fecha_pago', 'desc')->limit($limit);
    }

    /* --------------------- Boot / eventos --------------------- */
    protected static function boot(): void
    {
        parent::boot();

        static::saving(function (Pago $pago) {
            // Normalizaciones
            if (isset($pago->referencia)) {
                $pago->referencia = trim($pago->referencia);
            }

            if (isset($pago->estado)) {
                $pago->estado = Str::lower(trim($pago->estado));
            }

            // Validación simple de coherencia: si existe orden_compra_id, marcar proveedor si está vacío
            if (isset($pago->orden_compra_id) && empty($pago->proveedor_id) && $pago->relationLoaded('ordenCompra')) {
                $oc = $pago->ordenCompra;
                if ($oc && isset($oc->proveedor_id)) {
                    $pago->proveedor_id = $oc->proveedor_id;
                }
            }
        });
    }

    /* --------------------- Helpers --------------------- */
    public function esAnulable(): mixed
    {
        return in_array($this->estado, ['pendiente', 'confirmado']);
    }
}
