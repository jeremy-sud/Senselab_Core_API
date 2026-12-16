<?php

declare(strict_types=1);

namespace App\Models;

use App\Traits\BelongsToTenant;
use App\Traits\HasCustomSoftDeletes;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BusAsiento extends Model
{
    /** @use HasFactory<\Database\Factories\BusAsientoFactory> */
    use HasFactory;
    use BelongsToTenant;
    use HasCustomSoftDeletes;

    public const CREATED_AT = 'creado_en';
    public const UPDATED_AT = 'actualizado_en';

    protected $table = 'bus_asientos';

    protected $fillable = [
        'plantilla_id',
        'bus_id',
        'piso',
        'fila',
        'columna',
        'tipo_elemento',
        'numero_asiento',
        'clase',
        'ubicacion',
        'es_asiento',
        'activo',
    ];

    protected $casts = [
        'piso' => 'integer',
        'fila' => 'integer',
        'columna' => 'integer',
        'es_asiento' => 'boolean',
        'activo' => 'boolean',
        'eliminado' => 'boolean',
        'creado_en' => 'datetime',
        'actualizado_en' => 'datetime',
    ];

    /**
     * @return \Illuminate\Database\Eloquent\Relations\BelongsTo<\App\Models\BusPlantillaAsiento, $this>
     */
    public function plantilla(): BelongsTo
    {
        return $this->belongsTo(BusPlantillaAsiento::class, 'plantilla_id');
    }

    /**
     * @return \Illuminate\Database\Eloquent\Relations\BelongsTo<\App\Models\BusUnidad, $this>
     */
    public function bus(): BelongsTo
    {
        return $this->belongsTo(BusUnidad::class, 'bus_id');
    }
}
