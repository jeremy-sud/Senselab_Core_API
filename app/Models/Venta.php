<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
/** @use HasFactory<\Database\Factories\VentaFactory> */
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use App\Traits\BelongsToTenant;
use App\Traits\HasCustomSoftDeletes;
use App\Traits\HasAuditFields;
use App\Traits\HasActiveScope;

class Venta extends Model
{
    /** @use HasFactory<\Database\Factories\VentaFactory> */
    use HasFactory;
    use BelongsToTenant;
    use HasCustomSoftDeletes;
    use HasAuditFields;
    use HasActiveScope;
    /**
     * Tabla asociada al modelo.
     *
     * @var string
     */
    protected $table = 'ventas';

    /**
     * Clave primaria de la tabla.
     *
     * @var string
     */
    protected $primaryKey = 'id';

    /**
     * Atributos que se pueden asignar de manera masiva.
     *
     * @var list<string>
     */
    protected $fillable = [
        'sucursal_id',
        'cliente_id',
        'usuario_id',
        'fecha_venta',
        'fecha_vencimiento',
        'tipo_comprobante',
        'serie_comprobante',
        'numero_comprobante',
        'clave_numerica_hacienda',
        'consecutivo_hacienda',
        'moneda',
        'subtotal_bruto_total',
        'monto_descuento_total',
        'subtotal_neto_total',
        'monto_impuesto_total',
        'monto_total_venta',
        'estado_venta',
        'condicion_pago',
        'condicion_venta_dgt',
        'plazo_credito_dias',
        'observaciones',
        'xml_enviado',
        'xml_respuesta_hacienda',
        'estado_hacienda',
        'tipo_referencia_doc',
        'clave_referencia_doc',
        'forma_pago_id',
        'activo',
        'eliminado',
        'fecha_emision_hacienda',
    ];

    /**
     * Atributos que deben ser convertidos a tipos nativos.
     *
     * @var array<string, string>
     */
    protected $casts = [
        'fecha_venta' => 'datetime',
        'fecha_vencimiento' => 'date',
        'subtotal_bruto_total' => 'decimal:2',
        'monto_descuento_total' => 'decimal:2',
        'subtotal_neto_total' => 'decimal:2',
        'monto_impuesto_total' => 'decimal:2',
        'monto_total_venta' => 'decimal:2',
        'plazo_credito_dias' => 'integer',
        'activo' => 'boolean',
        'eliminado' => 'boolean',
        'creado_en' => 'datetime',
        'actualizado_en' => 'datetime',
        'fecha_emision_hacienda' => 'datetime',
    ];

    /**
     * Indica si el modelo tiene marcas de tiempo.
     *
     * @var bool
     */
    public $timestamps = true;

    /**
     * Nombres personalizados de las marcas de tiempo.
     */
    const CREATED_AT = 'creado_en';
    const UPDATED_AT = 'actualizado_en';

    /**
     * Relación con el modelo Empresa.
     * @return \Illuminate\Database\Eloquent\Relations\BelongsTo<\App\Models\Empresa, $this>
     */
    public function empresa(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(Empresa::class, 'empresa_id');
    }

    /**
     * Relación con el modelo Sucursal.
     * @return \Illuminate\Database\Eloquent\Relations\BelongsTo<\App\Models\Sucursal, $this>
     */
    public function sucursal(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(Sucursal::class, 'sucursal_id');
    }

    /**
     * Relación con el modelo Cliente.
     * @return \Illuminate\Database\Eloquent\Relations\BelongsTo<\App\Models\Cliente, $this>
     */
    public function cliente(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(Cliente::class, 'cliente_id');
    }

    /**
     * Relación con el modelo Usuario.
     * @return \Illuminate\Database\Eloquent\Relations\BelongsTo<\App\Models\Usuario, $this>
     */
    public function usuario(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'usuario_id');
    }

    /**
     * Relación con el modelo FormaPago.
     * @return \Illuminate\Database\Eloquent\Relations\BelongsTo<\App\Models\FormaPago, $this>
     */
    public function formaPago(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(FormaPago::class, 'forma_pago_id');
    }

    /**
     * Relación con los detalles de venta.
     * @return \Illuminate\Database\Eloquent\Relations\HasMany<\App\Models\DetalleVenta, $this>
     */
    public function detalles(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(DetalleVenta::class, 'venta_id');
    }

    /**
     * Relación con las cuentas por cobrar.
     * @return \Illuminate\Database\Eloquent\Relations\HasMany<\App\Models\CuentaPorCobrar, $this>
     */
    public function cuentasPorCobrar(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(CuentaPorCobrar::class, 'venta_id');
    }

    /**
     * Relación con las salidas de inventario.
     * @return \Illuminate\Database\Eloquent\Relations\HasMany<\App\Models\SalidaInventario, $this>
     */
    public function salidasInventario(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(SalidaInventario::class, 'venta_id');
    }

    /**
     * Relación con los comprobantes electrónicos emitidos ante Hacienda para esta venta.
     *
     * @return \Illuminate\Database\Eloquent\Relations\HasMany<\App\Models\ComprobanteElectronicoFe, $this>
     */
    public function comprobantesElectronicos(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(ComprobanteElectronicoFe::class, 'venta_id');
    }

    /**
     * Relación con el comprobante electrónico (Facturación Electrónica DGT).
     * @return \Illuminate\Database\Eloquent\Relations\HasOne<\App\Models\ComprobanteElectronicoFe, $this>
     */
    public function facturaElectronica(): \Illuminate\Database\Eloquent\Relations\HasOne
    {
        return $this->hasOne(ComprobanteElectronicoFe::class, 'clave', 'clave_numerica_hacienda');
    }

    /**
     * Scope para filtrar solo los registros activos.
     * @param \Illuminate\Database\Eloquent\Builder<static> $query
     * @return \Illuminate\Database\Eloquent\Builder<static>
     */
    public function scopeActivos(\Illuminate\Database\Eloquent\Builder $query): \Illuminate\Database\Eloquent\Builder
    {
        return $query->where('activo', true);
    }

    /**
     * Scope para filtrar solo los registros no eliminados.
     * @param \Illuminate\Database\Eloquent\Builder<static> $query
     * @return \Illuminate\Database\Eloquent\Builder<static>
     */
    public function scopeNoEliminados(\Illuminate\Database\Eloquent\Builder $query): \Illuminate\Database\Eloquent\Builder
    {
        return $query->where('eliminado', false);
    }
}
