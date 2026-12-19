<?php

declare(strict_types=1);

namespace App\Models;

use App\Traits\BelongsToTenant;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Modelo para Tokens OAuth 2.0 de Hacienda (aislado por tenant y cifrado en reposo)
 *
 * Gestiona los tokens de autenticación con el API de Hacienda por empresa y ambiente.
 */
class FeOAuthToken extends Model
{
    /** @use HasFactory<\Database\Factories\FeOAuthTokenFactory> */
    use HasFactory;
    use BelongsToTenant;

    /**
     * Margen en segundos antes de expiración para refrescar token (Hacienda emite tokens de 300s)
     */
    public const REFRESH_MARGIN_SECONDS = 45;

    /**
     * Nombre de la tabla en la base de datos.
     */
    protected $table = 'fe_oauth_tokens';

    /**
     * Atributos asignables en masa (empresa_id excluido por Regla 1 / BelongsToTenant).
     */
    protected $fillable = [
        'ambiente',
        'access_token',
        'token_type',
        'expires_in',
        'expires_at',
        'refresh_token',
        'scope',
        'activo',
        'uso_contador',
        'ultimo_uso',
        'metadata',
    ];

    /**
     * Atributos que deben ser casteados a tipos nativos (tokens cifrados en reposo con AES-256).
     */
    protected $casts = [
        'access_token' => 'encrypted',
        'refresh_token' => 'encrypted',
        'expires_in' => 'integer',
        'expires_at' => 'datetime',
        'activo' => 'boolean',
        'uso_contador' => 'integer',
        'ultimo_uso' => 'datetime',
        'metadata' => 'array',
    ];

    /**
     * Atributos ocultos para serialización.
     */
    protected $hidden = [
        'access_token',
        'refresh_token',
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
     * Scope: Tokens activos.
     *
     * @param Builder<self> $query
     * @return Builder<self>
     */
    public function scopeActivos(Builder $query): Builder
    {
        return $query->where('activo', true);
    }

    /**
     * Scope: Tokens no expirados.
     *
     * @param Builder<self> $query
     * @return Builder<self>
     */
    public function scopeValidos(Builder $query): Builder
    {
        return $query->where('expires_at', '>', Carbon::now());
    }

    /**
     * Scope: Filtrar por ambiente.
     *
     * @param Builder<self> $query
     * @return Builder<self>
     */
    public function scopeAmbiente(Builder $query, string $ambiente): Builder
    {
        return $query->where('ambiente', $ambiente);
    }

    /**
     * Scope: Ordenar para obtener el token válido más reciente de un ambiente (retorna Builder encadenable).
     *
     * @param Builder<self> $query
     * @return Builder<self>
     */
    public function scopeUltimoValido(Builder $query, string $ambiente): Builder
    {
        return $query->ambiente($ambiente)
            ->activos()
            ->validos()
            ->orderByDesc('created_at')
            ->orderByDesc('id');
    }

    /**
     * Accessor: Verificar si el token está próximo a expirar (<= 45 segundos).
     *
     * Nota: Los access_token de Hacienda CR tienen un TTL de 300s (5 min); usar
     * diffInMinutes <= 5 causaba una tormenta de refresh OAuth en cada request.
     */
    public function getProximoExpirarAttribute(): bool
    {
        if ($this->getAttribute('expires_at') === null) {
            return true;
        }

        $secondsRemaining = (int) Carbon::now()->diffInSeconds($this->expires_at, false);

        return $secondsRemaining <= self::REFRESH_MARGIN_SECONDS;
    }

    /**
     * Accessor: Verificar si el token está expirado.
     */
    public function getExpiradoAttribute(): bool
    {
        if ($this->getAttribute('expires_at') === null) {
            return true;
        }

        return Carbon::now()->greaterThanOrEqualTo($this->expires_at);
    }

    /**
     * Accessor: Verificar si el token es válido (activo y no expirado).
     */
    public function getValidoAttribute(): bool
    {
        return $this->activo && !$this->expirado;
    }

    /**
     * Accessor: Segundos restantes hasta expiración.
     */
    public function getSegundosRestantesAttribute(): int
    {
        if ($this->getAttribute('expires_at') === null) {
            return 0;
        }

        $diff = (int) Carbon::now()->diffInSeconds($this->expires_at, false);

        return max(0, $diff);
    }

    /**
     * Incrementar el contador de uso.
     */
    public function incrementarUso(): void
    {
        $this->increment('uso_contador');
        $this->update(['ultimo_uso' => Carbon::now()]);
    }
}
