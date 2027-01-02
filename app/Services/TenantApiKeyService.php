<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\ApiKey;
use App\Models\Subscription;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Servicio de ciclo de vida, rotación dual y autenticación criptográfica de llaves de API (`X-API-Key`).
 *
 * FASE 69.1: Añade least-privilege `scopes`, `expires_at`, `allowed_ips` (IPv4/IPv6 + CIDR)
 * y rotación sin corte con ventana `grace_until`.
 */
class TenantApiKeyService
{
    /** @var list<string> */
    private const DEFAULT_SCOPES = ['invoices:read', 'invoices:write'];

    /**
     * Devuelve el catálogo oficial de scopes B2B disponibles.
     *
     * @return list<string>
     */
    public function listarScopesDisponibles(): array
    {
        return ApiKey::AVAILABLE_SCOPES;
    }

    /**
     * Lista las llaves de API activas (y vigentes) pertenecientes a una empresa.
     *
     * @return list<array<string, mixed>>
     */
    public function listarPorEmpresa(int $empresaId): array
    {
        return array_values(ApiKey::withoutGlobalScopes()
            ->where('empresa_id', $empresaId)
            ->where('activo', true)
            ->where(static function ($q): void {
                $q->whereNull('grace_until')->orWhere('grace_until', '>', now());
            })
            ->orderByDesc('created_at')
            ->get()
            ->map(fn (ApiKey $key): array => $this->formatKey($key))
            ->all());
    }

    /**
     * Genera una nueva llave criptográficamente segura y persiste únicamente su hash SHA-256.
     *
     * @param  list<string>|null  $scopes
     * @param  list<string>|null  $allowedIps
     * @return array<string, mixed>
     */
    public function generar(
        int $empresaId,
        string $name,
        ?string $environment = null,
        ?array $scopes = null,
        ?string $expiresAt = null,
        ?array $allowedIps = null,
        ?int $createdByUsuarioId = null,
        ?int $rotatedFromId = null
    ): array {
        $env = $this->resolveEnvironment($empresaId, $environment);
        $normalizedScopes = $this->normalizeScopes($scopes);
        $normalizedIps = $this->normalizeAllowedIps($allowedIps);
        $parsedExpiresAt = $expiresAt !== null && trim($expiresAt) !== '' ? Carbon::parse($expiresAt) : null;
        $prefix = $env === 'live' ? 'sl_live_' : 'sl_sandbox_';
        // SEC-21: 256 bits de entropía CSPRNG (64 caracteres hex)
        $rawToken = bin2hex(random_bytes(32));
        $fullToken = $prefix . $rawToken;

        /** @var ApiKey $key */
        $key = ApiKey::withoutGlobalScopes()->forceCreate([
            'empresa_id' => $empresaId,
            'name' => trim($name),
            'prefix' => $prefix,
            'token_hash' => hash('sha256', $fullToken),
            'environment' => $env,
            'scopes' => $normalizedScopes,
            'expires_at' => $parsedExpiresAt,
            'allowed_ips' => $normalizedIps !== [] ? $normalizedIps : null,
            'rotated_from_id' => $rotatedFromId,
            'grace_until' => null,
            'created_by_usuario_id' => $createdByUsuarioId,
            'activo' => true,
        ]);

        return array_merge(
            $this->formatKey($key),
            [
                'token' => $fullToken,
                'message' => 'Guarde esta llave de forma segura. No se volverá a mostrar.',
            ]
        );
    }

