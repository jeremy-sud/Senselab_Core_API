<?php

declare(strict_types=1);

namespace App\Services\CostaRica;

use App\Services\Http\ExternalApiCircuitBreaker;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Cliente para la API pública oficial de RECOPE (precios de combustible consumidor/plantel — FASE 61.4).
 */
class RecopePublicApiClient
{
    private const string CIRCUIT_RECOPE = 'recope';

    private readonly ExternalApiCircuitBreaker $circuitBreaker;

    public function __construct(?ExternalApiCircuitBreaker $circuitBreaker = null)
    {
        $this->circuitBreaker = $circuitBreaker ?? new ExternalApiCircuitBreaker();
    }

    /**
     * Consultar precios oficiales vigentes de combustibles en RECOPE (/ventas/precio/consumidor|plantel).
     *
     * @return array<string, mixed>
     */
    public function consultarPreciosCombustible(string $tipo = 'consumidor', bool $forzarRefresco = false): array
    {
        $endpoint = $tipo === 'plantel' ? 'ventas/precio/plantel' : 'ventas/precio/consumidor';
        $cacheKey = "cr_api:recope:{$tipo}";

        if (! $forzarRefresco) {
            /** @var array<string, mixed>|null $cached */
            $cached = Cache::get($cacheKey);
            if (is_array($cached)) {
                $cached['cached'] = true;

                return $cached;
            }
        }

        if ($this->circuitBreaker->isOpen(self::CIRCUIT_RECOPE)) {
            return [
                'found' => false,
                'status' => 503,
                'circuit_open' => true,
                'message' => 'API pública de RECOPE suspendida temporalmente por Circuit Breaker.',
                'data' => [],
            ];
        }

        try {
            $response = $this->client()->get($this->recopeUrl($endpoint));

            if (! $response->successful()) {
                $this->circuitBreaker->recordFailure(self::CIRCUIT_RECOPE);

                return [
                    'found' => false,
                    'status' => 502,
                    'message' => 'No se pudieron obtener los precios de combustible desde RECOPE',
                    'upstream_status' => $response->status(),
                    'data' => [],
                ];
            }

            $this->circuitBreaker->recordSuccess(self::CIRCUIT_RECOPE);

            $raw = $response->json();
            $rows = is_array($raw) ? $raw : [];

            $combustibles = [];
            foreach ($rows as $row) {
                if (! is_array($row)) {
                    continue;
                }
                $combustibles[] = [
                    'id' => trim((string) ($row['id'] ?? '')),
                    'producto' => trim((string) ($row['nomprod'] ?? '')),
                    'tipo' => trim((string) ($row['tipo'] ?? '')),
                    'fecha' => trim((string) ($row['fechaupd'] ?? $row['fecha'] ?? '')),
                    'precio_total' => (float) trim((string) ($row['preciototal'] ?? '0')),
                    'precio_sin_impuesto' => (float) trim((string) ($row['precsinimp'] ?? '0')),
                    'impuesto' => (float) trim((string) ($row['impuesto'] ?? '0')),
                    'margen_promedio' => (float) trim((string) ($row['margenpromedio'] ?? '0')),
                    'moneda' => 'CRC',
                ];
            }

            $result = [
                'found' => count($combustibles) > 0,
                'status' => 200,
                'cached' => false,
                'fuente' => "RECOPE Costa Rica (/{$endpoint})",
                'total' => count($combustibles),
                'data' => $combustibles,
            ];

            $ttl = (int) config('costa_rica_apis.recope.cache_ttl', 21600);
            Cache::put($cacheKey, $result, $ttl);

            return $result;
        } catch (\Throwable $e) {
            $this->circuitBreaker->recordFailure(self::CIRCUIT_RECOPE);
            Log::warning('Error consultando precios de combustible en RECOPE', [
                'tipo' => $tipo,
                'error' => $e->getMessage(),
            ]);

            return [
                'found' => false,
                'status' => 503,
                'message' => 'No se pudo conectar con la API pública de RECOPE',
                'data' => [],
            ];
        }
    }

    private function client(): PendingRequest
    {
        $timeout = (int) config('costa_rica_apis.timeout', 8);
        $retries = (int) config('costa_rica_apis.retries', 2);
        $delayMs = (int) config('costa_rica_apis.retry_delay_ms', 250);

        return Http::acceptJson()
            ->connectTimeout(3)
            ->timeout($timeout)
            ->retry($retries, $delayMs, null, false);
    }

    private function recopeUrl(string $path): string
    {
        $base = rtrim((string) config('costa_rica_apis.recope.base_url', 'https://api.recope.go.cr'), '/');

        return $base . '/' . ltrim($path, '/');
    }
}
