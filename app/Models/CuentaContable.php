<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use App\Traits\BelongsToTenant;
use App\Traits\HasCustomSoftDeletes;
use App\Traits\HasAuditFields;
use App\Traits\HasActiveScope;
/** @use HasFactory<\Database\Factories\CuentaContableFactory> */
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class CuentaContable extends Model
{
    /** @use HasFactory<\Database\Factories\CuentaContableFactory> */
    use HasFactory;
    use BelongsToTenant;
    use HasCustomSoftDeletes;
    use HasAuditFields;
    use HasActiveScope;

    /**
     * La tabla asociada al modelo.
     */
    protected $table = 'cuentas_contables';

    /**
     * Nombre personalizado para los timestamps
     */
    public const CREATED_AT = 'creado_en';
    public const UPDATED_AT = 'actualizado_en';

    /**
     * Los atributos que son asignables masivamente.
     */
    protected $fillable = [
        'nombre',
        'descripcion',
        'codigo',
        'tipo_cuenta_id',
        'cuenta_padre_id',
        'permite_movimientos',
        'saldo_actual',
        'activo',
        'eliminado'
    ];

    /**
     * Los atributos que deben ser convertidos.
     */
    protected $casts = [
        'permite_movimientos' => 'boolean',
        'saldo_actual' => 'decimal:2',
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
     * Relación con el tipo de cuenta.
     * @return \Illuminate\Database\Eloquent\Relations\BelongsTo<\App\Models\TipoCuenta, $this>
     */
    public function tipoCuenta(): BelongsTo
    {
        return $this->belongsTo(TipoCuenta::class, 'tipo_cuenta_id');
    }

    /**
     * Relación con la cuenta padre.
     * @return \Illuminate\Database\Eloquent\Relations\BelongsTo<\App\Models\CuentaContable, $this>
     */
    public function cuentaPadre(): BelongsTo
    {
        return $this->belongsTo(CuentaContable::class, 'cuenta_padre_id');
    }

    /**
     * Relación con las cuentas hijas.
     * @return \Illuminate\Database\Eloquent\Relations\HasMany<\App\Models\CuentaContable, $this>
     */
    public function cuentasHijas(): HasMany
    {
        return $this->hasMany(CuentaContable::class, 'cuenta_padre_id');
    }

    /**
     * Alias: subcuentas (para compatibilidad con controladores)
     *
     * @return \Illuminate\Database\Eloquent\Relations\HasMany<\App\Models\CuentaContable, $this>
     */
    public function subcuentas(): HasMany
    {
        return $this->hasMany(CuentaContable::class, 'cuenta_padre_id');
    }

    /**
     * Relación con detalles de asientos asociados a esta cuenta.
     * Útil para validar existencia de movimientos.
     *
     * @return \Illuminate\Database\Eloquent\Relations\HasMany<\App\Models\DetalleAsiento, $this>
     */
    public function asientos(): HasMany
    {
        return $this->hasMany(DetalleAsiento::class, 'cuenta_contable_id');
    }

    /**
     * Scope para obtener cuentas activas.
     * @param \Illuminate\Database\Eloquent\Builder<static> $query
     * @return \Illuminate\Database\Eloquent\Builder<static>
     */
    public function scopeActivas(\Illuminate\Database\Eloquent\Builder $query): \Illuminate\Database\Eloquent\Builder
    {
        return $query->where('activo', true)
                    ->where('eliminado', false);
    }

    /**
     * Scope para buscar por código.
     * @param \Illuminate\Database\Eloquent\Builder<static> $query
     * @return \Illuminate\Database\Eloquent\Builder<static>
     */
    public function scopePorCodigo(Builder $query, mixed $codigo): Builder
    {
        return $query->where('codigo', 'LIKE', "%{$codigo}%");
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

    /**
     * Scope para filtrar por tipo de cuenta.
     * @param \Illuminate\Database\Eloquent\Builder<static> $query
     * @return \Illuminate\Database\Eloquent\Builder<static>
     */
    public function scopePorTipoCuenta(Builder $query, mixed $tipoId): Builder
    {
        return $query->where('tipo_cuenta_id', $tipoId);
    }

    /**
     * Scope para obtener solo cuentas que permiten movimientos.
     * @param \Illuminate\Database\Eloquent\Builder<static> $query
     * @return \Illuminate\Database\Eloquent\Builder<static>
     */
    public function scopeConMovimientos(\Illuminate\Database\Eloquent\Builder $query): \Illuminate\Database\Eloquent\Builder
    {
        return $query->where('permite_movimientos', true);
    }

    /**
     * Scope para obtener cuentas raíz (sin padre).
     * @param \Illuminate\Database\Eloquent\Builder<static> $query
     * @return \Illuminate\Database\Eloquent\Builder<static>
     */
    public function scopeCuentasRaiz(\Illuminate\Database\Eloquent\Builder $query): \Illuminate\Database\Eloquent\Builder
    {
        return $query->whereNull('cuenta_padre_id');
    }

    /**
     * Determina si la cuenta tiene movimientos.
     */
    public function tieneMovimientos(): bool
    {
        return $this->permite_movimientos;
    }

    /**
     * Determina si la cuenta es una cuenta padre.
     */
    public function esCuentaPadre(): bool
    {
        return $this->cuentasHijas()->exists();
    }

    /**
     * Obtiene el nivel de profundidad de la cuenta en el árbol.
     */
    public function getNivelAttribute(): int
    {
        $nivel = 1;
        $cuenta = $this;

        while ($cuenta !== null && $cuenta->cuenta_padre_id) {
            $nivel++;
            $cuenta = $cuenta->cuentaPadre;
        }

        return $nivel;
    }

    /**
     * Obtiene el código completo incluyendo los códigos de las cuentas padre.
     */
    public function getCodigoCompletoAttribute(): string
    {
        $codigos = [$this->codigo];
        $cuenta = $this;

        while ($cuenta !== null && $cuenta->cuenta_padre_id) {
            $cuenta = $cuenta->cuentaPadre;
            if ($cuenta !== null) {
                array_unshift($codigos, $cuenta->codigo);
            }
        }

        return implode('.', $codigos);
    }

    /**
     * Boot the model.
     */
    protected static function boot(): void
    {
        parent::boot();

        static::saving(function (self $cuenta): void {
            // Validar código único por empresa
            $exists = static::where('id', '!=', $cuenta->id)
                ->where('empresa_id', $cuenta->empresa_id)
                ->where('codigo', $cuenta->codigo)
                ->exists();

            if ($exists) {
                throw new \Exception('Ya existe una cuenta con este código en la empresa.');
            }

            // Validar que no se asigne como padre una cuenta que no permite movimientos
            if ($cuenta->cuenta_padre_id) {
                $padre = static::find((int) $cuenta->cuenta_padre_id);
                if ($padre instanceof self && !$padre->permite_movimientos) {
                    throw new \Exception('No se puede asignar como padre una cuenta que no permite movimientos.');
                }
            }
        });
    }

    /**
     * Actualiza el saldo de la cuenta.
     */
    public function actualizarSaldo(float $monto): void
    {
        if (!$this->permite_movimientos) {
            throw new \Exception('Esta cuenta no permite movimientos.');
        }

        $this->increment('saldo_actual', $monto);
    }
}
