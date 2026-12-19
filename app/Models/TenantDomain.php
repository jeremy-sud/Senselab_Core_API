<?php

declare(strict_types=1);

namespace App\Models;

use App\Traits\BelongsToTenant;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Modelo TenantDomain — Dominios personalizados por inquilino (Caddy On-Demand TLS).
 *
 * @property int $id
 * @property int $empresa_id
 * @property string $domain
 * @property string $status
 * @property bool $ssl_enabled
 * @property string $type
 * @property string|null $cname_target
 * @property \Illuminate\Support\Carbon|null $verified_at
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 */
class TenantDomain extends Model
{
    /** @use HasFactory<\Database\Factories\TenantDomainFactory> */
    use HasFactory;
    use BelongsToTenant;

    protected $table = 'tenant_domains';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'domain',
        'status',
        'ssl_enabled',
        'type',
        'cname_target',
        'verified_at',
    ];

    /**
     * @var array<string, string>
     */
    protected $casts = [
        'ssl_enabled' => 'boolean',
        'verified_at' => 'datetime',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
    ];

    /**
     * Empresa propietaria del dominio personalizado.
     *
     * @return BelongsTo<Empresa, $this>
     */
    public function empresa(): BelongsTo
    {
        return $this->belongsTo(Empresa::class, 'empresa_id');
    }
}
