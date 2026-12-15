<?php

declare(strict_types=1);

namespace App\Services\Http;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

/**
 * Circuit Breaker compartido (respaldado por Redis/Cache) para integraciones
 * HTTP externas de Costa Rica (BCCR, ARESEP, Ministerio de Hacienda, RECOPE).
 *
 * Previene tormentas de reintentos y degradación en cascada de workers PHP
 * cuando un servicio público externo sufre indisponibilidad (FASE 56 — DOM-14).
 */
class ExternalApiCircuitBreaker
{
    private const int DEFAULT_FAILURE_THRESHOLD = 5;
    private const int DEFAULT_COOLDOWN_SECONDS = 60;
    private const int DEFAULT_FAILURE_WINDOW_SECONDS = 300;

    public function isOpen(string $service): bool
    {
        return (bool) Cache::get($this->openKey($service), false);
    }

    public function recordSuccess(string $service): void
    {
        Cache::forget($this->failuresKey($service));
        Cache::forget($this->openKey($service));
    }

    public function recordFailure(
        string $service,
        int $threshold = self::DEFAULT_FAILURE_THRESHOLD,
        int $cooldownSeconds = self::DEFAULT_COOLDOWN_SECONDS
    ): void {
        $failKey = $this->failuresKey($service);
        $failures = (int) Cache::get($failKey, 0) + 1;
        Cache::put($failKey, $failures, self::DEFAULT_FAILURE_WINDOW_SECONDS);

        if ($failures >= max(1, $threshold)) {
            Cache::put($this->openKey($service), true, max(5, $cooldownSeconds));
            Log::warning("ExternalApiCircuitBreaker abierto para servicio '{$service}'", [
                'service' => $service,
                'failures' => $failures,
                'cooldown_seconds' => $cooldownSeconds,
            ]);
        }
    }

    public function reset(string $service): void
    {
        Cache::forget($this->failuresKey($service));
        Cache::forget($this->openKey($service));
    }

    public function failureCount(string $service): int
    {
        return (int) Cache::get($this->failuresKey($service), 0);
    }

    private function openKey(string $service): string
    {
        return 'cr_public_api:cb:' . strtolower(trim($service)) . ':open';
    }

    private function failuresKey(string $service): string
    {
        return 'cr_public_api:cb:' . strtolower(trim($service)) . ':failures';
    }
}
