<?php

declare(strict_types=1);

namespace App\Services\AI;

use Illuminate\Support\Facades\Cache;

/**
 * Caché Semántico Determinista por Hash SHA-256 aislado por inquilino (FASE 71.2).
 *
 * Evita re-invocar modelos LLM en escaneos OCR duplicados o clasificaciones CABYS
 * repetitivas dentro del mismo inquilino, registrando el ahorro en `ai_usage_logs`.
 */
class AiSemanticCacheService
{
    public function __construct(
        private readonly AiFinOpsService $finOps,
    ) {
    }

    public function isEnabled(): bool
    {
        return (bool) config('gemini.semantic_cache.enabled', true);
    }

    public function ttlSeconds(): int
    {
        return max(60, (int) config('gemini.semantic_cache.ttl_seconds', 86400));
    }

    /**
     * Construir huella SHA-256 normalizada para texto o contenido binario.
     */
    public function fingerprint(string $content): string
    {
        return hash('sha256', $content);
    }

    /**
     * Buscar resultado cacheado para `(empresa_id, module, fingerprint)`.
     *
     * @return array<string, mixed>|null
     */
    public function get(?int $empresaId, string $module, string $fingerprint, ?string $model = null): ?array
    {
        if (! $this->isEnabled() || $empresaId === null || $empresaId <= 0) {
            return null;
        }

        $cached = Cache::get($this->cacheKey($empresaId, $module, $fingerprint));
        if (! is_array($cached)) {
            return null;
        }

        $this->finOps->recordInvocation([
            'empresa_id' => $empresaId,
            'provider' => (string) ($cached['provider'] ?? 'gemini'),
            'module' => $module,
            'model' => $model ?? (string) ($cached['model'] ?? config('gemini.models.chat', 'gemini-2.5-flash')),
            'prompt_tokens' => 0,
            'completion_tokens' => 0,
            'total_tokens' => 0,
            'latency_ms' => 1,
            'estimated_cost_usd' => '0.000000',
            'cache_hit' => true,
            'status' => 'cached',
            'metadata' => ['fingerprint' => substr($fingerprint, 0, 16)],
        ]);

        return array_merge($cached, ['cache_hit' => true]);
    }

    /**
     * Almacenar un resultado exitoso bajo la huella SHA-256 del inquilino.
     *
     * @param  array<string, mixed>  $payload
     */
    public function put(?int $empresaId, string $module, string $fingerprint, array $payload): void
    {
        if (! $this->isEnabled() || $empresaId === null || $empresaId <= 0) {
            return;
        }

        Cache::put($this->cacheKey($empresaId, $module, $fingerprint), $payload, $this->ttlSeconds());
    }

    private function cacheKey(int $empresaId, string $module, string $fingerprint): string
    {
        return sprintf('ai:semcache:%d:%s:%s', $empresaId, $module, $fingerprint);
    }
}
