<?php

declare(strict_types=1);

namespace App\Services\AI;

use App\Models\AiUsageLog;
use App\Support\Database\SchemaColumnCache;
use App\Support\Money\BcMath;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Servicio FinOps Durable para IA (FASE 71.2 — cierre de B-08).
 *
 * Calcula costos USD estimados con precisión `bcmath` según el tarifario por modelo,
 * persiste cada invocación en `ai_usage_logs` (tenant, usuario, módulo, tokens, latencia,
 * cache_hit) y ofrece reportes agregados de gobernanza FinOps.
 */
class AiFinOpsService
{
    private const TOKENS_PER_MILLION = '1000000';

    /**
     * Estimar costo en USD (cadena decimal de 6 decimales con bcmath).
     */
    public function estimateCostUsd(string $model, int $promptTokens, int $completionTokens = 0): string
    {
        /** @var array<string, array{input_per_million_usd?: string|float|int, output_per_million_usd?: string|float|int}> $pricing */
        $pricing = (array) config('gemini.pricing', []);
        $tier = $pricing[$model] ?? $pricing['default'] ?? [
            'input_per_million_usd' => '0.15',
            'output_per_million_usd' => '0.60',
        ];

        $inputRate = BcMath::decimal($tier['input_per_million_usd'] ?? '0.15', 6);
        $outputRate = BcMath::decimal($tier['output_per_million_usd'] ?? '0.60', 6);

        $inputCost = bcdiv(
            bcmul(BcMath::decimal(max(0, $promptTokens), 0), $inputRate, 8),
            self::TOKENS_PER_MILLION,
            8
        );
        $outputCost = bcdiv(
            bcmul(BcMath::decimal(max(0, $completionTokens), 0), $outputRate, 8),
            self::TOKENS_PER_MILLION,
            8
        );

        return bcadd($inputCost, $outputCost, 6);
    }

    /**
     * Persistir una invocación IA en `ai_usage_logs` (fail-open para nunca interrumpir la respuesta).
     *
     * @param  array<string, mixed>  $data
     */
    public function recordInvocation(array $data): ?AiUsageLog
    {
        $empresaId = isset($data['empresa_id']) && is_numeric($data['empresa_id'])
            ? (int) $data['empresa_id']
            : null;

        if ($empresaId === null || $empresaId <= 0) {
            return null;
        }

        if (! SchemaColumnCache::hasColumn('ai_usage_logs', 'empresa_id')) {
            return null;
        }

        $model = (string) ($data['model'] ?? config('gemini.models.chat', 'gemini-2.5-flash'));
        $promptTokens = max(0, (int) ($data['prompt_tokens'] ?? 0));
        $completionTokens = max(0, (int) ($data['completion_tokens'] ?? 0));
        $totalTokens = max($promptTokens + $completionTokens, (int) ($data['total_tokens'] ?? 0));
        $cacheHit = (bool) ($data['cache_hit'] ?? false);

        $estimatedCost = $cacheHit
            ? '0.000000'
            : (isset($data['estimated_cost_usd'])
                ? (string) $data['estimated_cost_usd']
                : $this->estimateCostUsd($model, $promptTokens, $completionTokens));

        $userId = isset($data['usuario_id']) && is_numeric($data['usuario_id'])
            ? (int) $data['usuario_id']
            : $this->resolveCurrentUserId();

        try {
            $log = new AiUsageLog();
            $log->fill([
                'usuario_id' => $userId,
                'provider' => mb_substr((string) ($data['provider'] ?? 'gemini'), 0, 32),
                'module' => mb_substr((string) ($data['module'] ?? 'general'), 0, 64),
                'model' => mb_substr($model, 0, 80),
                'prompt_tokens' => $promptTokens,
                'completion_tokens' => $completionTokens,
                'total_tokens' => $totalTokens,
                'latency_ms' => max(0, (int) ($data['latency_ms'] ?? 0)),
                'estimated_cost_usd' => $estimatedCost,
                'cache_hit' => $cacheHit,
                'status' => mb_substr((string) ($data['status'] ?? ($cacheHit ? 'cached' : 'success')), 0, 24),
                'error_code' => isset($data['error_code']) && is_string($data['error_code'])
                    ? mb_substr($data['error_code'], 0, 64)
                    : null,
                'metadata' => is_array($data['metadata'] ?? null) ? $data['metadata'] : null,
                'created_at' => now(),
            ]);
            $log->setAttribute('empresa_id', $empresaId);
            $log->save();

            return $log;
        } catch (\Throwable $e) {
            Log::warning('No se pudo persistir registro FinOps en ai_usage_logs: ' . $e->getMessage(), [
                'empresa_id' => $empresaId,
                'module' => $data['module'] ?? 'general',
            ]);

            return null;
        }
    }

    /**
     * Sumar tokens totales registrados en BD para el tenant durante un mes (YYYY-MM).
     */
    public function sumMonthlyTokensFromDb(int $empresaId, ?string $month = null): int
    {
        if (! SchemaColumnCache::hasColumn('ai_usage_logs', 'total_tokens')) {
            return 0;
        }

        [$start, $end] = $this->monthBounds($month);

        return (int) DB::table('ai_usage_logs')
            ->where('empresa_id', $empresaId)
            ->where('cache_hit', false)
            ->whereBetween('created_at', [$start, $end])
            ->sum('total_tokens');
    }

