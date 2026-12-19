<?php

declare(strict_types=1);

namespace App\Models;

use App\Traits\BelongsToTenant;
use App\Traits\HasCustomSoftDeletes;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TiqueteDetalle extends Model
{
    /** @use HasFactory<\Database\Factories\TiqueteDetalleFactory> */
    use HasFactory;
    use BelongsToTenant;
    use HasCustomSoftDeletes;

    /**
     * Estados terminales o sustituidos que liberan el asiento para reventa (FASE 56 — DOM-13).
     *
     * @var list<string>
     */
    public const array ESTADOS_ASIENTO_LIBERADO = ['Cancelado', 'Cambiado', 'Reembolsado'];

    /**
     * Tabla asociada al modelo.
     *
     * @var string
     */
    protected $table = 'tiquetes_detalle';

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
        'detalle_venta_id',
        'horario_ruta_id',
        'parada_origen_id',
        'parada_destino_id',
        'asiento_numero',
        'codigo_boleto',
        'pasarela_referencia',
        'nombre_pasajero',
        'identificacion_pasajero',
        'precio_final_tiquete',
        'tipo_tarifa',
        'estado',
        'estado_pago',
        'bloqueo_temporal_id',
        'cambiado_a_tiquete_id',
        'motivo_cambio',
        'diferencia_tarifa_cambio',
        'activo',
        'eliminado',
    ];

    /**
     * Atributos que deben ser convertidos a tipos nativos.
     *
     * @var array<string, string>
     */
    protected $casts = [
        'precio_final_tiquete' => 'decimal:2',
        'diferencia_tarifa_cambio' => 'decimal:2',
        'activo' => 'boolean',
        'eliminado' => 'boolean',
        'creado_en' => 'datetime',
        'actualizado_en' => 'datetime',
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
    public const CREATED_AT = 'creado_en';
    public const UPDATED_AT = 'actualizado_en';

    /**
     * Relación con el modelo Empresa (Multi-Tenancy).
     * @return \Illuminate\Database\Eloquent\Relations\BelongsTo<\App\Models\Empresa, $this>
     */
    public function empresa(): BelongsTo
    {
        return $this->belongsTo(Empresa::class, 'empresa_id');
    }

    /**
     * Relación con el modelo DetalleVenta.
     * @return \Illuminate\Database\Eloquent\Relations\BelongsTo<\App\Models\DetalleVenta, $this>
     */
    public function detalleVenta(): BelongsTo
    {
        return $this->belongsTo(DetalleVenta::class, 'detalle_venta_id');
    }

    /**
     * Relación con el modelo HorarioRuta.
     * @return \Illuminate\Database\Eloquent\Relations\BelongsTo<\App\Models\HorarioRuta, $this>
     */
    public function horarioRuta(): BelongsTo
    {
        return $this->belongsTo(HorarioRuta::class, 'horario_ruta_id');
    }

    /**
     * Relación con la parada de origen (embarque).
     * @return \Illuminate\Database\Eloquent\Relations\BelongsTo<\App\Models\RutaParada, $this>
     */
    public function paradaOrigen(): BelongsTo
    {
        return $this->belongsTo(RutaParada::class, 'parada_origen_id');
    }

    /**
     * Relación con la parada de destino (desembarque).
     * @return \Illuminate\Database\Eloquent\Relations\BelongsTo<\App\Models\RutaParada, $this>
     */
    public function paradaDestino(): BelongsTo
    {
        return $this->belongsTo(RutaParada::class, 'parada_destino_id');
    }

    /**
     * Relación con el bloqueo temporal que reservó este boleto.
     * @return \Illuminate\Database\Eloquent\Relations\BelongsTo<\App\Models\AsientoBloqueoTemporal, $this>
     */
    public function bloqueoTemporal(): BelongsTo
    {
        return $this->belongsTo(AsientoBloqueoTemporal::class, 'bloqueo_temporal_id');
    }

    /**
     * Relación con el nuevo tiquete emitido en caso de cambio de viaje.
     * @return \Illuminate\Database\Eloquent\Relations\BelongsTo<\App\Models\TiqueteDetalle, $this>
     */
    public function tiqueteReemplazo(): BelongsTo
    {
        return $this->belongsTo(TiqueteDetalle::class, 'cambiado_a_tiquete_id');
    }

    /**
     * Scope para filtrar solo los registros activos.
     * @param \Illuminate\Database\Eloquent\Builder<static> $query
     * @return \Illuminate\Database\Eloquent\Builder<static>
     */
    public function scopeActivos(Builder $query): Builder
    {
        return $query->where('activo', true);
    }

    /**
     * Scope para filtrar solo los registros no eliminados.
     * @param \Illuminate\Database\Eloquent\Builder<static> $query
     * @return \Illuminate\Database\Eloquent\Builder<static>
     */
    public function scopeNoEliminados(Builder $query): Builder
    {
        return $query->where('eliminado', false);
    }
}
