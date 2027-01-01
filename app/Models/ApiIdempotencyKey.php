<?php

declare(strict_types=1);

namespace App\Models;

use App\Traits\BelongsToTenant;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * Registro persistente de respuesta idempotente HTTP por inquilino (`Idempotency-Key`).
 */
class ApiIdempotencyKey extends Model
{
    /** @use HasFactory<\Database\Factories\ApiIdempotencyKeyFactory> */
    use HasFactory;
    use BelongsToTenant;

    protected $table = 'api_idempotency_keys';

    /** @var list<string> */
    protected $fillable = [
        'idempotency_key',
        'method',
        'route_hash',
        'request_hash',
        'status_code',
        'response_headers',
        'response_body',
        'expires_at',
    ];

    /** @var array<string, string> */
    protected $casts = [
        'status_code' => 'integer',
        'response_headers' => 'array',
        'expires_at' => 'datetime',
    ];

    public function isExpired(): bool
    {
        $expiresAt = $this->getAttribute('expires_at');

        return $expiresAt instanceof \Carbon\CarbonInterface && $expiresAt->isPast();
    }
}
