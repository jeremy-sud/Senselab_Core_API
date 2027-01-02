<?php

declare(strict_types=1);

namespace App\Services\AI;

use App\Exceptions\BusinessException;
use App\Models\Empresa;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

/**
 * Guardia central de privacidad, cumplimiento, cuotas mensuales atómicas por tenant
 * (cierre de B-08 en FASE 71.2) y circuit breaker para proveedores LLM externos.
 */
class AiQuotaGuardService
{
    private const CIRCUIT_FAILURE_THRESHOLD = 5;

    private const CIRCUIT_OPEN_TTL_SECONDS = 120;

    private const FAILURE_WINDOW_SECONDS = 300;

    public function __construct(
        private readonly ?AiFinOpsService $finOps = null,
    ) {
    }

    /**
     * Resuelve el tenant activo desde argumento explícito, usuario Sanctum o Spatie Multitenancy.
     */
    public function resolveEmpresaId(?int $empresaId = null): ?int
    {
        if ($empresaId !== null && $empresaId > 0) {
            return $empresaId;
        }

        $user = auth('sanctum')->user() ?? auth()->user();
        if ($user !== null && isset($user->empresa_id) && (int) $user->empresa_id > 0) {
            return (int) $user->empresa_id;
        }

        $tenantKey = (string) config('multitenancy.current_tenant_container_key', 'currentTenant');
        if (app()->bound($tenantKey)) {
            $tenant = app($tenantKey);
            if ($tenant instanceof Empresa && $tenant->getKey() !== null) {
                return (int) $tenant->getKey();
            }
        }

        return null;
    }

    /**
     * Valida política enterprise (sin Free Tier en producción), consentimiento de IA del tenant,
     * estado del circuit breaker del proveedor y cuota mensual de tokens del tenant.
     *
     * @throws BusinessException
     */
    public function assertAllowed(?int $empresaId, string $provider = 'gemini', int $estimatedTokens = 500): void
    {
        // 1. Prohibir Gemini Free Tier en producción salvo endpoint enterprise zero-retention
        if (
            $provider === 'gemini'
            && app()->environment('production')
            && ! (bool) config('gemini.enterprise_zero_retention', false)
        ) {
            throw BusinessException::withCode(
                'El uso de Google Gemini Free Tier está prohibido en producción por privacidad de datos fiscales. Habilite GEMINI_ENTERPRISE_ZERO_RETENTION=true con un endpoint corporativo sin retención.',
                'AI_FREE_TIER_FORBIDDEN',
                403
            );
        }

        // 2. Validar consentimiento de procesamiento IA del tenant
        $resolvedEmpresaId = $this->resolveEmpresaId($empresaId);
        if ($resolvedEmpresaId !== null && \App\Support\Database\SchemaColumnCache::hasColumn('empresas', 'ai_data_processing_consent')) {
            $empresa = Empresa::withoutGlobalScopes()
                ->select(['id', 'ai_data_processing_consent'])
                ->find($resolvedEmpresaId);

            if ($empresa !== null && ! (bool) $empresa->ai_data_processing_consent) {
                throw BusinessException::withCode(
                    'La empresa no ha otorgado consentimiento para el procesamiento de datos con IA (ai_data_processing_consent).',
                    'AI_CONSENT_REQUIRED',
                    403
                );
            }
        }

        // 3. Verificar circuit breaker del proveedor
        if ($this->isCircuitOpen($provider)) {
            throw BusinessException::withCode(
                "El proveedor de IA ({$provider}) se encuentra temporalmente en pausa por el circuit breaker. Intente nuevamente en unos minutos.",
                'AI_CIRCUIT_OPEN',
                503
            );
        }

        // 4. Verificar cuota mensual de tokens por tenant
        if ($resolvedEmpresaId !== null) {
            $limit = $this->getMonthlyQuotaLimit();
            if ($limit > 0) {
                $used = $this->getMonthlyTokensUsed($resolvedEmpresaId);
                if (($used + max(0, $estimatedTokens)) > $limit) {
                    throw BusinessException::withCode(
                        'Se ha alcanzado la cuota mensual de tokens de IA para esta empresa.',
                        'AI_QUOTA_EXCEEDED',
                        429
                    );
                }
            }
        }
    }