    /**
     * Resumen FinOps consolidado para el inquilino (tokens, costo USD, latencia, cache-hit, desglose).
     *
     * @return array<string, mixed>
     */
    public function getTenantUsageSummary(int $empresaId, ?string $month = null): array
    {
        [$start, $end, $monthLabel] = $this->monthBounds($month);

        $aggregate = DB::table('ai_usage_logs')
            ->where('empresa_id', $empresaId)
            ->whereBetween('created_at', [$start, $end])
            ->selectRaw('
                COUNT(*) as total_calls,
                SUM(CASE WHEN cache_hit = 1 THEN 1 ELSE 0 END) as cache_hits,
                COALESCE(SUM(prompt_tokens), 0) as prompt_tokens,
                COALESCE(SUM(completion_tokens), 0) as completion_tokens,
                COALESCE(SUM(total_tokens), 0) as total_tokens,
                COALESCE(AVG(latency_ms), 0) as avg_latency_ms,
                COALESCE(SUM(estimated_cost_usd), 0) as total_cost_usd
            ')
            ->first();

        $byModule = DB::table('ai_usage_logs')
            ->where('empresa_id', $empresaId)
            ->whereBetween('created_at', [$start, $end])
            ->groupBy('module')
            ->selectRaw('
                module,
                COUNT(*) as calls,
                SUM(CASE WHEN cache_hit = 1 THEN 1 ELSE 0 END) as cache_hits,
                COALESCE(SUM(total_tokens), 0) as total_tokens,
                COALESCE(SUM(estimated_cost_usd), 0) as cost_usd,
                COALESCE(AVG(latency_ms), 0) as avg_latency_ms
            ')
            ->orderByDesc('total_tokens')
            ->get()
            ->map(static fn (object $row): array => [
                'module' => (string) $row->module,
                'calls' => (int) $row->calls,
                'cache_hits' => (int) $row->cache_hits,
                'total_tokens' => (int) $row->total_tokens,
                'cost_usd' => number_format((float) $row->cost_usd, 6, '.', ''),
                'avg_latency_ms' => (int) round((float) $row->avg_latency_ms),
            ])
            ->values()
            ->all();

        $byModel = DB::table('ai_usage_logs')
            ->where('empresa_id', $empresaId)
            ->whereBetween('created_at', [$start, $end])
            ->groupBy('model')
            ->selectRaw('
                model,
                COUNT(*) as calls,
                COALESCE(SUM(total_tokens), 0) as total_tokens,
                COALESCE(SUM(estimated_cost_usd), 0) as cost_usd
            ')
            ->orderByDesc('total_tokens')
            ->get()
            ->map(static fn (object $row): array => [
                'model' => (string) $row->model,
                'calls' => (int) $row->calls,
                'total_tokens' => (int) $row->total_tokens,
                'cost_usd' => number_format((float) $row->cost_usd, 6, '.', ''),
            ])
            ->values()
            ->all();

        $totalCalls = (int) ($aggregate->total_calls ?? 0);
        $cacheHits = (int) ($aggregate->cache_hits ?? 0);
        $totalTokens = (int) ($aggregate->total_tokens ?? 0);
        $monthlyLimit = (int) config('gemini.monthly_token_quota', 500000);

        return [
            'empresa_id' => $empresaId,
            'month' => $monthLabel,
            'total_calls' => $totalCalls,
            'cache_hits' => $cacheHits,
            'cache_hit_rate_pct' => $totalCalls > 0 ? round(($cacheHits / $totalCalls) * 100, 2) : 0.0,
            'prompt_tokens' => (int) ($aggregate->prompt_tokens ?? 0),
            'completion_tokens' => (int) ($aggregate->completion_tokens ?? 0),
            'total_tokens' => $totalTokens,
            'monthly_token_limit' => $monthlyLimit,
            'tokens_remaining' => max(0, $monthlyLimit - $totalTokens),
            'avg_latency_ms' => (int) round((float) ($aggregate->avg_latency_ms ?? 0)),
            'estimated_cost_usd' => number_format((float) ($aggregate->total_cost_usd ?? 0), 6, '.', ''),
            'by_module' => $byModule,
            'by_model' => $byModel,
        ];
    }

    /**
     * @return array{0: Carbon, 1: Carbon, 2: string}
     */
    private function monthBounds(?string $month): array
    {
        if (is_string($month) && preg_match('/^\d{4}-\d{2}$/', trim($month)) === 1) {
            $parsed = Carbon::createFromFormat('Y-m', trim($month));
            if ($parsed instanceof Carbon) {
                return [$parsed->copy()->startOfMonth(), $parsed->copy()->endOfMonth(), $parsed->format('Y-m')];
            }
        }

        $now = Carbon::now();

        return [$now->copy()->startOfMonth(), $now->copy()->endOfMonth(), $now->format('Y-m')];
    }

    private function resolveCurrentUserId(): ?int
    {
        $user = auth('sanctum')->user() ?? auth()->user();
        if ($user !== null && is_numeric($user->getAuthIdentifier())) {
            return (int) $user->getAuthIdentifier();
        }

        return null;
    }
}
