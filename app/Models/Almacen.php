<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use App\Traits\BelongsToTenant;
use App\Traits\HasCustomSoftDeletes;
use App\Traits\HasAuditFields;
use App\Traits\HasActiveScope;
/** @use HasFactory<\Database\Factories\AlmacenFactory> */
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Almacen extends Model
{
    /** @use HasFactory<\Database\Factories\AlmacenFactory> */
    use HasFactory;
    use BelongsToTenant;
    use HasCustomSoftDeletes;
    use HasAuditFields;
    use HasActiveScope;

    /**
     * Ubicaciones físicas donde se guarda el stock (bodegas, camiones, etc.).
     * Central para el control de stock.
     */
    protected $table = 'almacenes';

    /**
     * Nombre personalizado para los timestamps
     */
    public const CREATED_AT = 'creado_en';
    public const UPDATED_AT = 'actualizado_en';

    /**
     * Los atributos que son asignables masivamente.
     */
    protected $fillable = [
        'sucursal_id',
        'nombre',
        'codigo',
        'descripcion',
        'ubicacion',
        'responsable_id',
        'es_principal',
        'activo',
        'eliminado'
    ];

    /**
     * Los atributos que deben ser convertidos.
     */
    protected $casts = [
        'es_principal' => 'boolean',
        'activo' => 'boolean',
        'eliminado' => 'boolean',
        'creado_en' => 'datetime',
        'actualizado_en' => 'datetime'
    ];

    /**
     * Relación con la empresa propietaria del almacén.
     * @return \Illuminate\Database\Eloquent\Relations\BelongsTo<\App\Models\Empresa, $this>
     */
    public function empresa(): BelongsTo
    {
        return $this->belongsTo(Empresa::class, 'empresa_id')
                    ->withoutGlobalScopes();
    }

    /**
     * Relación con la sucursal a la que pertenece el almacén.
     * @return \Illuminate\Database\Eloquent\Relations\BelongsTo<\App\Models\Sucursal, $this>
     */
    public function sucursal(): BelongsTo
    {
        return $this->belongsTo(Sucursal::class, 'sucursal_id')
                    ->withDefault(); // Permite que sea NULL
    }

    /**
     * Relación con el empleado responsable del almacén.
     * @return \Illuminate\Database\Eloquent\Relations\BelongsTo<\App\Models\Empleado, $this>
     */
    public function responsable(): BelongsTo
    {
        return $this->belongsTo(Empleado::class, 'responsable_id')
                    ->withDefault(); // Permite que sea NULL
    }

    /**
     * Relación con las entradas de inventario.
     * @return \Illuminate\Database\Eloquent\Relations\HasMany<\App\Models\EntradaInventario, $this>
     */
    public function entradasInventario(): HasMany
    {
        return $this->hasMany(EntradaInventario::class, 'almacen_id');
    }

    /**
     * Relación con las salidas de inventario.
     * @return \Illuminate\Database\Eloquent\Relations\HasMany<\App\Models\SalidaInventario, $this>
     */
    public function salidasInventario(): HasMany
    {
        return $this->hasMany(SalidaInventario::class, 'almacen_id');
    }

    /**
     * Relación con los inventarios de productos.
     * @return \Illuminate\Database\Eloquent\Relations\HasMany<\App\Models\InventarioProducto, $this>
     */
    public function inventariosProductos(): HasMany
    {
        return $this->hasMany(InventarioProducto::class, 'almacen_id');
    }

    /**
     * Scope para filtrar almacenes activos.
     * @param \Illuminate\Database\Eloquent\Builder<static> $query
     * @return \Illuminate\Database\Eloquent\Builder<static>
     */
    public function scopeActivos(\Illuminate\Database\Eloquent\Builder $query): \Illuminate\Database\Eloquent\Builder
    {
        return $query->where('activo', true)
                    ->where('eliminado', false);
    }

    /**
     * Scope para filtrar por sucursal.
     * @param \Illuminate\Database\Eloquent\Builder<static> $query
     * @return \Illuminate\Database\Eloquent\Builder<static>
     */
    public function scopeDeSucursal(Builder $query, mixed $sucursalId): Builder
    {
        return $query->where('sucursal_id', $sucursalId);
    }

    /**
     * Obtiene el stock actual de un producto en este almacén desde inventario_productos.
     */
    public function getStockProducto(mixed $productoId): float
    {
        $inventario = $this->inventariosProductos()
            ->where('producto_id', $productoId)
            ->first();

        return $inventario ? (float) $inventario->stock_actual : 0.0;
    }
}
