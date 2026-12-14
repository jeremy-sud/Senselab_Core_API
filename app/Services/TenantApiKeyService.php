<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\ApiKey;

/**
 * Servicio de ciclo de vida y autenticación criptográfica de llaves de API (X-API-Key).
 */
class TenantApiKeyService
{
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
            ->map(static function (ApiKey $key): array {
                return [
                    'id' => (string) $key->id,
                    'name' => $key->name,
                    'prefix' => $key->prefix,
                    'token' => $key->prefix . '••••••••••••••••',
                    'environment' => $key->environment,
                    'last_used_at' => $key->last_used_at?->toISOString(),
                    'created_at' => ($key->created_at ?? now())->toISOString(),
                ];
            })
            ->all());
    }

    /**
     * Genera una nueva llave criptográficamente segura y persiste únicamente su hash SHA-256.
     *
     * @return array<string, mixed>
     */
    public function generar(int $empresaId, string $name, string $environment): array
    {
        $env = $environment === 'live' ? 'live' : 'sandbox';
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
            'activo' => true,
        ]);

        return [
            'id' => (string) $key->id,
            'name' => $key->name,
            'prefix' => $prefix,
            'token' => $fullToken,
            'environment' => $env,
            'created_at' => ($key->created_at ?? now())->toISOString(),
            'message' => 'Guarde esta llave de forma segura. No se volverá a mostrar.',
        ];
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
