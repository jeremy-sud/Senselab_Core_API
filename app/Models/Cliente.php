<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use App\Traits\BelongsToTenant;
use App\Traits\HasCustomSoftDeletes;
use App\Traits\HasAuditFields;
use App\Traits\HasActiveScope;
/** @use HasFactory<\Database\Factories\ClienteFactory> */
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Cliente extends Model
{
    /** @use HasFactory<\Database\Factories\ClienteFactory> */
    use HasFactory;
    use BelongsToTenant;
    use HasCustomSoftDeletes;
    use HasAuditFields;
    use HasActiveScope;

    /**
     * La tabla asociada al modelo.
     */
    protected $table = 'clientes';

    /**
     * Nombre personalizado para los timestamps
     */
    public const CREATED_AT = 'creado_en';
    public const UPDATED_AT = 'actualizado_en';

    /**
     * Tipos de identificación DGT.
     */
    public const TIPO_DGT = [
        '01' => 'Cédula física',
        '02' => 'Cédula jurídica',
        '03' => 'DIMEX',
        '04' => 'NITE',
        '05' => 'Extranjero',
        '06' => 'Identificación específica sin país',
        '07' => 'Pasaporte'
    ];

    /**
     * Los atributos que son asignables masivamente.
     */
    protected $fillable = [
        'tipo_identificacion',
        'numero_identificacion',
        'nombre',
        'apellidos',
        'nombre_comercial',
        'email',
        'telefono',
        'direccion',
        'provincia',
        'canton',
        'distrito',
        'limite_credito',
        'plazo_credito_dias',
        'activo',
        'eliminado'
    ];

    /**
     * Los atributos que deben ser convertidos.
     */
    protected $casts = [
        'limite_credito' => 'decimal:2',
        'plazo_credito_dias' => 'integer',
        'activo' => 'boolean',
        'eliminado' => 'boolean',
        'creado_en' => 'datetime',
        'actualizado_en' => 'datetime'
    ];

    /**
     * Relación con la empresa.
     * @return \Illuminate\Database\Eloquent\Relations\BelongsTo<\App\Models\Empresa, $this>
     */
    public function empresa(): BelongsTo
    {
        return $this->belongsTo(Empresa::class, 'empresa_id')
                    ->withoutGlobalScopes();
    }

    /**
     * Relación con las ventas.
     * @return \Illuminate\Database\Eloquent\Relations\HasMany<\App\Models\Venta, $this>
     */
    public function ventas(): HasMany
    {
        return $this->hasMany(Venta::class);
    }

    /**
     * Relación con cuentas por cobrar.
     * @return \Illuminate\Database\Eloquent\Relations\HasMany<\App\Models\CuentaPorCobrar, $this>
     */
    public function cuentasPorCobrar(): HasMany
    {
        return $this->hasMany(CuentaPorCobrar::class, 'cliente_id');
    }

    /**
     * Relación con salidas de inventario.
     * @return \Illuminate\Database\Eloquent\Relations\HasMany<\App\Models\SalidaInventario, $this>
     */
    public function salidasInventario(): HasMany
    {
        return $this->hasMany(SalidaInventario::class, 'cliente_id');
    }

    /**
     * Scope para obtener clientes activos.
     * @param \Illuminate\Database\Eloquent\Builder<static> $query
     * @return \Illuminate\Database\Eloquent\Builder<static>
     */
    public function scopeActivos(\Illuminate\Database\Eloquent\Builder $query): \Illuminate\Database\Eloquent\Builder
    {
        return $query->where('activo', true)
                    ->where('eliminado', false);
    }

    /**
     * Scope para buscar por nombre o apellido.
     * @param \Illuminate\Database\Eloquent\Builder<static> $query
     * @return \Illuminate\Database\Eloquent\Builder<static>
     */
    public function scopePorNombre(Builder $query, mixed $nombre): Builder
    {
        return $query->where(function ($q) use ($nombre) {
            $q->where('nombre', 'LIKE', "%{$nombre}%")
              ->orWhere('apellidos', 'LIKE', "%{$nombre}%");
        });
    }

    /**
     * Scope para buscar por identificación.
     * @param \Illuminate\Database\Eloquent\Builder<static> $query
     * @return \Illuminate\Database\Eloquent\Builder<static>
     */
    public function scopePorIdentificacion(Builder $query, mixed $identificacion): Builder
    {
        return $query->where('numero_identificacion', 'LIKE', "%{$identificacion}%");
    }

    /**
     * Scope para buscar por tipo de identificación.
     * @param \Illuminate\Database\Eloquent\Builder<static> $query
     * @return \Illuminate\Database\Eloquent\Builder<static>
     */
    public function scopePorTipoIdentificacion(Builder $query, mixed $tipo): Builder
    {
        return $query->where('tipo_identificacion', $tipo);
    }

    /**
     * Scope para buscar por email.
     * @param \Illuminate\Database\Eloquent\Builder<static> $query
     * @return \Illuminate\Database\Eloquent\Builder<static>
     */
    public function scopePorEmail(Builder $query, mixed $email): Builder
    {
        return $query->where('email', 'LIKE', "%{$email}%");
    }

    /**
     * Boot the model.
     */
    protected static function boot(): void
    {
        parent::boot();

        static::saving(function ($cliente) {
            // Validar que la identificación sea única por empresa
            if ($cliente->numero_identificacion) {
                $exists = static::where('id', '!=', $cliente->id)
                    ->where('empresa_id', $cliente->empresa_id)
                    ->where('numero_identificacion', $cliente->numero_identificacion)
                    ->exists();

                if ($exists) {
                    throw new \Exception('Ya existe un cliente con esta identificación en la empresa.');
                }
            }
        });
    }

    /**
     * Obtiene el nombre completo del cliente.
     */
    public function getNombreCompletoAttribute(): string
    {
        return trim("{$this->nombre} {$this->apellidos}");
    }

    /**
     * Obtiene la descripción del tipo de identificación DGT.
     */
    public function getTipoIdentificacionDescripcionAttribute(): ?string
    {
        return self::TIPO_DGT[$this->tipo_identificacion] ?? null;
    }

    /**
     * Verifica si el cliente tiene identificación válida para facturación electrónica.
     */
    public function tieneIdentificacionValida(): bool
    {
        return !empty($this->tipo_identificacion) &&
               !empty($this->numero_identificacion);
    }
}
