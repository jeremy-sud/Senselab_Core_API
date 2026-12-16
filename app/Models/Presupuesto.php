<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
/** @use HasFactory<\Database\Factories\PresupuestoFactory> */
use Illuminate\Database\Eloquent\Factories\HasFactory;
use App\Traits\BelongsToTenant;
use App\Traits\HasCustomSoftDeletes;
use App\Traits\HasAuditFields;
use App\Traits\HasActiveScope;
use Illuminate\Support\Str;

/**
 * Modelo para la tabla `presupuestos`.
 * Generado a partir del SHOW CREATE TABLE real.
 */
class Presupuesto extends Model
{
    /** @use HasFactory<\Database\Factories\PresupuestoFactory> */
    use HasFactory;
    use BelongsToTenant;
    use HasCustomSoftDeletes;
    use HasAuditFields;
    use HasActiveScope;

    protected $table = 'presupuestos';
    public $timestamps = true;

    /**
     * Nombres personalizados de las marcas de tiempo.
     */
    public const CREATED_AT = 'creado_en';
    public const UPDATED_AT = 'actualizado_en';

    protected $fillable = [
        'nombre',
        'periodo_inicio',
        'periodo_fin',
        'estado',
        'activo',
        'eliminado',
        'creado_en',
        'actualizado_en',
    ];

    protected $casts = [
        'periodo_inicio' => 'date',
        'periodo_fin' => 'date',
        'activo' => 'boolean',
        'eliminado' => 'boolean',
    ];

    /**


     * @var array<string, mixed>


     */

    public static $rules = [
        'empresa_id' => 'required|exists:empresas,id',
        'nombre' => 'required|string',
        'periodo_inicio' => 'required|date',
        'periodo_fin' => 'required|date|after_or_equal:periodo_inicio',
        'estado' => 'required|string',
    ];

    /* --------------------- Relaciones --------------------- */
    /**
     * @return \Illuminate\Database\Eloquent\Relations\BelongsTo<\App\Models\Empresa, $this>
     */
    public function empresa(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(Empresa::class);
    }

    /**
     * @return \Illuminate\Database\Eloquent\Relations\HasMany<\App\Models\DetallePresupuesto, $this>
     */
    public function detalles(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(DetallePresupuesto::class, 'presupuesto_id');
    }

    /* --------------------- Scopes --------------------- */
    /**
     * @return \Illuminate\Database\Eloquent\Builder<static>
     */
    public function scopeActivos(mixed $q): Builder
    {
        return $q->where('activo', true)->where('eliminado', false);
    }

    /**
     * @return \Illuminate\Database\Eloquent\Builder<static>
     */
    public function scopePorEmpresa(mixed $q, mixed $empresaId): Builder
    {
        return $q->where('empresa_id', $empresaId);
    }

    /**
     * @return \Illuminate\Database\Eloquent\Builder<static>
     */
    public function scopePorEstado(mixed $q, mixed $estado): Builder
    {
        return $q->where('estado', $estado);
    }

    /* --------------------- Boot / eventos --------------------- */
    protected static function boot(): void
    {
        parent::boot();

        static::saving(function (Presupuesto $p) {
            if (isset($p->nombre)) {
                $p->nombre = trim($p->nombre);
            }
            if (isset($p->estado)) {
                $p->estado = Str::ucfirst(Str::lower(trim($p->estado)));
            }
            if (isset($p->periodo_inicio, $p->periodo_fin)) {
                if ($p->periodo_fin < $p->periodo_inicio) {
                    throw new \InvalidArgumentException('periodo_fin debe ser mayor o igual a periodo_inicio');
                }
            }
        });
    }

    /* --------------------- Helpers --------------------- */
    public function duracionDias(): mixed
    {
        if ($this->getAttribute('periodo_inicio') === null || $this->getAttribute('periodo_fin') === null) {
            return null;
        }
        return (int) abs($this->periodo_inicio->diffInDays($this->periodo_fin)) + 1;
    }
}
