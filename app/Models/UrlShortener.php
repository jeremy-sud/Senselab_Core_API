<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use App\Traits\BelongsToTenant;
use App\Traits\HasCustomSoftDeletes;
use App\Traits\HasAuditFields;
use App\Traits\HasActiveScope;

class UrlShortener extends Model
{
    /** @use HasFactory<\Database\Factories\UrlShortenerFactory> */
    use HasFactory;
    use BelongsToTenant;
    use HasCustomSoftDeletes;
    use HasAuditFields;
    use HasActiveScope;
    /**
     * Nombre de la tabla asociada al modelo.
     *
     * @var string
     */
    protected $table = 'url_shorter_db';

    /**
     * Nombre de la columna para created_at.
     *
     * @var string
     */
    public const CREATED_AT = 'creado_en';

    /**
     * Nombre de la columna para updated_at.
     *
     * @var string
     */
    public const UPDATED_AT = 'actualizado_en';

    /**
     * Los atributos que son asignables en masa.
     *
     * @var list<string>
     */
    protected $fillable = [
        'usuario_id',
        'url_original',
        'url_corta',
        'slug',
        'clicks',
        'descripcion',
        'expira_en',
        'activo',
        'eliminado',
    ];

    /**
     * Los atributos que deben ser casteados.
     *
     * @var array<string, string>
     */
    protected $casts = [
        'empresa_id' => 'integer',
        'usuario_id' => 'integer',
        'clicks' => 'integer',
        'expira_en' => 'datetime',
        'activo' => 'boolean',
        'eliminado' => 'boolean',
        'creado_en' => 'datetime',
        'actualizado_en' => 'datetime',
    ];

    /**
     * Relación con Empresa.
     *
     * @return \Illuminate\Database\Eloquent\Relations\BelongsTo<\App\Models\Empresa, $this>
     */
    public function empresa(): BelongsTo
    {
        return $this->belongsTo(Empresa::class, 'empresa_id');
    }

    /**
     * Relación con Usuario.
     *
     * @return \Illuminate\Database\Eloquent\Relations\BelongsTo<\App\Models\Usuario, $this>
     */
    public function usuario(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'usuario_id');
    }

    /**
     * Scope para filtrar solo URLs activas.
     *
     * @param \Illuminate\Database\Eloquent\Builder<static> $query
     * @return \Illuminate\Database\Eloquent\Builder<static>
     */
    public function scopeActivos(\Illuminate\Database\Eloquent\Builder $query): \Illuminate\Database\Eloquent\Builder
    {
        return $query->where('activo', true);
    }

    /**
     * Scope para filtrar URLs no eliminadas.
     *
     * @param \Illuminate\Database\Eloquent\Builder<static> $query
     * @return \Illuminate\Database\Eloquent\Builder<static>
     */
    public function scopeNoEliminados(\Illuminate\Database\Eloquent\Builder $query): \Illuminate\Database\Eloquent\Builder
    {
        return $query->where('eliminado', false);
    }

    /**
     * Scope para filtrar URLs no expiradas.
     *
     * @param \Illuminate\Database\Eloquent\Builder<static> $query
     * @return \Illuminate\Database\Eloquent\Builder<static>
     */
    public function scopeNoExpirados(\Illuminate\Database\Eloquent\Builder $query): \Illuminate\Database\Eloquent\Builder
    {
        return $query->where(function ($q) {
            $q->whereNull('expira_en')
              ->orWhere('expira_en', '>', now());
        });
    }

    /**
     * Incrementar contador de clicks.
     *
     * @return void
     */
    public function incrementClicks(): void
    {
        $this->increment('clicks');
    }

    /**
     * Verificar si la URL está expirada.
     *
     * @return bool
     */
    public function isExpired(): bool
    {
        if (!$this->expira_en) {
            return false;
        }

        return $this->expira_en->isPast();
    }

    /**
     * Verificar si la URL está disponible (activa, no eliminada, no expirada).
     *
     * @return bool
     */
    public function isAvailable(): bool
    {
        return (bool) $this->getAttribute('activo')
            && ! (bool) $this->getAttribute('eliminado')
            && ! $this->isExpired();
    }
}