    /**
     * Rotación dual sin corte (FASE 69.1): emite una nueva llave heredando permisos/IPs
     * y marca la saliente con ventana `grace_until` (o la desactiva de inmediato si `graceHours === 0`).
     *
     * @return array<string, mixed>|null
     */
    public function rotar(int $empresaId, int $keyId, int $graceHours = 24, ?int $actorUserId = null): ?array
    {
        return DB::transaction(function () use ($empresaId, $keyId, $graceHours, $actorUserId): ?array {
            /** @var ApiKey|null $oldKey */
            $oldKey = ApiKey::withoutGlobalScopes()
                ->where('empresa_id', $empresaId)
                ->where('activo', true)
                ->lockForUpdate()
                ->find($keyId);

            if (! $oldKey instanceof ApiKey) {
                return null;
            }

            $graceUntil = $graceHours > 0 ? now()->addHours($graceHours) : null;

            $oldKey->forceFill([
                'activo' => $graceHours > 0,
                'grace_until' => $graceUntil,
            ])->save();

            /** @var list<string>|null $oldScopes */
            $oldScopes = is_array($oldKey->scopes) ? array_values($oldKey->scopes) : null;
            /** @var list<string>|null $oldIps */
            $oldIps = is_array($oldKey->allowed_ips) ? array_values($oldKey->allowed_ips) : null;

            $newKey = $this->generar(
                empresaId: $empresaId,
                name: (string) $oldKey->name,
                environment: (string) $oldKey->environment,
                scopes: $oldScopes,
                expiresAt: $oldKey->expires_at?->toIso8601String(),
                allowedIps: $oldIps,
                createdByUsuarioId: $actorUserId ?? ($oldKey->created_by_usuario_id !== null ? (int) $oldKey->created_by_usuario_id : null),
                rotatedFromId: (int) $oldKey->id
            );

            $newKey['rotated_from_id'] = (string) $oldKey->id;
            $newKey['previous_key_grace_until'] = $graceUntil?->toIso8601String();
            $newKey['message'] = $graceHours > 0
                ? "Llave rotada sin corte. La llave anterior seguirá válida hasta {$graceUntil?->toIso8601String()}."
                : 'Llave rotada y llave anterior revocada inmediatamente.';

            return $newKey;
        });
    }

    /**
     * Revoca (desactiva) una llave de API perteneciente al inquilino.
     */
    public function revocar(int $empresaId, int $keyId): bool
    {
        $key = ApiKey::withoutGlobalScopes()
            ->where('empresa_id', $empresaId)
            ->find($keyId);

        if (! $key) {
            return false;
        }

        $key->forceFill([
            'activo' => false,
            'grace_until' => null,
        ])->save();

        return true;
    }

    /**
     * Valida una llave de API recibida en `X-API-Key`, verificando expiración,
     * ventana de gracia, allowlist IP/CIDR y estado activo del inquilino.
     */
    public function autenticar(string $rawKey, ?string $requiredEnvironment = null, ?string $clientIp = null): ?ApiKey
    {
        $result = $this->autenticarConDetalle($rawKey, $requiredEnvironment, $clientIp);

        return $result['api_key'];
    }

