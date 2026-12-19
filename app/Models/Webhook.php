<?php

declare(strict_types=1);

namespace App\Models;

use App\Traits\BelongsToTenant;
use App\Traits\HasCustomSoftDeletes;
use App\Traits\HasActiveScope;
/** @use HasFactory<\Database\Factories\WebhookFactory> */
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Webhook extends Model
{
    /** @use HasFactory<\Database\Factories\WebhookFactory> */
    use HasFactory;
    use BelongsToTenant;
    use HasCustomSoftDeletes;
    use HasActiveScope;

    protected $table = 'webhooks';

    public const CREATED_AT = 'creado_en';
    public const UPDATED_AT = 'actualizado_en';

    /** Eventos disponibles para suscripción */
    public const EVENTOS_DISPONIBLES = [
        'venta.creada',
        'factura.emitida',
        'pago.recibido',
        'inventario.bajo',
        'cliente.creado',
    ];

    protected $fillable = [
        'nombre',
        'url',
        'eventos',
        'secret',
        'descripcion',
        'timeout_segundos',
        'max_reintentos',
        'activo',
    ];

    /**
     * @var array<string, string>
     */
    protected $casts = [
        'secret' => 'encrypted',
        'eventos' => 'array',
        'timeout_segundos' => 'integer',
        'max_reintentos' => 'integer',
        'activo' => 'boolean',
        'eliminado' => 'boolean',
        'creado_en' => 'datetime',
        'actualizado_en' => 'datetime',
    ];

    protected $hidden = [
        'secret',
    ];

    /**
     * @return \Illuminate\Database\Eloquent\Relations\BelongsTo<\App\Models\Empresa, $this>
     */
    public function empresa(): BelongsTo
    {
        return $this->belongsTo(Empresa::class, 'empresa_id')
                    ->withoutGlobalScopes();
    }

    /**
     * @return \Illuminate\Database\Eloquent\Relations\HasMany<\App\Models\WebhookLog, $this>
     */
    public function logs(): HasMany
    {
        return $this->hasMany(WebhookLog::class, 'webhook_id');
    }

    /**
     * Verifica si el webhook está suscrito a un evento específico.
     *
     * @param string $evento
     * @return bool
     */
    public function escuchaEvento(string $evento): bool
    {
        return in_array($evento, $this->eventos ?? [], true);
    }
}
