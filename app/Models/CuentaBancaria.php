<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use App\Traits\BelongsToTenant;
use App\Traits\HasCustomSoftDeletes;
use App\Traits\HasAuditFields;
use App\Traits\HasActiveScope;
/** @use HasFactory<\Database\Factories\CuentaBancariaFactory> */
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * Modelo para la tabla `cuentas_bancarias`.
 * Gestiona cuentas bancarias de las empresas.
 *
 * @author Jeremy Arias Solano <deadmooncr@gmail.com>
 * @copyright 2025 Senselab
 */
class CuentaBancaria extends Model
{
    /** @use HasFactory<\Database\Factories\CuentaBancariaFactory> */
    use HasFactory;
    use BelongsToTenant;
    use HasCustomSoftDeletes;
    use HasAuditFields;
    use HasActiveScope;

    public const ACTIVE_COLUMN = 'activa';

    protected $table = 'cuentas_bancarias';
    public $timestamps = true;

    public const CREATED_AT = 'creado_en';
    public const UPDATED_AT = 'actualizado_en';

    protected $fillable = [
        'banco',
        'numero_cuenta',
        'iban',
        'tipo_cuenta',
        'moneda',
        'saldo_actual',
        'cuenta_contable_id',
        'sucursal_banco',
        'contacto_ejecutivo',
        'telefono_ejecutivo',
        'activa',
        'es_principal',
        'notas',
        'eliminado',
    ];

    protected $casts = [
        'numero_cuenta' => 'encrypted',
        'iban' => 'encrypted',
        'saldo_actual' => 'decimal:2',
        'activa' => 'boolean',
        'es_principal' => 'boolean',
        'eliminado' => 'boolean',
        'creado_en' => 'datetime',
        'actualizado_en' => 'datetime',
    ];

    protected $hidden = [
        'numero_cuenta', // Ocultar por seguridad
        'numero_cuenta_hash',
        'iban_hash',
    ];

    /**
     * Genera blind-index HMAC-SHA256 determinístico para búsquedas y unicidad sobre campos cifrados.
     */
    public static function blindHash(?string $value): ?string
    {
        if ($value === null || trim($value) === '') {
            return null;
        }

        return hash_hmac('sha256', strtoupper(trim($value)), (string) config('app.key'));
    }

    protected static function booted(): void
    {
        static::saving(static function (self $cuenta): void {
            $cuenta->attributes['numero_cuenta_hash'] = self::blindHash($cuenta->numero_cuenta);
            $cuenta->attributes['iban_hash'] = self::blindHash(
                is_string($cuenta->iban) ? $cuenta->iban : null
            );
        });
    }

    /* --------------------- Relaciones --------------------- */

    /**
     * @return \Illuminate\Database\Eloquent\Relations\BelongsTo<\App\Models\Empresa, $this>
     */
    public function empresa(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(Empresa::class);
    }

    /**
     * @return \Illuminate\Database\Eloquent\Relations\BelongsTo<\App\Models\CuentaContable, $this>
     */
    public function cuentaContable(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(CuentaContable::class);
    }

    /**
     * @return \Illuminate\Database\Eloquent\Relations\HasMany<\App\Models\MovimientoBancario, $this>
     */
    public function movimientos(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(MovimientoBancario::class);
    }

    /* --------------------- Scopes --------------------- */

    /**
     * @param \Illuminate\Database\Eloquent\Builder<static> $query
     * @return \Illuminate\Database\Eloquent\Builder<static>
     */
    public function scopeActivas(\Illuminate\Database\Eloquent\Builder $query): \Illuminate\Database\Eloquent\Builder
    {
        return $query->where('activa', true)->where('eliminado', false);
    }

    /**
     * @param \Illuminate\Database\Eloquent\Builder<static> $query
     * @return \Illuminate\Database\Eloquent\Builder<static>
     */
    public function scopePorMoneda(Builder $query, mixed $moneda): Builder
    {
        return $query->where('moneda', $moneda);
    }

    /**
     * @param \Illuminate\Database\Eloquent\Builder<static> $query
     * @return \Illuminate\Database\Eloquent\Builder<static>
     */
    public function scopePrincipales(\Illuminate\Database\Eloquent\Builder $query): \Illuminate\Database\Eloquent\Builder
    {
        return $query->where('es_principal', true);
    }

    /* --------------------- Métodos --------------------- */

    public function getNumeroCuentaEnmascarado(): mixed
    {
        $numero = $this->numero_cuenta;
        $longitud = strlen($numero);
        if ($longitud > 4) {
            return str_repeat('*', $longitud - 4) . substr($numero, -4);
        }
        return $numero;
    }

    public function actualizarSaldo(mixed $monto): void
    {
        $this->increment('saldo_actual', $monto);
    }

    public function estaActiva(): mixed
    {
        return $this->activa === true;
    }
}
