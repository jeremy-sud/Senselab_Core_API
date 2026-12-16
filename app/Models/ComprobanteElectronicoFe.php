<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
/** @use HasFactory<\Database\Factories\ComprobanteElectronicoFeFactory> */
use Illuminate\Database\Eloquent\Factories\HasFactory;
use App\Traits\BelongsToTenant;

/**
 * Modelo para Comprobantes Electrónicos de Facturación Electrónica Costa Rica
 *
 * Representa facturas, notas de crédito/débito y tiquetes electrónicos
 * según estándares del Ministerio de Hacienda de Costa Rica.
 */
class ComprobanteElectronicoFe extends Model
{
    /** @use HasFactory<\Database\Factories\ComprobanteElectronicoFeFactory> */
    use HasFactory;
    use SoftDeletes;
    use BelongsToTenant;

    /**
     * Nombre de la tabla en la base de datos.
     */
    protected $table = 'comprobantes_electronicos_fe';

    /**
     * Atributos asignables en masa.
     */
    protected $fillable = [
        'venta_id',
        'tipo_documento',
        'clave',
        'consecutivo',
        'fecha_emision',
        'receptor_tipo_identificacion',
        'receptor_numero_identificacion',
        'receptor_nombre',
        'receptor_email',
        'receptor_provincia',
        'receptor_canton',
        'receptor_distrito',
        'receptor_barrio',
        'receptor_otras_senas',
        'receptor_otras_senas_extranjero',
        'receptor_nombre_comercial',
        'receptor_telefono_codigo_pais',
        'receptor_telefono_numero',
        'codigo_actividad_receptor',
        'moneda',
        'tipo_cambio',
        'observaciones',
        'total_servicios_gravados',
        'total_servicios_exentos',
        'total_servicios_exonerados',
        'total_servicios_no_sujeto',
        'total_mercancias_gravadas',
        'total_mercancias_exentas',
        'total_mercancias_exoneradas',
        'total_mercancias_no_sujeta',
        'total_gravado',
        'total_exento',
        'total_exonerado',
        'total_no_sujeto',
        'total_venta',
        'total_descuentos',
        'total_venta_neta',
        'total_impuesto',
        'total_imp_asum_emisor_fabrica',
        'total_iva_devuelto',
        'total_otros_cargos',
        'total_comprobante',
        'condicion_venta',
        'condicion_venta_otros',
        'medio_pago',
        'plazo_credito',
        'tipo_transaccion',
        'emisor_otras_senas_extranjero',
        'xml_original',
        'xml_firmado',
        'estado',
        'situacion',
        'respuesta_hacienda_xml',
        'mensaje_hacienda',
        'codigo_respuesta_hacienda',
        'fecha_envio',
        'fecha_recibido',
        'fecha_procesado',
        'fecha_respuesta',
        'intentos_envio',
        'consultas_estado_count',
        'ultimo_intento',
        'ultimo_error',
        'metadata',
    ];

    /**
     * Atributos que deben ser casteados a tipos nativos.
     */
    protected $casts = [
        'fecha_emision' => 'datetime',
        'tipo_cambio' => 'decimal:5',
        'total_servicios_gravados' => 'decimal:5',
        'total_servicios_exentos' => 'decimal:5',
        'total_servicios_exonerados' => 'decimal:5',
        'total_servicios_no_sujeto' => 'decimal:5',
        'total_mercancias_gravadas' => 'decimal:5',
        'total_mercancias_exentas' => 'decimal:5',
        'total_mercancias_exoneradas' => 'decimal:5',
        'total_mercancias_no_sujeta' => 'decimal:5',
        'total_gravado' => 'decimal:5',
        'total_exento' => 'decimal:5',
        'total_exonerado' => 'decimal:5',
        'total_no_sujeto' => 'decimal:5',
        'total_venta' => 'decimal:5',
        'total_descuentos' => 'decimal:5',
        'total_venta_neta' => 'decimal:5',
        'total_impuesto' => 'decimal:5',
        'total_imp_asum_emisor_fabrica' => 'decimal:5',
        'total_iva_devuelto' => 'decimal:5',
        'total_otros_cargos' => 'decimal:5',
        'total_comprobante' => 'decimal:5',
        'plazo_credito' => 'integer',
        'fecha_envio' => 'datetime',
        'fecha_recibido' => 'datetime',
        'fecha_procesado' => 'datetime',
        'fecha_respuesta' => 'datetime',
        'intentos_envio' => 'integer',
        'consultas_estado_count' => 'integer',
        'ultimo_intento' => 'datetime',
        'metadata' => 'array',
        'deleted_at' => 'datetime',
    ];

    /**
     * Relación: Pertenece a una Empresa.
     * @return \Illuminate\Database\Eloquent\Relations\BelongsTo<\App\Models\Empresa, $this>
     */
    public function empresa(): BelongsTo
    {
        return $this->belongsTo(Empresa::class);
    }

