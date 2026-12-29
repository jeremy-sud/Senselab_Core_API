<?php

declare(strict_types=1);

namespace App\Services\CostaRica;

use App\Models\Cabys;
use App\Models\TipoCambioHistorial;
use App\Services\Http\ExternalApiCircuitBreaker;
use Carbon\Carbon;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Cliente para endpoints de indicadores cambiarios, catálogo CAByS y regímenes especiales de Hacienda CR (FASE 61.4).
 */
class HaciendaCatalogAndRateClient
{
    private const string CIRCUIT_HACIENDA = 'hacienda';

    private readonly ExternalApiCircuitBreaker $circuitBreaker;

    public function __construct(?ExternalApiCircuitBreaker $circuitBreaker = null)
    {
        $this->circuitBreaker = $circuitBreaker ?? new ExternalApiCircuitBreaker();
    }

    /**
     * @return array<string, mixed>
     */
    public function consultarTipoCambio(bool $forzarRefresco = false): array
    {
        $cacheKey = 'cr_api:tipo_cambio:hoy';
        if (! $forzarRefresco) {
            /** @var array<string, mixed>|null $cached */
            $cached = Cache::get($cacheKey);
            if (is_array($cached)) {
                $cached['cached'] = true;

                return $cached;
            }
        }

        if ($this->circuitBreaker->isOpen(self::CIRCUIT_HACIENDA)) {
            return [
                'found' => false,
                'status' => 503,
                'circuit_open' => true,
                'message' => 'API pública de tipo de cambio de Hacienda suspendida temporalmente por Circuit Breaker.',
                'data' => null,
            ];
        }

        try {
            $response = $this->client()->get($this->haciendaUrl('indicadores/tc'));

            if (! $response->successful()) {
                $this->circuitBreaker->recordFailure(self::CIRCUIT_HACIENDA);

                return [
                    'found' => false,
                    'status' => 502,
                    'message' => 'No se pudo obtener el tipo de cambio oficial desde Hacienda',
                    'upstream_status' => $response->status(),
                    'data' => null,
                ];
            }

            $this->circuitBreaker->recordSuccess(self::CIRCUIT_HACIENDA);

            /** @var array<string, mixed> $payload */
            $payload = $response->json() ?? [];
            $dolar = is_array($payload['dolar'] ?? null) ? $payload['dolar'] : [];
            $compra = is_array($dolar['compra'] ?? null) ? $dolar['compra'] : [];
            $venta = is_array($dolar['venta'] ?? null) ? $dolar['venta'] : [];
            $euro = is_array($payload['euro'] ?? null) ? $payload['euro'] : [];

            $fechaDolar = (string) ($venta['fecha'] ?? $compra['fecha'] ?? now()->toDateString());
            $fechaEuro = (string) ($euro['fecha'] ?? $fechaDolar);

            $normalized = [
                'found' => true,
                'status' => 200,
                'cached' => false,
                'fuente' => 'Ministerio de Hacienda / BCCR (/indicadores/tc)',
                'data' => [
                    'usd' => [
                        'fecha' => $fechaDolar,
                        'compra' => (float) ($compra['valor'] ?? 0),
                        'venta' => (float) ($venta['valor'] ?? 0),
                    ],
                    'eur' => [
                        'fecha' => $fechaEuro,
                        'dolares' => (float) ($euro['dolares'] ?? 0),
                        'colones' => (float) ($euro['colones'] ?? 0),
                    ],
                ],
            ];

            $ttl = (int) config('costa_rica_apis.hacienda.cache_ttl.tipo_cambio', 1800);
            Cache::put($cacheKey, $normalized, $ttl);

            return $normalized;
        } catch (\Throwable $e) {
            $this->circuitBreaker->recordFailure(self::CIRCUIT_HACIENDA);
            Log::warning('Error consultando tipo de cambio en Hacienda', [
                'error' => $e->getMessage(),
            ]);

            return [
                'found' => false,
                'status' => 503,
                'message' => 'No se pudo conectar con la API pública de tipo de cambio de Hacienda',
                'data' => null,
            ];
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function sincronizarTipoCambio(bool $forzarRefresco = true): array
    {
        $resultado = $this->consultarTipoCambio($forzarRefresco);
        if (! ($resultado['found'] ?? false) || ! is_array($resultado['data'] ?? null)) {
            return $resultado;
        }

        $data = $resultado['data'];
        $usd = is_array($data['usd'] ?? null) ? $data['usd'] : [];
        $eur = is_array($data['eur'] ?? null) ? $data['eur'] : [];

        $sincronizados = DB::transaction(static function () use ($usd, $eur): array {
            $records = [];
            $rowsToUpsert = [];
            $ahora = now();

            $fechaUsd = null;
            if (($usd['compra'] ?? 0) > 0 && ($usd['venta'] ?? 0) > 0) {
                $fechaUsd = Carbon::parse((string) $usd['fecha'])->toDateString();
                $rowsToUpsert[] = [
                    'fecha' => $fechaUsd,
                    'moneda_origen' => 'USD',
                    'moneda_destino' => 'CRC',
                    'tasa_compra' => (float) $usd['compra'],
                    'tasa_venta' => (float) $usd['venta'],
                    'fuente' => 'Hacienda/BCCR',
                    'creado_en' => $ahora,
                ];
            }

            $fechaEur = null;
            if (($eur['colones'] ?? 0) > 0) {
                $fechaEur = Carbon::parse((string) $eur['fecha'])->toDateString();
                $eurColones = (float) $eur['colones'];
                $rowsToUpsert[] = [
                    'fecha' => $fechaEur,
                    'moneda_origen' => 'EUR',
                    'moneda_destino' => 'CRC',
                    'tasa_compra' => $eurColones,
                    'tasa_venta' => $eurColones,
                    'fuente' => 'Hacienda/BCCR',
                    'creado_en' => $ahora,
                ];
            }

            if ($rowsToUpsert !== []) {
                TipoCambioHistorial::upsert(
                    $rowsToUpsert,
                    ['fecha', 'moneda_origen', 'moneda_destino'],
                    ['tasa_compra', 'tasa_venta', 'fuente']
                );
            }

            if ($fechaUsd !== null) {
                $usdRecord = TipoCambioHistorial::whereDate('fecha', $fechaUsd)
                    ->where('moneda_origen', 'USD')
                    ->where('moneda_destino', 'CRC')
                    ->first();
                if ($usdRecord !== null) {
                    $records['USD'] = $usdRecord->toArray();
                }
            }

            if ($fechaEur !== null) {
                $eurRecord = TipoCambioHistorial::whereDate('fecha', $fechaEur)
                    ->where('moneda_origen', 'EUR')
                    ->where('moneda_destino', 'CRC')
                    ->first();
                if ($eurRecord !== null) {
                    $records['EUR'] = $eurRecord->toArray();
                }
            }

            return $records;
        });

        return [
            'found' => true,
            'status' => 200,
            'fuente' => 'Ministerio de Hacienda / BCCR (/indicadores/tc)',
            'sincronizados' => $sincronizados,
            'total_sincronizados' => count($sincronizados),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function consultarCabys(?string $query = null, ?string $codigo = null, int $top = 15, bool $sincronizarLocal = false): array
    {
        $params = [];
        if ($codigo !== null && trim($codigo) !== '') {
            $params['codigo'] = preg_replace('/\D+/', '', trim($codigo)) ?? '';
        } elseif ($query !== null && trim($query) !== '') {
            $params['q'] = trim($query);
            $params['top'] = max(1, min($top, 50));
        } else {
            return [
                'found' => false,
                'status' => 422,
                'message' => 'Debe proporcionar el parámetro q o codigo',
                'data' => [],
            ];
        }

        $cacheKey = 'cr_api:cabys:' . md5(json_encode($params) ?: '');

        /** @var array<string, mixed>|null $cached */
        $cached = Cache::get($cacheKey);
        if (is_array($cached) && ! $sincronizarLocal) {
            $cached['cached'] = true;

            return $cached;
        }

        if ($this->circuitBreaker->isOpen(self::CIRCUIT_HACIENDA)) {
            return [
                'found' => false,
                'status' => 503,
                'circuit_open' => true,
                'message' => 'API pública CAByS de Hacienda suspendida temporalmente por Circuit Breaker.',
                'data' => [],
            ];
        }

        try {
            $response = $this->client()->get($this->haciendaUrl('fe/cabys'), $params);

            if (! $response->successful()) {
                $this->circuitBreaker->recordFailure(self::CIRCUIT_HACIENDA);

                return [
                    'found' => false,
                    'status' => 502,
                    'message' => 'Error al consultar el catálogo CAByS en Hacienda',
                    'upstream_status' => $response->status(),
                    'data' => [],
                ];
            }

            $this->circuitBreaker->recordSuccess(self::CIRCUIT_HACIENDA);

            $payload = $response->json();
            $rawItems = [];
            if (is_array($payload)) {
                if (isset($payload['cabys']) && is_array($payload['cabys'])) {
                    $rawItems = $payload['cabys'];
                } elseif (array_is_list($payload)) {
                    $rawItems = $payload;
                }
            }

            $items = [];
            foreach ($rawItems as $item) {
                if (! is_array($item) || empty($item['codigo'])) {
                    continue;
                }
                $items[] = [
                    'codigo' => (string) $item['codigo'],
                    'descripcion' => (string) ($item['descripcion'] ?? ''),
                    'impuesto' => (float) ($item['impuesto'] ?? 13),
                    'categorias' => is_array($item['categorias'] ?? null) ? array_values($item['categorias']) : [],
                ];
            }

            $hidratados = 0;
            if ($sincronizarLocal && $items !== []) {
                DB::transaction(static function () use ($items, &$hidratados): void {
                    foreach ($items as $item) {
                        Cabys::updateOrCreate(
                            ['codigo' => $item['codigo']],
                            [
                                'descripcion' => $item['descripcion'],
                                'impuesto_iva_predeterminado' => $item['impuesto'],
                                'activo' => true,
                                'eliminado' => false,
                            ]
                        );
                        $hidratados++;
                    }
                });
            }

            $result = [
                'found' => count($items) > 0,
                'status' => 200,
                'cached' => false,
                'fuente' => 'Ministerio de Hacienda CR (/fe/cabys)',
                'total' => count($items),
                'sincronizados_local' => $hidratados,
                'data' => $items,
            ];

            $ttl = (int) config('costa_rica_apis.hacienda.cache_ttl.cabys', 86400);
            Cache::put($cacheKey, $result, $ttl);

            return $result;
        } catch (\Throwable $e) {
            $this->circuitBreaker->recordFailure(self::CIRCUIT_HACIENDA);
            Log::warning('Error consultando CAByS en Hacienda', [
                'params' => $params,
                'error' => $e->getMessage(),
            ]);

            return [
                'found' => false,
                'status' => 503,
                'message' => 'No se pudo conectar con la API pública CAByS de Hacienda',
                'data' => [],
            ];
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function consultarRegimenEspecial(string $tipo, string $cleanId, bool $forzarRefresco = false): array
    {
        $endpoint = $tipo === 'pesca' ? 'fe/pesca' : 'fe/agropecuario';
        $cacheKey = "cr_api:regimen_especial:{$tipo}:{$cleanId}";

        if (! $forzarRefresco) {
            /** @var array<string, mixed>|null $cached */
            $cached = Cache::get($cacheKey);
            if (is_array($cached)) {
                $cached['cached'] = true;

                return $cached;
            }
        }

        if ($this->circuitBreaker->isOpen(self::CIRCUIT_HACIENDA)) {
            return [
                'found' => false,
                'status' => 503,
                'circuit_open' => true,
                'message' => "API pública de Hacienda ({$tipo}) suspendida temporalmente por Circuit Breaker.",
                'data' => null,
            ];
        }

        try {
            $response = $this->client()->get($this->haciendaUrl($endpoint), [
                'identificacion' => $cleanId,
            ]);

            if ($response->status() === 404) {
                $this->circuitBreaker->recordSuccess(self::CIRCUIT_HACIENDA);

                return [
                    'found' => false,
                    'status' => 404,
                    'message' => "Registro {$tipo} no encontrado en Hacienda",
                    'data' => null,
                ];
            }

            if (! $response->successful()) {
                $this->circuitBreaker->recordFailure(self::CIRCUIT_HACIENDA);

                return [
                    'found' => false,
                    'status' => 502,
                    'message' => "Error al consultar registro {$tipo} en Hacienda",
                    'upstream_status' => $response->status(),
                    'data' => null,
                ];
            }

            $this->circuitBreaker->recordSuccess(self::CIRCUIT_HACIENDA);

            /** @var array<string, mixed> $payload */
            $payload = $response->json() ?? [];

            $result = [
                'found' => true,
                'status' => 200,
                'cached' => false,
                'fuente' => "Ministerio de Hacienda CR (/{$endpoint})",
                'tipo' => $tipo,
                'identificacion' => $cleanId,
                'data' => $payload,
            ];

            $ttl = (int) config('costa_rica_apis.hacienda.cache_ttl.regimen_especial', 43200);
            Cache::put($cacheKey, $result, $ttl);

            return $result;
        } catch (\Throwable $e) {
            $this->circuitBreaker->recordFailure(self::CIRCUIT_HACIENDA);
            Log::warning("Error consultando registro {$tipo} en Hacienda", [
                'identificacion' => $cleanId,
                'error' => $e->getMessage(),
            ]);

            return [
                'found' => false,
                'status' => 503,
                'message' => "No se pudo conectar con la API pública de Hacienda ({$tipo})",
                'data' => null,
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

    private function haciendaUrl(string $path): string
    {
        $base = rtrim((string) config('costa_rica_apis.hacienda.base_url', 'https://api.hacienda.go.cr'), '/');

        return $base . '/' . ltrim($path, '/');
    }
}
