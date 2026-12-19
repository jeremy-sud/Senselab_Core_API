<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use App\Traits\HasCustomSoftDeletes;
use App\Traits\HasAuditFields;
use App\Traits\HasActiveScope;

class Marca extends Model
{
    /** @use HasFactory<\Database\Factories\MarcaFactory> */
    use HasFactory;
    use HasCustomSoftDeletes;
    use HasAuditFields;
    use HasActiveScope;
    protected $table = 'marcas';

    public const CREATED_AT = 'creado_en';
    public const UPDATED_AT = 'actualizado_en';

    protected $fillable = [
        'nombre',
        'descripcion',
        'activo',
        'eliminado',
    ];

    protected $casts = [
        'activo' => 'boolean',
        'eliminado' => 'boolean',
        'creado_en' => 'datetime',
        'actualizado_en' => 'datetime',
    ];

    protected $hidden = [
        'eliminado',
    ];

    /**


     * @var array<string, mixed>


     */

    public static $rules = [
        'nombre' => 'required|string|max:100|unique:marcas,nombre',
        'descripcion' => 'nullable|string',
        'activo' => 'boolean',
        'eliminado' => 'boolean',
    ];

    // Relaciones
    /**
     * @return \Illuminate\Database\Eloquent\Relations\HasMany<\App\Models\Producto, $this>
     */
    public function productos(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(Producto::class, 'marca_id');
    }

    // Scopes
    /**
     * @param \Illuminate\Database\Eloquent\Builder<static> $query
     * @return \Illuminate\Database\Eloquent\Builder<static>
     */
    public function scopeActivas(\Illuminate\Database\Eloquent\Builder $query): \Illuminate\Database\Eloquent\Builder
    {
        return $query->where('activo', true)->where('eliminado', false);
    }

    /**
     * @param \Illuminate\Database\Eloquent\Builder<static> $query
     * @return \Illuminate\Database\Eloquent\Builder<static>
     */
    public function scopePorNombre(Builder $query, mixed $nombre): Builder
    {
        return $query->where('nombre', 'like', "%{$nombre}%");
    }

    protected static function boot(): void
    {
        parent::boot();

        static::saving(function ($model) {
            $model->nombre = $model->nombre ? trim(preg_replace('/\s+/', ' ', $model->nombre)) : $model->nombre;

            // Validar unicidad antes de que la BD arroje excepción
            $exists = self::where('nombre', $model->nombre)
                ->where('id', '<>', $model->id ?? 0)
                ->exists();

            if ($exists) {
                throw new \Exception('Ya existe una marca con ese nombre.');
            }
        });
    }
}
