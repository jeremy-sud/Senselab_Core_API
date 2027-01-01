<?php

declare(strict_types=1);

namespace App\Models;

use App\Traits\BelongsToTenant;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Modelo TenantBillingCard — Metadatos PCI-DSS seguros de la tarjeta vinculada al inquilino.
 *
 * Nunca almacena PAN completo ni código CVC; únicamente marca, últimos 4 dígitos,
 * vencimiento, titular y referencia opcional al PaymentMethod de Stripe.
 *
 * @property int $id
 * @property int $empresa_id
 * @property string $brand
 * @property string $last4
 * @property string $exp_month
 * @property string $exp_year
 * @property string $holder
 * @property string|null $stripe_payment_method_id
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 */
class TenantBillingCard extends Model
{
    /** @use HasFactory<\Database\Factories\TenantBillingCardFactory> */
    use HasFactory;
    use BelongsToTenant;

    protected $table = 'tenant_billing_cards';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'brand',
        'last4',
        'exp_month',
        'exp_year',
        'holder',
        'stripe_payment_method_id',
    ];

    /**
     * @var array<string, string>
     */
    protected $casts = [
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
    ];

    /**
     * Empresa propietaria de la tarjeta registrada.
     *
     * @return BelongsTo<Empresa, $this>
     */
    public function empresa(): BelongsTo
    {
        return $this->belongsTo(Empresa::class, 'empresa_id');
    }
}
