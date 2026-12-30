<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use App\Traits\BelongsToTenant;
use App\Traits\HasCustomSoftDeletes;
/** @use HasFactory<\Database\Factories\ComprobanteRecibidoElectronicoFactory> */
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ComprobanteRecibidoElectronico extends Model
{
    /** @use HasFactory<\Database\Factories\ComprobanteRecibidoElectronicoFactory> */
    use HasFactory;
    use BelongsToTenant;
    use HasCustomSoftDeletes;

    /**
     * La tabla asociada al modelo.
     */
    protected $table = 'comprobantes_recibidos_electronicos';

    /**
     * Nombre personalizado para los timestamps
     */
    public const CREATED_AT = 'creado_en';
    public const UPDATED_AT = 'actualizado_en';

    /**
     * Estados de confirmación del usuario.
     */
    public const ESTADO_PENDIENTE = 0;
    public const ESTADO_ACEPTADO = 1;
    public const ESTADO_RECHAZADO = 2;
    public const ESTADO_ACEPTADO_PARCIAL = 3;

    /**
     * Tipos de documentos según DGT.
     */
    public const TIPO_FACTURA_ELECTRONICA = '01';
    public const TIPO_NOTA_DEBITO = '02';
    public const TIPO_NOTA_CREDITO = '03';
    public const TIPO_TIQUETE_ELECTRONICO = '04';
    public const TIPO_FACTURA_COMPRA = '08';
    public const TIPO_FACTURA_EXPORTACION = '09';

    /**
     * Los atributos que son asignables masivamente.
     */
    protected $fillable = [
        'proveedor_id',
        'entrada_inventario_id',
        'clave_numerica',
        'consecutivo',
        'fecha_emision',
        'fecha_limite_aceptacion',
        'tipo_documento',
        'numero_cedula_emisor',
        'nombre_emisor',
        'monto_total',
        'monto_impuesto',
        'monto_impuesto_acreditable',
        'monto_total_gasto_aplicable',
        'moneda',
        'tipo_cambio',
        'condicion_impuesto',
        'xml_original',
        'xml_mensaje_receptor',
        'xml_mensaje_receptor_firmado',
        'xml_respuesta_hacienda',
        'estado_validacion',
        'estado_hacienda',
        'fecha_respuesta_hacienda',
        'mensaje_hacienda',
        'tipo_mensaje_receptor',
        'consecutivo_receptor',
        'codigo_actividad_receptor',
        'detalle_mensaje',
        'contabilizado',
        'confirmado_usuario',
        'fecha_confirmacion_usuario',
        'usuario_confirmacion_id',
        'activo',
        'eliminado',
    ];

    /**
     * Los atributos que deben ser convertidos.
     */
    protected $casts = [
        'fecha_emision' => 'date',
        'fecha_limite_aceptacion' => 'date',
        'monto_total' => 'decimal:2',
        'monto_impuesto' => 'decimal:2',
        'monto_impuesto_acreditable' => 'decimal:2',
        'monto_total_gasto_aplicable' => 'decimal:2',
        'tipo_cambio' => 'decimal:5',
        'contabilizado' => 'boolean',
        'confirmado_usuario' => 'integer',
        'fecha_confirmacion_usuario' => 'datetime',
        'fecha_respuesta_hacienda' => 'datetime',
        'activo' => 'boolean',
        'eliminado' => 'boolean',
        'creado_en' => 'datetime',
        'actualizado_en' => 'datetime',
    ];

    /**
     * Relación con la empresa.
     * @return \Illuminate\Database\Eloquent\Relations\BelongsTo<\App\Models\Empresa, $this>
     */
    public function empresa(): BelongsTo
    {
        return $this->belongsTo(Empresa::class, 'empresa_id')
                    ->withoutGlobalScopes();
    }

    /**
     * Relación con el proveedor.
     * @return \Illuminate\Database\Eloquent\Relations\BelongsTo<\App\Models\Proveedor, $this>
     */
    public function proveedor(): BelongsTo
    {
        return $this->belongsTo(Proveedor::class);
    }

    /**
     * Relación con la entrada de inventario asociada (opcional).
     * @return \Illuminate\Database\Eloquent\Relations\BelongsTo<\App\Models\EntradaInventario, $this>
     */
    public function entradaInventario(): BelongsTo
    {
        return $this->belongsTo(EntradaInventario::class, 'entrada_inventario_id');
    }

    /**
     * Relación con el usuario que realizó la confirmación (opcional).
     * @return \Illuminate\Database\Eloquent\Relations\BelongsTo<\App\Models\Usuario, $this>
     */
    public function usuarioConfirmacion(): BelongsTo
    {
        return $this->belongsTo(\App\Models\Usuario::class, 'usuario_confirmacion_id');
    }

    /**
     * Scope para obtener comprobantes activos.
     * @param \Illuminate\Database\Eloquent\Builder<static> $query
     * @return \Illuminate\Database\Eloquent\Builder<static>
     */
    public function scopeActivos(\Illuminate\Database\Eloquent\Builder $query): \Illuminate\Database\Eloquent\Builder
    {
        return $query->where('activo', true)
                    ->where('eliminado', false);
    }

    /**
     * Scope para filtrar por estado de validación.
     * @param \Illuminate\Database\Eloquent\Builder<static> $query
     * @return \Illuminate\Database\Eloquent\Builder<static>
     */
    public function scopePorEstadoValidacion(Builder $query, mixed $estado): Builder
    {
        return $query->where('estado_validacion', $estado);
    }

    /**
     * Scope para filtrar por contabilizado.
     * @param \Illuminate\Database\Eloquent\Builder<static> $query
     * @return \Illuminate\Database\Eloquent\Builder<static>
     */
    public function scopeContabilizados(Builder $query, mixed $contabilizado = true): Builder
    {
        return $query->where('contabilizado', $contabilizado);
    }

    /**
     * Scope para filtrar por mensaje de hacienda.
     * @param \Illuminate\Database\Eloquent\Builder<static> $query
     * @return \Illuminate\Database\Eloquent\Builder<static>
     */
    public function scopePorMensajeHacienda(Builder $query, mixed $mensaje): Builder
    {
        return $query->where('mensaje_hacienda', $mensaje);
    }

    /**
     * Scope para filtrar por tipo de documento.
     * @param \Illuminate\Database\Eloquent\Builder<static> $query
     * @return \Illuminate\Database\Eloquent\Builder<static>
     */
    public function scopePorTipoDocumento(Builder $query, mixed $tipo): Builder
    {
        return $query->where('tipo_documento', $tipo);
    }

    /**
     * Scope para filtrar por rango de fechas de emisión.
     * @param \Illuminate\Database\Eloquent\Builder<static> $query
     * @return \Illuminate\Database\Eloquent\Builder<static>
     */
    public function scopePorFechaEmision(Builder $query, mixed $start, mixed $end): Builder
    {
        return $query->whereBetween('fecha_emision', [$start, $end]);
    }

    /**
     * Scope para buscar por clave numérica.
     * @param \Illuminate\Database\Eloquent\Builder<static> $query
     * @return \Illuminate\Database\Eloquent\Builder<static>
     */
    public function scopePorClaveNumerica(Builder $query, mixed $clave): Builder
    {
        return $query->where('clave_numerica', 'LIKE', "%{$clave}%");
    }

    /**
     * Determina si el comprobante está contabilizado.
     */
    public function estaContabilizado(): bool
    {
        return (bool) $this->contabilizado;
    }

    /**
     * Determina si fue aceptado por Hacienda.
     */
    public function estaAceptado(): bool
    {
        return $this->mensaje_hacienda === 'Aceptado';
    }

    /**
     * Determina si fue rechazado por Hacienda.
     */
    public function estaRechazado(): bool
    {
        return $this->mensaje_hacienda === 'Rechazado';
    }

    /**
     * Obtiene la descripción del tipo de documento.
     */
    public function getTipoDocumentoDescripcionAttribute(): string
    {
        return match($this->tipo_documento) {
            self::TIPO_FACTURA_ELECTRONICA => 'Factura Electrónica',
            self::TIPO_NOTA_DEBITO => 'Nota de Débito',
            self::TIPO_NOTA_CREDITO => 'Nota de Crédito',
            self::TIPO_TIQUETE_ELECTRONICO => 'Tiquete Electrónico',
            self::TIPO_FACTURA_COMPRA => 'Factura de Compra',
            self::TIPO_FACTURA_EXPORTACION => 'Factura de Exportación',
            default => 'Desconocido'
        };
    }
}
