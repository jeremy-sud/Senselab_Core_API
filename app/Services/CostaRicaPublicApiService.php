<?php

declare(strict_types=1);

namespace App\Services;

use App\Services\CostaRica\HaciendaCatalogAndRateClient;
use App\Services\CostaRica\RecopePublicApiClient;
use App\Services\Http\ExternalApiCircuitBreaker;
use Carbon\Carbon;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Fachada centralizada para APIs públicas oficiales de Costa Rica (FASE 56 / FASE 61.4).
 *
 * Delega CAByS, tipo de cambio y regímenes especiales a `HaciendaCatalogAndRateClient`,
 * precios de combustible a `RecopePublicApiClient`, y mantiene consultas directas de
 * contribuyentes (`/fe/ae`) y exoneraciones fail-closed (`/fe/ex`).
 */
class CostaRicaPublicApiService
{
    private const string CIRCUIT_HACIENDA = 'hacienda';

    private readonly ExternalApiCircuitBreaker $circuitBreaker;

    private readonly HaciendaCatalogAndRateClient $catalogAndRateClient;

    private readonly RecopePublicApiClient $recopeClient;

    public function __construct(
        ?ExternalApiCircuitBreaker $circuitBreaker = null,
        ?HaciendaCatalogAndRateClient $catalogAndRateClient = null,
        ?RecopePublicApiClient $recopeClient = null,
    ) {
        $this->circuitBreaker = $circuitBreaker ?? new ExternalApiCircuitBreaker();
        $this->catalogAndRateClient = $catalogAndRateClient ?? new HaciendaCatalogAndRateClient($this->circuitBreaker);
        $this->recopeClient = $recopeClient ?? new RecopePublicApiClient($this->circuitBreaker);
    }

    public function normalizarIdentificacion(string $identificacion): string
    {
        return preg_replace('/\D+/', '', trim($identificacion)) ?? '';
    }

