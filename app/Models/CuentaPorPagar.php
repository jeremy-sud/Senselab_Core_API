<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use App\Traits\BelongsToTenant;
use App\Traits\HasCustomSoftDeletes;
use App\Traits\HasAuditFields;
use App\Traits\HasActiveScope;

class CuentaPorPagar extends Model
{
    /** @use HasFactory<\Database\Factories\CuentaPorPagarFactory> */
    use HasFactory;
    use BelongsToTenant;
    use HasCustomSoftDeletes;
    use HasAuditFields;
    use HasActiveScope;

    /**
     * La tabla asociada al modelo.
     *
     * @var string
     */
    protected $table = 'cuentas_por_pagar';

    public const CREATED_AT = 'creado_en';
    public const UPDATED_AT = 'actualizado_en';

    /**
     * Los atributos que son asignables masivamente.
     *
     * @var list<string>
     */
    protected $fillable = [
        'proveedor_id',
        'orden_compra_id',
        'numero_documento',
        'fecha_emision',
        'fecha_vencimiento',
        'moneda',
        'monto_original',
        'monto_pagado',
        'monto_pendiente',
        'estado',
        'observaciones',
        'activo',
        'eliminado',
    ];

    /**
     * Los atributos que deben ser convertidos a tipos nativos.
     *
     * @var array<string, string>
     */
    protected $casts = [
        'fecha_emision' => 'date',
        'fecha_vencimiento' => 'date',
        'monto_original' => 'decimal:5',
        'monto_pagado' => 'decimal:5',
        'monto_pendiente' => 'decimal:2',
        'activo' => 'boolean',
        'eliminado' => 'boolean',
        'creado_en' => 'datetime',
        'actualizado_en' => 'datetime',
    ];

    /**
     * Los atributos que deben ser ocultados para la serialización.
     *
     * @var list<string>
     */
    protected $hidden = [
        'eliminado',
    ];

    /**
     * Los atributos computados que deben ser agregados a los arrays.
     *
     * @var list<string>
     */
    protected $appends = [
        'esta_vencida',
    ];

    /**
     * Las reglas de validación para el modelo.
     *
     * @var array<string, string>
     */
    public static $rules = [
        'proveedor_id' => 'required|exists:proveedores,id',
        'orden_compra_id' => 'nullable|exists:ordenes_compra,id',
        'numero_documento' => 'required|string|max:100',
        'fecha_emision' => 'required|date',
        'fecha_vencimiento' => 'required|date|after_or_equal:fecha_emision',
        'moneda' => 'required|string|size:3',
        'monto_original' => 'required|numeric|min:0',
        'monto_pagado' => 'required|numeric|min:0',
        'estado' => 'required|string|max:50|in:Pendiente,Pagada Parcialmente,Pagada Totalmente,Vencida,Anulada',
        'observaciones' => 'nullable|string',
        'activo' => 'boolean',
        'eliminado' => 'boolean',
    ];

    /**
     * Get the empresa that owns the cuenta por pagar.
     * @return \Illuminate\Database\Eloquent\Relations\BelongsTo<\App\Models\Empresa, $this>
     */
    public function empresa(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(Empresa::class);
    }

    /**
     * Get the proveedor that owns the cuenta por pagar.
     * @return \Illuminate\Database\Eloquent\Relations\BelongsTo<\App\Models\Proveedor, $this>
     */
    public function proveedor(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(Proveedor::class);
    }

    /**
     * Get the orden de compra associated with the cuenta por pagar.
     * @return \Illuminate\Database\Eloquent\Relations\BelongsTo<\App\Models\OrdenCompra, $this>
     */
    public function ordenCompra(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(OrdenCompra::class);
    }



    /**
     * Get the pagos for the cuenta por pagar.
     * @return \Illuminate\Database\Eloquent\Relations\HasMany<\App\Models\PagoCuentaPagar, $this>
     */
    public function pagos(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(PagoCuentaPagar::class);
    }

    /**
     * Determina si la cuenta por pagar está vencida.
     *
     * @return bool
     */
    public function getEstaVencidaAttribute(): mixed
    {
        return $this->fecha_vencimiento < now() &&
               $this->monto_pendiente > 0 &&
               $this->estado !== 'Anulada';
    }

    /**
     * Scope para filtrar cuentas por pagar activas.
     *
     * @param  \Illuminate\Database\Eloquent\Builder<static>  $query
     * @return \Illuminate\Database\Eloquent\Builder<static>
     */
    public function scopeActivas(\Illuminate\Database\Eloquent\Builder $query): \Illuminate\Database\Eloquent\Builder
    {
        return $query->where('activo', true)
                    ->where('eliminado', false);
    }

    /**
     * Scope para filtrar cuentas por pagar pendientes.
     *
     * @param  \Illuminate\Database\Eloquent\Builder<static>  $query
     * @return \Illuminate\Database\Eloquent\Builder<static>
     */
    public function scopePendientes(\Illuminate\Database\Eloquent\Builder $query): \Illuminate\Database\Eloquent\Builder
    {
        return $query->where('estado', 'Pendiente')
                    ->orWhere('estado', 'Pagada Parcialmente');
    }

    /**
     * Scope para filtrar cuentas por pagar vencidas.
     *
     * @param  \Illuminate\Database\Eloquent\Builder<static>  $query
     * @return \Illuminate\Database\Eloquent\Builder<static>
     */
    public function scopeVencidas(\Illuminate\Database\Eloquent\Builder $query): \Illuminate\Database\Eloquent\Builder
    {
        return $query->where('fecha_vencimiento', '<', now())
                    ->whereRaw('monto_original - monto_pagado > 0')
                    ->where('estado', '!=', 'Anulada');
    }

    /**
     * Boot the model.
     *
     * @return void
     */
    protected static function boot(): void
    {
        parent::boot();

        static::saving(function ($model) {
            if ($model->estado === 'Anulada') {
                return;
            }

            $original = number_format((float) ($model->monto_original ?? 0), 2, '.', '');
            $pagado = number_format((float) ($model->monto_pagado ?? 0), 2, '.', '');

            if (bccomp($original, '0.00', 2) > 0 && bccomp($pagado, $original, 2) >= 0) {
                $model->estado = 'Pagada Totalmente';
                $model->monto_pendiente = '0.00';
            } elseif (bccomp($pagado, '0.00', 2) > 0) {
                $model->estado = 'Pagada Parcialmente';
                $model->monto_pendiente = bcsub($original, $pagado, 2);
            } else {
                $model->monto_pendiente = $original;
                if ($model->fecha_vencimiento && $model->fecha_vencimiento < now()) {
                    $model->estado = 'Vencida';
                } elseif (in_array($model->estado, ['Pagada Totalmente', 'Pagada Parcialmente', null, ''], true)) {
                    $model->estado = 'Pendiente';
                }
            }
        });
    }
}
