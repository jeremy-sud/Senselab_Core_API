<?php

declare(strict_types=1);

namespace App\Models;

use App\Traits\BelongsToTenant;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ApiKey extends Model
{
    /** @use HasFactory<\Database\Factories\ApiKeyFactory> */
    use HasFactory;
    use BelongsToTenant;

    /** @var list<string> */
    public const AVAILABLE_SCOPES = [
        'invoices:read',
        'invoices:write',
        'sales:read',
        'sales:write',
        'clients:read',
        'clients:write',
        'products:read',
        'products:write',
        'payments:read',
        'payments:write',
        'webhooks:read',
        'webhooks:write',
        'audit:read',
        'b2b:*',
    ];

    protected $table = 'api_keys';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'prefix',
        'token_hash',
        'environment',
        'scopes',
        'expires_at',
        'allowed_ips',
        'rotated_from_id',
        'grace_until',
        'created_by_usuario_id',
        'activo',
        'last_used_at',
    ];

    /**
     * @var list<string>
     */
    protected $hidden = [
        'token_hash',
    ];

    /**
     * @var array<string, string>
     */
    protected $casts = [
        'scopes' => 'array',
        'allowed_ips' => 'array',
        'expires_at' => 'datetime',
        'grace_until' => 'datetime',
        'activo' => 'boolean',
        'last_used_at' => 'datetime',
    ];

    /**
     * @return BelongsTo<Empresa, $this>
     */
    public function empresa(): BelongsTo
    {
        return $this->belongsTo(Empresa::class, 'empresa_id');
    }

    /**
     * @return BelongsTo<Usuario, $this>
     */
    public function creadoPor(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'created_by_usuario_id');
    }

    /**
     * @return BelongsTo<ApiKey, $this>
     */
    public function rotadaDesde(): BelongsTo
    {
        return $this->belongsTo(self::class, 'rotated_from_id');
    }

    public function isExpired(): bool
    {
        return $this->expires_at !== null && $this->expires_at->isPast();
    }

    public function isGraceExpired(): bool
    {
        return $this->grace_until !== null && $this->grace_until->isPast();
    }

    public function isCurrentlyUsable(): bool
    {
        return (bool) $this->activo && ! $this->isExpired() && ! $this->isGraceExpired();
    }

    /**
     * Verifica si la llave posee el scope requerido (con soporte de wildcards `*`, `b2b:*`, `<recurso>:*`).
     */
    public function hasScope(string $requiredScope): bool
    {
        $scopes = is_array($this->scopes) ? $this->scopes : [];
        if ($scopes === []) {
            return false;
        }

        $required = trim($requiredScope);
        $resourcePrefix = str_contains($required, ':') ? explode(':', $required, 2)[0] . ':*' : null;

        foreach ($scopes as $scope) {
            if (! is_string($scope)) {
                continue;
            }
            $s = trim($scope);
            if ($s === '*' || $s === 'b2b:*' || $s === $required) {
                return true;
            }
            if ($resourcePrefix !== null && $s === $resourcePrefix) {
                return true;
            }
        }

        return false;
    }

    /**
     * Verifica si la IP cliente coincide con la lista `allowed_ips` (IPs exactas o CIDR IPv4/IPv6).
     * Si `allowed_ips` está vacío o null, cualquier IP está permitida.
     */
    public function ipAllowed(?string $clientIp): bool
    {
        $allowed = is_array($this->allowed_ips) ? array_values(array_filter($this->allowed_ips, 'is_string')) : [];
        if ($allowed === []) {
            return true;
        }

        if ($clientIp === null || trim($clientIp) === '') {
            return false;
        }

        $ip = trim($clientIp);
        foreach ($allowed as $entry) {
            if (self::ipMatchesCidr($ip, trim($entry))) {
                return true;
            }
        }

        return false;
    }

    public static function ipMatchesCidr(string $ip, string $cidrOrIp): bool
    {
        if (! str_contains($cidrOrIp, '/')) {
            $ipBin = @inet_pton($ip);
            $targetBin = @inet_pton($cidrOrIp);

            return $ipBin !== false && $targetBin !== false && $ipBin === $targetBin;
        }

        [$subnet, $prefixRaw] = explode('/', $cidrOrIp, 2);
        if (! ctype_digit($prefixRaw)) {
            return false;
        }

        $ipBin = @inet_pton($ip);
        $subnetBin = @inet_pton($subnet);
        if ($ipBin === false || $subnetBin === false || strlen($ipBin) !== strlen($subnetBin)) {
            return false;
        }

        $maxBits = strlen($ipBin) * 8;
        $prefix = (int) $prefixRaw;
        if ($prefix < 0 || $prefix > $maxBits) {
            return false;
        }

        $fullBytes = intdiv($prefix, 8);
        $remainingBits = $prefix % 8;

        if ($fullBytes > 0 && substr($ipBin, 0, $fullBytes) !== substr($subnetBin, 0, $fullBytes)) {
            return false;
        }

        if ($remainingBits === 0) {
            return true;
        }

        $mask = (0xFF << (8 - $remainingBits)) & 0xFF;

        return (ord($ipBin[$fullBytes]) & $mask) === (ord($subnetBin[$fullBytes]) & $mask);
    }
}
