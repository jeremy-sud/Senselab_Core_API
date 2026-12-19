<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
/** @use HasFactory<\Database\Factories\ModeloBusFactory> */
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ModeloBus extends Model
{
    /** @use HasFactory<\Database\Factories\ModeloBusFactory> */
    use HasFactory;

    /**
     * La tabla asociada al modelo.
     */
    protected $table = 'modelos_buses';

    public const CREATED_AT = 'creado_en';
    public const UPDATED_AT = 'actualizado_en';

    protected $casts = [
        'creado_en' => 'datetime',
        'actualizado_en' => 'datetime',
    ];

    /**
     * Los atributos que son asignables masivamente.
     */
    protected $fillable = [
        'nombre'
    ];

    /**
     * Relación con las unidades de este modelo (Alias para 'unidades' usado en controlador).
     * @return \Illuminate\Database\Eloquent\Relations\HasMany<\App\Models\BusUnidad, $this>
     */
    public function busesUnidades(): HasMany
    {
        return $this->hasMany(BusUnidad::class, 'modelo_id');
    }

    /**
     * Scope para buscar por nombre.
     * @param \Illuminate\Database\Eloquent\Builder<static> $query
     * @return \Illuminate\Database\Eloquent\Builder<static>
     */
    public function scopePorNombre(Builder $query, mixed $nombre): Builder
    {
        return $query->where('nombre', 'LIKE', "%{$nombre}%");
    }
}
