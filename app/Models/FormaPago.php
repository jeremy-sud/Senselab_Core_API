<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use App\Traits\HasCustomSoftDeletes;
use App\Traits\HasAuditFields;
use App\Traits\HasActiveScope;

class FormaPago extends Model
{
    /** @use HasFactory<\Database\Factories\FormaPagoFactory> */
    use HasFactory;
    use HasCustomSoftDeletes;
    use HasAuditFields;
    use HasActiveScope;
    protected $table = 'formas_pago';

    /**
     * Nombres personalizados de las marcas de tiempo.
     */
    public const CREATED_AT = 'creado_en';
    public const UPDATED_AT = 'actualizado_en';

    protected $fillable = [
        'codigo_dgt',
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
        'codigo_dgt' => 'required|string|max:10|unique:formas_pago,codigo_dgt',
        'nombre' => 'required|string|max:255|unique:formas_pago,nombre',
        'descripcion' => 'nullable|string',
        'activo' => 'boolean',
        'eliminado' => 'boolean',
    ];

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
    public function scopePorCodigo(Builder $query, mixed $codigo): Builder
    {
        return $query->where('codigo_dgt', $codigo);
    }

    // Relaciones de ejemplo: pagos que usaron esta forma (si existe tabla pagos)
    /**
     * @return \Illuminate\Database\Eloquent\Relations\HasMany<\App\Models\Pago, $this>
     */
    public function pagos(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(Pago::class, 'forma_pago_id');
    }

    protected static function boot(): void
    {
        parent::boot();

        static::saving(function ($model) {
            $model->nombre = $model->nombre ? trim(preg_replace('/\s+/', ' ', $model->nombre)) : $model->nombre;

            // Asegurar que el nombre sea único (mensajes claros antes de la excepción de BD)
            $exists = self::where('nombre', $model->nombre)
                ->where('id', '<>', $model->id ?? 0)
                ->exists();

            if ($exists) {
                throw new \Exception('Ya existe una forma de pago con ese nombre.');
            }
        });
    }
}