    /**
     * Consultar información tributaria de un contribuyente en Hacienda (/fe/ae).
     *
     * @return array<string, mixed>
     */
    public function consultarContribuyente(string $identificacion, bool $forzarRefresco = false): array
    {
        $cleanId = $this->normalizarIdentificacion($identificacion);
        if ($cleanId === '') {
            return [
                'found' => false,
                'status' => 422,
                'message' => 'Identificación inválida',
                'data' => null,
            ];
        }

        $cacheKey = "cr_api:contribuyente:{$cleanId}";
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
                'message' => 'API pública de Hacienda suspendida temporalmente por Circuit Breaker.',
                'data' => null,
            ];
        }

        try {
            $response = $this->client()->get($this->haciendaUrl('fe/ae'), [
                'identificacion' => $cleanId,
            ]);

            if ($response->status() === 404) {
                $this->circuitBreaker->recordSuccess(self::CIRCUIT_HACIENDA);

                return [
                    'found' => false,
                    'status' => 404,
                    'message' => 'Contribuyente no encontrado en Hacienda',
                    'data' => null,
                ];
            }

            if (! $response->successful()) {
                $this->circuitBreaker->recordFailure(self::CIRCUIT_HACIENDA);

                return [
                    'found' => false,
                    'status' => 502,
                    'message' => 'El servicio público de Hacienda no está disponible temporalmente',
                    'upstream_status' => $response->status(),
                    'data' => null,
                ];
            }

            $this->circuitBreaker->recordSuccess(self::CIRCUIT_HACIENDA);

            /** @var array<string, mixed> $payload */
            $payload = $response->json() ?? [];
            $situacion = is_array($payload['situacion'] ?? null) ? $payload['situacion'] : [];
            $regimen = is_array($payload['regimen'] ?? null) ? $payload['regimen'] : [];
            $actividades = is_array($payload['actividades'] ?? null) ? $payload['actividades'] : [];

            $normalized = [
                'found' => true,
                'status' => 200,
                'cached' => false,
                'fuente' => 'Ministerio de Hacienda CR (/fe/ae)',
                'data' => [
                    'identificacion' => $cleanId,
                    'nombre' => (string) ($payload['nombre'] ?? ''),
                    'tipo_identificacion' => (string) ($payload['tipoIdentificacion'] ?? ''),
                    'regimen' => [
                        'codigo' => $regimen['codigo'] ?? null,
                        'descripcion' => (string) ($regimen['descripcion'] ?? ''),
                    ],
                    'situacion' => [
                        'estado' => (string) ($situacion['estado'] ?? ''),
                        'moroso' => strtoupper((string) ($situacion['moroso'] ?? 'NO')) === 'SI',
                        'omiso' => strtoupper((string) ($situacion['omiso'] ?? 'NO')) === 'SI',
                        'administracion_tributaria' => (string) ($situacion['administracionTributaria'] ?? ''),
                        'mensaje' => $situacion['mensaje'] ?? null,
                    ],
                    'actividades_economicas' => array_values(array_map(
                        static fn (array $act): array => [
                            'codigo' => (string) ($act['codigo'] ?? ''),
                            'descripcion' => (string) ($act['descripcion'] ?? ''),
                            'tipo' => (string) ($act['tipo'] ?? ''),
                            'estado' => (string) ($act['estado'] ?? ''),
                        ],
                        array_filter($actividades, 'is_array')
                    )),
                ],
            ];

            $ttl = (int) config('costa_rica_apis.hacienda.cache_ttl.contribuyente', 86400);
            Cache::put($cacheKey, $normalized, $ttl);

            return $normalized;
        } catch (\Throwable $e) {
            $this->circuitBreaker->recordFailure(self::CIRCUIT_HACIENDA);
            Log::warning('Error consultando contribuyente en Hacienda', [
                'identificacion' => $cleanId,
                'error' => $e->getMessage(),
            ]);

            return [
                'found' => false,
                'status' => 503,
                'message' => 'No se pudo conectar con la API pública de Hacienda',
                'data' => null,
            ];
        }
    }

    /**
     * Validar una autorización de exoneración tributaria en Hacienda (/fe/ex).
     * Política fail-closed: si `fechaVencimiento` no está presente o es inválida, `vigente = false`.
     *
     * @return array<string, mixed>
     */
    public function consultarExoneracion(string $autorizacion, bool $forzarRefresco = false): array
    {
        $cleanAuth = strtoupper(trim($autorizacion));
        $cacheKey = "cr_api:exoneracion:{$cleanAuth}";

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
                'message' => 'API pública de exoneraciones de Hacienda suspendida temporalmente por Circuit Breaker.',
                'data' => null,
            ];
        }

        try {
            $response = $this->client()->get($this->haciendaUrl('fe/ex'), [
                'autorizacion' => $cleanAuth,
            ]);

            if ($response->status() === 404) {
                $this->circuitBreaker->recordSuccess(self::CIRCUIT_HACIENDA);

                return [
                    'found' => false,
                    'status' => 404,
                    'message' => 'Autorización de exoneración no encontrada en Hacienda',
                    'data' => null,
                ];
            }

            if (! $response->successful()) {
                $this->circuitBreaker->recordFailure(self::CIRCUIT_HACIENDA);

                return [
                    'found' => false,
                    'status' => 502,
                    'message' => 'Error al consultar exoneración en Hacienda',
                    'upstream_status' => $response->status(),
                    'data' => null,
                ];
            }

            $this->circuitBreaker->recordSuccess(self::CIRCUIT_HACIENDA);

            /** @var array<string, mixed> $payload */
            $payload = $response->json() ?? [];
            $fechaEmision = $payload['fechaEmision'] ?? null;
            $fechaVencimiento = $payload['fechaVencimiento'] ?? null;

            $vigente = false;
            if (is_string($fechaVencimiento) && trim($fechaVencimiento) !== '') {
                try {
                    $vencimiento = Carbon::parse($fechaVencimiento);
                    $vigente = $vencimiento->copy()->endOfDay()->isFuture() || $vencimiento->isToday();
                } catch (\Throwable) {
                    $vigente = false;
                }
            }

            $tipoDoc = is_array($payload['tipoDocumento'] ?? null) ? $payload['tipoDocumento'] : [];
            $cabysList = is_array($payload['cabys'] ?? null) ? array_values($payload['cabys']) : [];

            $normalized = [
                'found' => true,
                'status' => 200,
                'cached' => false,
                'fuente' => 'Ministerio de Hacienda CR (/fe/ex)',
                'data' => [
                    'numero_documento' => (string) ($payload['numeroDocumento'] ?? $cleanAuth),
                    'identificacion_beneficiario' => (string) ($payload['identificacion'] ?? ''),
                    'porcentaje_exoneracion' => (float) ($payload['porcentajeExoneracion'] ?? 0),
                    'fecha_emision' => $fechaEmision,
                    'fecha_vencimiento' => $fechaVencimiento,
                    'vigente' => $vigente,
                    'nombre_institucion' => (string) ($payload['nombreInstitucion'] ?? ''),
                    'tipo_documento' => [
                        'codigo' => $tipoDoc['codigo'] ?? null,
                        'descripcion' => (string) ($tipoDoc['descripcion'] ?? ''),
                    ],
                    'cabys_autorizados' => $cabysList,
                ],
            ];

            $ttl = (int) config('costa_rica_apis.hacienda.cache_ttl.exoneracion', 3600);
            Cache::put($cacheKey, $normalized, $ttl);

            return $normalized;
        } catch (\Throwable $e) {
            $this->circuitBreaker->recordFailure(self::CIRCUIT_HACIENDA);
            Log::warning('Error consultando exoneración en Hacienda', [
                'autorizacion' => $cleanAuth,
                'error' => $e->getMessage(),
            ]);

            return [
                'found' => false,
                'status' => 503,
                'message' => 'No se pudo conectar con la API pública de exoneraciones de Hacienda',
                'data' => null,
            ];
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function consultarTipoCambio(bool $forzarRefresco = false): array
    {
        return $this->catalogAndRateClient->consultarTipoCambio($forzarRefresco);
    }

    /**
     * @return array<string, mixed>
     */
    public function sincronizarTipoCambio(bool $forzarRefresco = true): array
    {
        return $this->catalogAndRateClient->sincronizarTipoCambio($forzarRefresco);
    }

    /**
     * @return array<string, mixed>
     */
    public function consultarCabys(?string $query = null, ?string $codigo = null, int $top = 15, bool $sincronizarLocal = false): array
    {
        return $this->catalogAndRateClient->consultarCabys($query, $codigo, $top, $sincronizarLocal);
    }

    /**
     * @return array<string, mixed>
     */
    public function consultarPreciosCombustible(string $tipo = 'consumidor', bool $forzarRefresco = false): array
    {
        return $this->recopeClient->consultarPreciosCombustible($tipo, $forzarRefresco);
    }

    /**
     * @return array<string, mixed>
     */
    public function consultarRegimenEspecial(string $tipo, string $identificacion, bool $forzarRefresco = false): array
    {
        return $this->catalogAndRateClient->consultarRegimenEspecial(
            $tipo,
            $this->normalizarIdentificacion($identificacion),
            $forzarRefresco
        );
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
