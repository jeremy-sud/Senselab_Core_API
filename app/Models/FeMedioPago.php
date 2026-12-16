<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Modelo para medios de pago del comprobante electrónico.
 *
 * Soporta hasta 4 medios de pago por comprobante según spec Hacienda v4.4.
 */
class FeMedioPago extends Model
{
    /** @use HasFactory<\Database\Factories\FeMedioPagoFactory> */
    use HasFactory;

    protected $table = 'fe_medios_pago';

    protected $fillable = [
        'comprobante_id',
        'tipo_medio_pago',
        'medio_pago_otros',
        'total_medio_pago',
    ];

    protected $casts = [
        'total_medio_pago' => 'decimal:5',
    ];

    /**
     * @return \Illuminate\Database\Eloquent\Relations\BelongsTo<\App\Models\ComprobanteElectronicoFe, $this>
     */
    public function comprobante(): BelongsTo
    {
        return $this->belongsTo(ComprobanteElectronicoFe::class, 'comprobante_id');
    }
}
