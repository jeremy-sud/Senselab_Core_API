<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\ApiKey;
use App\Models\Subscription;

/**
 * Servicio de ciclo de vida y autenticación criptográfica de llaves de API (X-API-Key).
 */
class TenantApiKeyService
{
    /** @var list<string> */
    private const DEFAULT_SCOPES = ['invoices:read', 'invoices:write'];

    /**
     * Lista las llaves de API activas pertenecientes a una empresa.
     *
     * @return list<array<string, mixed>>
     */
    public function listarPorEmpresa(int $empresaId): array
    {
        return array_values(ApiKey::withoutGlobalScopes()
            ->where('empresa_id', $empresaId)
            ->where('activo', true)
            ->orderByDesc('created_at')
            ->get()
            ->map(function (ApiKey $key): array {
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
                    'last_used_at' => $lastUsedIso,
                    'lastUsed' => $lastUsedIso ?? 'Nunca',
                    'created_at' => $createdAtIso,
                    'createdAt' => $createdAtIso,
                ];
            })
            ->all());
    }

    /**
     * Genera una nueva llave criptográficamente segura y persiste únicamente su hash SHA-256.
     *
     * @param  list<string>|null  $scopes
     * @return array<string, mixed>
     */
    public function generar(
        int $empresaId,
        string $name,
        ?string $environment = null,
        ?array $scopes = null
    ): array {
        $env = $this->resolveEnvironment($empresaId, $environment);
        $normalizedScopes = $this->normalizeScopes($scopes);
        $prefix = $env === 'live' ? 'sl_live_' : 'sl_sandbox_';
        // SEC-21: 256 bits de entropía CSPRNG (64 caracteres hex)
        $rawToken = bin2hex(random_bytes(32));
        $fullToken = $prefix . $rawToken;

        $key = ApiKey::withoutGlobalScopes()->forceCreate([
            'empresa_id' => $empresaId,
            'name' => trim($name),
            'prefix' => $prefix,
            'token_hash' => hash('sha256', $fullToken),
            'environment' => $env,
            'scopes' => $normalizedScopes,
            'activo' => true,
        ]);

        $createdAtIso = ($key->created_at ?? now())->toISOString();

        return [
            'id' => (string) $key->id,
            'name' => $key->name,
            'prefix' => $prefix,
            'token' => $fullToken,
            'masked_key' => $prefix . '••••••••••••••••',
            'environment' => $env,
            'scopes' => $normalizedScopes,
            'last_used_at' => null,
            'lastUsed' => 'Nunca',
            'created_at' => $createdAtIso,
            'createdAt' => $createdAtIso,
            'message' => 'Guarde esta llave de forma segura. No se volverá a mostrar.',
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
     * @param  mixed  $scopes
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

        $key->update(['activo' => false]);

        return true;
    }

    /**
     * Valida una llave de API recibida en `X-API-Key`, verifica el estado del inquilino
     * y actualiza su marca `last_used_at`.
     */
    public function autenticar(string $rawKey, ?string $requiredEnvironment = null): ?ApiKey
    {
        $trimmed = trim($rawKey);
        if ($trimmed === '' || (! str_starts_with($trimmed, 'sl_live_') && ! str_starts_with($trimmed, 'sl_sandbox_'))) {
            return null;
        }

        $tokenHash = hash('sha256', $trimmed);

        /** @var ApiKey|null $apiKey */
        $apiKey = ApiKey::withoutGlobalScopes()
            ->with('empresa')
            ->where('token_hash', $tokenHash)
            ->where('activo', true)
            ->first();

        if (! $apiKey) {
            return null;
        }

        if ($requiredEnvironment !== null && $requiredEnvironment !== '' && $apiKey->environment !== $requiredEnvironment) {
            return null;
        }

        $empresa = $apiKey->empresa;
        if (! $empresa || ! $empresa->activo) {
            return null;
        }

        $apiKey->forceFill(['last_used_at' => now()])->saveQuietly();

        return $apiKey;
    }
}