    /**
     * Relación: Venta ERP asociada (opcional).
     * @return \Illuminate\Database\Eloquent\Relations\BelongsTo<\App\Models\Venta, $this>
     */
    public function venta(): BelongsTo
    {
        return $this->belongsTo(Venta::class, 'venta_id');
    }

    /**
     * Relación: Tiene muchas líneas de detalle.
     * @return \Illuminate\Database\Eloquent\Relations\HasMany<\App\Models\FeLineaDetalle, $this>
     */
    public function lineasDetalle(): HasMany
    {
        return $this->hasMany(FeLineaDetalle::class, 'comprobante_id');
    }

    /**
     * Alias para lineasDetalle (compatibilidad).
     *
     * @return \Illuminate\Database\Eloquent\Relations\HasMany<\App\Models\FeLineaDetalle, $this>
     */
    public function lineas(): HasMany
    {
        return $this->lineasDetalle();
    }

    /**
     * Relación: Tiene muchos medios de pago.
     * @return \Illuminate\Database\Eloquent\Relations\HasMany<\App\Models\FeMedioPago, $this>
     */
    public function mediosPago(): HasMany
    {
        return $this->hasMany(FeMedioPago::class, 'comprobante_id');
    }

    /**
     * Relación: Tiene muchas referencias.
     * @return \Illuminate\Database\Eloquent\Relations\HasMany<\App\Models\FeInformacionReferencia, $this>
     */
    public function informacionReferencia(): HasMany
    {
        return $this->hasMany(FeInformacionReferencia::class, 'comprobante_id');
    }

    /**
     * Relación: Tiene muchos otros cargos.
     * @return \Illuminate\Database\Eloquent\Relations\HasMany<\App\Models\FeOtroCargo, $this>
     */
    public function otrosCargos(): HasMany
    {
        return $this->hasMany(FeOtroCargo::class, 'comprobante_id');
    }

    /**
     * Scope: Filtrar por estado.
     * @param \Illuminate\Database\Eloquent\Builder<static> $query
     * @return \Illuminate\Database\Eloquent\Builder<static>
     */
    public function scopeEstado(Builder $query, string $estado): Builder
    {
        return $query->where('estado', $estado);
    }

    /**
     * Scope: Comprobantes pendientes de envío.
     * @param \Illuminate\Database\Eloquent\Builder<static> $query
     * @return \Illuminate\Database\Eloquent\Builder<static>
     */
    public function scopePendientes(Builder $query): Builder
    {
        return $query->where('estado', 'pendiente');
    }

    /**
     * Scope: Comprobantes aceptados por Hacienda.
     * @param \Illuminate\Database\Eloquent\Builder<static> $query
     * @return \Illuminate\Database\Eloquent\Builder<static>
     */
    public function scopeAceptados(Builder $query): Builder
    {
        return $query->where('estado', 'aceptado');
    }

    /**
     * Scope: Comprobantes rechazados por Hacienda.
     * @param \Illuminate\Database\Eloquent\Builder<static> $query
     * @return \Illuminate\Database\Eloquent\Builder<static>
     */
    public function scopeRechazados(Builder $query): Builder
    {
        return $query->where('estado', 'rechazado');
    }

    /**
     * Scope: Filtrar por tipo de documento.
     * @param \Illuminate\Database\Eloquent\Builder<static> $query
     * @return \Illuminate\Database\Eloquent\Builder<static>
     */
    public function scopeTipoDocumento(Builder $query, string $tipo): Builder
    {
        return $query->where('tipo_documento', $tipo);
    }

    /**
     * Scope: Filtrar por rango de fechas.
     * @param \Illuminate\Database\Eloquent\Builder<static> $query
     * @return \Illuminate\Database\Eloquent\Builder<static>
     */
    public function scopeFechaEmisionEntre(Builder $query, mixed $fechaInicio, mixed $fechaFin): Builder
    {
        return $query->whereBetween('fecha_emision', [$fechaInicio, $fechaFin]);
    }

    /**
     * Accessor: Obtener el nombre del tipo de documento.
     */
    public function getTipoDocumentoNombreAttribute(): string
    {
        $tipos = config('hacienda.tipos_comprobante');
        return $tipos[$this->tipo_documento] ?? 'Desconocido';
    }

    /**
     * Accessor: Verificar si el comprobante fue aceptado.
     */
    public function getAceptadoAttribute(): bool
    {
        return $this->estado === 'aceptado';
    }

    /**
     * Accessor: Verificar si el comprobante fue rechazado.
     */
    public function getRechazadoAttribute(): bool
    {
        return $this->estado === 'rechazado';
    }

    /**
     * Accessor: Verificar si el comprobante está pendiente.
     */
    public function getPendienteAttribute(): bool
    {
        return $this->estado === 'pendiente';
    }
}
