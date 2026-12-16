<?php

declare(strict_types=1);

namespace App\Models;

use App\Traits\BelongsToTenant;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AsientoBloqueoTemporal extends Model
{
    /** @use HasFactory<\Database\Factories\AsientoBloqueoTemporalFactory> */
    use HasFactory;
    use BelongsToTenant;

    public const CREATED_AT = 'creado_en';
    public const UPDATED_AT = 'actualizado_en';

    protected $table = 'asientos_bloqueos_temporales';

    protected $fillable = [
        'horario_ruta_id',
        'asiento_numero',
        'bus_asiento_id',
        'parada_origen_id',
        'parada_destino_id',
        'token_bloqueo',
        'pasarela_referencia',
        'metodo_pago',
        'monto_pago',
        'datos_transaccion',
        'session_id',
        'usuario_id',
        'cliente_id',
        'ip_address',
        'estado',
        'bloqueado_en',
        'expira_en',
    ];

    protected $casts = [
        'monto_pago' => 'decimal:2',
        'datos_transaccion' => 'array',
        'bloqueado_en' => 'datetime',
        'expira_en' => 'datetime',
        'creado_en' => 'datetime',
        'actualizado_en' => 'datetime',
    ];

    /**
     * @return \Illuminate\Database\Eloquent\Relations\BelongsTo<\App\Models\HorarioRuta, $this>
     */
    public function horarioRuta(): BelongsTo
    {
        return $this->belongsTo(HorarioRuta::class, 'horario_ruta_id');
    }

    /**
     * @return \Illuminate\Database\Eloquent\Relations\BelongsTo<\App\Models\BusAsiento, $this>
     */
    public function busAsiento(): BelongsTo
    {
        return $this->belongsTo(BusAsiento::class, 'bus_asiento_id');
    }

    /**
     * @return \Illuminate\Database\Eloquent\Relations\BelongsTo<\App\Models\RutaParada, $this>
     */
    public function paradaOrigen(): BelongsTo
    {
        return $this->belongsTo(RutaParada::class, 'parada_origen_id');
    }

    /**
     * @return \Illuminate\Database\Eloquent\Relations\BelongsTo<\App\Models\RutaParada, $this>
     */
    public function paradaDestino(): BelongsTo
    {
        return $this->belongsTo(RutaParada::class, 'parada_destino_id');
    }

    /**
     * @return \Illuminate\Database\Eloquent\Relations\BelongsTo<\App\Models\Usuario, $this>
     */
    public function usuario(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'usuario_id');
    }

    /**
     * @return \Illuminate\Database\Eloquent\Relations\BelongsTo<\App\Models\Cliente, $this>
     */
    public function cliente(): BelongsTo
    {
        return $this->belongsTo(Cliente::class, 'cliente_id');
    }

    /**
     * @param \Illuminate\Database\Eloquent\Builder<static> $query
     * @return \Illuminate\Database\Eloquent\Builder<static>
     */
    public function scopeActivos(Builder $query): Builder
    {
        return $query->where('estado', 'bloqueado')
            ->where('expira_en', '>', now());
    }

    public function isActivo(): bool
    {
        return $this->estado === 'bloqueado' && $this->expira_en->isFuture();
    }
}