    /**
     * Registra tokens consumidos de forma atómica (`Cache::add` + `Cache::increment` — B-08)
     * y persiste trazabilidad FinOps durable en `ai_usage_logs`.
     *
     * @param  array<string, mixed>  $telemetry  Metadatos FinOps opcionales (module, model, prompt_tokens, completion_tokens, latency_ms, metadata)
     */
    public function recordUsage(?int $empresaId, int $tokens, string $provider = 'gemini', array $telemetry = []): void
    {
        $this->recordSuccess($provider);

        $resolvedEmpresaId = $this->resolveEmpresaId($empresaId);
        if ($resolvedEmpresaId === null || $tokens <= 0) {
            return;
        }

        $key = $this->monthlyQuotaKey($resolvedEmpresaId);
        $ttl = now()->endOfMonth()->addDays(5);

        // B-08: Incremento estrictamente atómico en caché (sin race condition get+put)
        if (! Cache::has($key)) {
            $baseline = $this->finOpsService()->sumMonthlyTokensFromDb($resolvedEmpresaId);
            Cache::add($key, $baseline, $ttl);
        }
        Cache::increment($key, $tokens);

        // Persistencia FinOps durable en ai_usage_logs
        $promptTokens = max(0, (int) ($telemetry['prompt_tokens'] ?? 0));
        $completionTokens = max(0, (int) ($telemetry['completion_tokens'] ?? 0));
        if ($promptTokens === 0 && $completionTokens === 0) {
            $promptTokens = $tokens;
        }

        $this->finOpsService()->recordInvocation([
            'empresa_id' => $resolvedEmpresaId,
            'usuario_id' => $telemetry['usuario_id'] ?? null,
            'provider' => $provider,
            'module' => (string) ($telemetry['module'] ?? 'general'),
            'model' => (string) ($telemetry['model'] ?? config('gemini.models.chat', 'gemini-2.5-flash')),
            'prompt_tokens' => $promptTokens,
            'completion_tokens' => $completionTokens,
            'total_tokens' => $tokens,
            'latency_ms' => (int) ($telemetry['latency_ms'] ?? 0),
            'cache_hit' => false,
            'status' => 'success',
            'metadata' => is_array($telemetry['metadata'] ?? null) ? $telemetry['metadata'] : null,
        ]);
    }

    /**
     * Registra un fallo del proveedor LLM de forma atómica y abre el circuit breaker al umbral.
     */
    public function recordFailure(string $provider): void
    {
        $failKey = "ai:cb:{$provider}:failures";
        Cache::add($failKey, 0, self::FAILURE_WINDOW_SECONDS);
        $failures = (int) Cache::increment($failKey);

        if ($failures >= self::CIRCUIT_FAILURE_THRESHOLD) {
            Cache::put("ai:cb:{$provider}:open", true, self::CIRCUIT_OPEN_TTL_SECONDS);
            Log::warning('AI provider circuit breaker opened', [
                'provider' => $provider,
                'failures' => $failures,
                'cooldown_seconds' => self::CIRCUIT_OPEN_TTL_SECONDS,
            ]);
        }
    }

    public function recordSuccess(string $provider): void
    {
        Cache::forget("ai:cb:{$provider}:failures");
        Cache::forget("ai:cb:{$provider}:open");
    }

    public function isCircuitOpen(string $provider): bool
    {
        return (bool) Cache::get("ai:cb:{$provider}:open", false);
    }

    public function getMonthlyQuotaLimit(): int
    {
        return (int) config('gemini.monthly_token_quota', 500000);
    }

    public function getMonthlyTokensUsed(int $empresaId): int
    {
        $key = $this->monthlyQuotaKey($empresaId);
        $cached = Cache::get($key);

        if (is_numeric($cached)) {
            return (int) $cached;
        }

        // Resiliencia durable: si Redis fue purgado, reconstruir desde ai_usage_logs
        $fromDb = $this->finOpsService()->sumMonthlyTokensFromDb($empresaId);
        if ($fromDb > 0) {
            Cache::add($key, $fromDb, now()->endOfMonth()->addDays(5));
        }

        return $fromDb;
    }

    /**
     * @return array{empresa_id: int, month: string, tokens_used: int, monthly_limit: int, remaining: int}
     */
    public function getTenantMonthlyUsage(int $empresaId): array
    {
        $used = $this->getMonthlyTokensUsed($empresaId);
        $limit = $this->getMonthlyQuotaLimit();

        return [
            'empresa_id' => $empresaId,
            'month' => now()->format('Y-m'),
            'tokens_used' => $used,
            'monthly_limit' => $limit,
            'remaining' => max(0, $limit - $used),
        ];
    }

    private function monthlyQuotaKey(int $empresaId): string
    {
        return sprintf('ai:quota:%d:%s', $empresaId, now()->format('Y-m'));
    }

    private function finOpsService(): AiFinOpsService
    {
        return $this->finOps ?? app(AiFinOpsService::class);
    }
}