    /**
     * Autenticación con diagnóstico tipado para responder 401 vs 403 en middleware.
     *
     * @return array{api_key: ApiKey|null, error_code: string|null, status: int, message: string|null}
     */
    public function autenticarConDetalle(
        string $rawKey,
        ?string $requiredEnvironment = null,
        ?string $clientIp = null
    ): array {
        $trimmed = trim($rawKey);
        if ($trimmed === '' || (! str_starts_with($trimmed, 'sl_live_') && ! str_starts_with($trimmed, 'sl_sandbox_'))) {
            return [
                'api_key' => null,
                'error_code' => 'API_KEY_INVALID',
                'status' => 401,
                'message' => 'Llave de API inválida, revocada o no autorizada para este entorno.',
            ];
        }

        $tokenHash = hash('sha256', $trimmed);

        /** @var ApiKey|null $apiKey */
        $apiKey = ApiKey::withoutGlobalScopes()
            ->with('empresa')
            ->where('token_hash', $tokenHash)
            ->where('activo', true)
            ->first();

        if (! $apiKey instanceof ApiKey) {
            return [
                'api_key' => null,
                'error_code' => 'API_KEY_INVALID',
                'status' => 401,
                'message' => 'Llave de API inválida, revocada o no autorizada para este entorno.',
            ];
        }

        if ($apiKey->isExpired() || $apiKey->isGraceExpired()) {
            return [
                'api_key' => null,
                'error_code' => 'API_KEY_EXPIRED',
                'status' => 401,
                'message' => 'La llave de API ha expirado o concluyó su periodo de gracia por rotación.',
            ];
        }

        if ($requiredEnvironment !== null && $requiredEnvironment !== '' && $apiKey->environment !== $requiredEnvironment) {
            return [
                'api_key' => null,
                'error_code' => 'API_KEY_WRONG_ENVIRONMENT',
                'status' => 401,
                'message' => 'Llave de API no autorizada para este entorno.',
            ];
        }

        $empresa = $apiKey->empresa;
        if (! $empresa || ! $empresa->activo) {
            return [
                'api_key' => null,
                'error_code' => 'TENANT_INACTIVE',
                'status' => 401,
                'message' => 'La empresa propietaria de la llave de API no se encuentra activa.',
            ];
        }

        if (! $apiKey->ipAllowed($clientIp)) {
            return [
                'api_key' => null,
                'error_code' => 'API_KEY_IP_NOT_ALLOWED',
                'status' => 403,
                'message' => 'La dirección IP origen no está autorizada para esta llave de API.',
            ];
        }

        $apiKey->forceFill(['last_used_at' => now()])->saveQuietly();

        return [
            'api_key' => $apiKey,
            'error_code' => null,
            'status' => 200,
            'message' => null,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function formatKey(ApiKey $key): array
    {
        $masked = $key->prefix . '••••••••••••••••';
        $createdAtIso = ($key->created_at ?? now())->toISOString();
        $lastUsedIso = $key->last_used_at?->toISOString();

        return [
            'id' => (string) $key->id,
            'name' => $key->name,
            'prefix' => $key->prefix,
            'token' => $masked,
            'masked_key' => $masked,
            'environment' => $key->environment,
            'scopes' => $this->normalizeScopes($key->getAttribute('scopes')),
            'expires_at' => $key->expires_at?->toISOString(),
            'allowed_ips' => is_array($key->allowed_ips) ? array_values($key->allowed_ips) : [],
            'rotated_from_id' => $key->rotated_from_id !== null ? (string) $key->rotated_from_id : null,
            'grace_until' => $key->grace_until?->toISOString(),
            'last_used_at' => $lastUsedIso,
            'lastUsed' => $lastUsedIso ?? 'Nunca',
            'created_at' => $createdAtIso,
            'createdAt' => $createdAtIso,
        ];
    }

    private function resolveEnvironment(int $empresaId, ?string $requestedEnvironment): string
    {
        if ($requestedEnvironment === 'live' || $requestedEnvironment === 'sandbox') {
            return $requestedEnvironment;
        }

        /** @var Subscription|null $subscription */
        $subscription = Subscription::withoutGlobalScopes()
            ->where('empresa_id', $empresaId)
            ->first();

        if ($subscription !== null && in_array($subscription->plan, ['starter', 'pro', 'business', 'enterprise'], true)) {
            return 'live';
        }

        return 'sandbox';
    }

    /**
     * @return list<string>
     */
    private function normalizeScopes(mixed $scopes): array
    {
        if (! is_array($scopes) || $scopes === []) {
            return self::DEFAULT_SCOPES;
        }

        $clean = [];
        foreach ($scopes as $scope) {
            if (! is_string($scope)) {
                continue;
            }
            $trimmed = trim($scope);
            if ($trimmed !== '' && ! in_array($trimmed, $clean, true)) {
                $clean[] = $trimmed;
            }
        }

        return $clean !== [] ? $clean : self::DEFAULT_SCOPES;
    }

    /**
     * @param  list<string>|null  $allowedIps
     * @return list<string>
     */
    private function normalizeAllowedIps(?array $allowedIps): array
    {
        if ($allowedIps === null) {
            return [];
        }

        $clean = [];
        foreach ($allowedIps as $ip) {
            $trimmed = trim($ip);
            if ($trimmed !== '' && ! in_array($trimmed, $clean, true)) {
                $clean[] = $trimmed;
            }
        }

        return $clean;
    }
}
