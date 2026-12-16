<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use App\Traits\BelongsToTenant;
use App\Traits\HasCustomSoftDeletes;
/** @use HasFactory<\Database\Factories\ArchivoFactory> */
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Archivo extends Model
{
    /** @use HasFactory<\Database\Factories\ArchivoFactory> */
    use HasFactory;
    use BelongsToTenant;
    use HasCustomSoftDeletes;

    protected $table = 'archivos';

    public const CREATED_AT = 'creado_en';
    public const UPDATED_AT = 'actualizado_en';

    protected $fillable = [
        'usuario_id',
        'entidad_tipo',
        'entidad_id',
        'nombre_original',
        'nombre_almacenado',
        'ruta',
        'tipo_mime',
        'extension',
        'tamano_bytes',
        'categoria',
        'hash_sha256',
        'activo',
        'eliminado',
    ];

    protected $casts = [
        'tamano_bytes' => 'integer',
        'activo' => 'boolean',
        'eliminado' => 'boolean',
        'creado_en' => 'datetime',
        'actualizado_en' => 'datetime',
    ];

    /**
     * Relación polimórfica con la entidad (producto, cliente, venta, etc.)
     * @return \Illuminate\Database\Eloquent\Relations\MorphTo<\Illuminate\Database\Eloquent\Model, $this>
     */
    public function entidad(): \Illuminate\Database\Eloquent\Relations\MorphTo
    {
        return $this->morphTo(__FUNCTION__, 'entidad_tipo', 'entidad_id');
    }

    /**
     * Relación con la empresa propietaria
     * @return \Illuminate\Database\Eloquent\Relations\BelongsTo<\App\Models\Empresa, $this>
     */
    public function empresa(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(Empresa::class, 'empresa_id');
    }

    /**
     * Relación con el usuario que subió el archivo
     * @return \Illuminate\Database\Eloquent\Relations\BelongsTo<\App\Models\Usuario, $this>
     */
    public function usuario(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'usuario_id');
    }

    /**
     * Scope para archivos activos
     * @param \Illuminate\Database\Eloquent\Builder<static> $query
     * @return \Illuminate\Database\Eloquent\Builder<static>
     */
    public function scopeActivos(\Illuminate\Database\Eloquent\Builder $query): \Illuminate\Database\Eloquent\Builder
    {
        return $query->where('activo', true);
    }

    /**
     * Scope para archivos no eliminados
     * @param \Illuminate\Database\Eloquent\Builder<static> $query
     * @return \Illuminate\Database\Eloquent\Builder<static>
     */
    public function scopeNoEliminados(\Illuminate\Database\Eloquent\Builder $query): \Illuminate\Database\Eloquent\Builder
    {
        return $query->where('eliminado', false);
    }

    /**
     * Scope para filtrar por categoría
     * @param \Illuminate\Database\Eloquent\Builder<static> $query
     * @return \Illuminate\Database\Eloquent\Builder<static>
     */
    public function scopeCategoria(Builder $query, mixed $categoria): Builder
    {
        return $query->where('categoria', $categoria);
    }

    /**
     * Scope para filtrar por tipo de entidad
     * @param \Illuminate\Database\Eloquent\Builder<static> $query
     * @return \Illuminate\Database\Eloquent\Builder<static>
     */
    public function scopeEntidadTipo(Builder $query, mixed $tipo): Builder
    {
        return $query->where('entidad_tipo', $tipo);
    }

    /**
     * Obtener la URL completa del archivo
     */
    public function getUrlAttribute(): mixed
    {
        return storage_path('app/' . $this->ruta);
    }

    /**
     * Obtener el tamaño formateado
     */
    public function getTamanoFormateadoAttribute(): mixed
    {
        $bytes = $this->tamano_bytes;
        $units = ['B', 'KB', 'MB', 'GB', 'TB'];

        for ($i = 0; $bytes > 1024; $i++) {
            $bytes /= 1024;
        }

        return round($bytes, 2) . ' ' . $units[$i];
    }
}
