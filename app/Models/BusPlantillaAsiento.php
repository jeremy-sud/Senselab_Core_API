<?php

declare(strict_types=1);

namespace App\Models;

use App\Traits\BelongsToTenant;
use App\Traits\HasCustomSoftDeletes;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class BusPlantillaAsiento extends Model
{
    /** @use HasFactory<\Database\Factories\BusPlantillaAsientoFactory> */
    use HasFactory;
    use BelongsToTenant;
    use HasCustomSoftDeletes;

    public const CREATED_AT = 'creado_en';
    public const UPDATED_AT = 'actualizado_en';

    protected $table = 'bus_plantillas_asientos';

    protected $fillable = [
        'nombre',
        'descripcion',
        'pisos',
        'total_asientos',
        'filas_piso_1',
        'columnas_piso_1',
        'filas_piso_2',
        'columnas_piso_2',
        'activo',
    ];

    protected $casts = [
        'pisos' => 'integer',
        'total_asientos' => 'integer',
        'filas_piso_1' => 'integer',
        'columnas_piso_1' => 'integer',
        'filas_piso_2' => 'integer',
        'columnas_piso_2' => 'integer',
        'activo' => 'boolean',
        'eliminado' => 'boolean',
        'creado_en' => 'datetime',
        'actualizado_en' => 'datetime',
    ];

    /**
     * @return \Illuminate\Database\Eloquent\Relations\HasMany<\App\Models\BusAsiento, $this>
     */
    public function asientos(): HasMany
    {
        return $this->hasMany(BusAsiento::class, 'plantilla_id');
    }

    /**
     * @return \Illuminate\Database\Eloquent\Relations\HasMany<\App\Models\BusUnidad, $this>
     */
    public function buses(): HasMany
    {
        return $this->hasMany(BusUnidad::class, 'plantilla_id');
    }
}
