<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Ruta;
use App\Services\Http\ExternalApiCircuitBreaker;
use App\Support\AppVersion;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Conector para servicios de datos abiertos de ARESEP Costa Rica (Intendencia de Transporte).
 * - PliegoTarifario.svc (tarifas oficiales reguladas de autobuses)
 * - Autobus.svc (paradas y trazado oficial de rutas)
 *
 * Endurecimiento FASE 56 (DOM-14):
 * - Parseo decimal costarricense seguro (`parseFloat("450,00") === '450.00'`, `"₡1.250,50" === '1250.50'`).
 * - Matching exacto de `codigo_ruta` / `descripcion_ruta` en auditoría tarifaria (sin fuzzy fallback).
 * - Circuit Breaker compartido (`aresep`) + connectTimeout(3).
 */
class AresepTransportService
{
    private const string CIRCUIT_SERVICE = 'aresep';

    private readonly ExternalApiCircuitBreaker $circuitBreaker;

    public function __construct(?ExternalApiCircuitBreaker $circuitBreaker = null)
    {
        $this->circuitBreaker = $circuitBreaker ?? new ExternalApiCircuitBreaker();
    }

    /**
     * Consultar pliego tarifario oficial vigente de autobuses en ARESEP.
     *
     * @return array<string, mixed>
     */
    public function obtenerPliegoTarifario(
        ?string $filtroRuta = null,
        ?string $filtroOperador = null,
        bool $forceRefresh = false,
        int $limit = 100
    ): array {
        $loaded = $this->cargarPliegoTarifario($forceRefresh);
        if (! $loaded['ok']) {
            return [
                'found' => false,
                'status' => $loaded['status'],
                'message' => $loaded['message'],
                'circuit_open' => $loaded['circuit_open'],
                'data' => [],
                'total' => 0,
                'fuente' => 'ARESEP Costa Rica (PliegoTarifario.svc)',
            ];
        }

        $filtered = $this->filtrarTarifas($loaded['rows'], $filtroRuta, $filtroOperador);
        $totalFiltrado = count($filtered);
        $limit = max(1, min($limit, 500));

        return [
            'found' => true,
            'status' => 200,
            'cached' => $loaded['cached'],
            'fuente' => 'ARESEP Costa Rica (PliegoTarifario.svc)',
            'total' => $totalFiltrado,
            'data' => array_slice($filtered, 0, $limit),
        ];
    }

    /**
     * Consultar paradas y trazado oficial de autobuses en ARESEP (Autobus.svc).
     *
     * @return array<string, mixed>
     */
    public function obtenerParadasAutobus(
        ?string $filtroRuta = null,
        bool $forceRefresh = false,
        int $limit = 100
    ): array {
        $baseUrl = (string) config('costa_rica_apis.aresep.base_url');
        $path = (string) config('costa_rica_apis.aresep.autobus_path');
        $ttl = (int) config('costa_rica_apis.aresep.cache_ttl', 43200);
        $cacheKey = 'cr_public_api:aresep:paradas_autobus';

        $cached = false;
        /** @var array<int, array<string, mixed>>|null $rows */
        $rows = ! $forceRefresh ? Cache::get($cacheKey) : null;

        if (is_array($rows)) {
            $cached = true;
        } else {
            $response = $this->fetchJsonArray("{$baseUrl}{$path}", 'ARESEP Autobus');
            if (! $response['ok']) {
                return [
                    'found' => false,
                    'status' => $response['status'],
                    'message' => $response['message'],
                    'circuit_open' => $response['circuit_open'],
                    'data' => [],
                    'total' => 0,
                    'fuente' => 'ARESEP Costa Rica (Autobus.svc)',
                ];
            }

            $rows = array_values(array_filter(
                array_map(fn (mixed $item): ?array => is_array($item) ? $this->normalizarParada($item) : null, $response['items']),
                static fn (?array $item): bool => $item !== null
            ));

            Cache::put($cacheKey, $rows, $ttl);
        }

        $filtered = $rows;
        if ($filtroRuta !== null && trim($filtroRuta) !== '') {
            $needle = mb_strtolower(trim($filtroRuta));
            $filtered = array_values(array_filter(
                $rows,
                static fn (array $row): bool => str_contains(mb_strtolower((string) ($row['codigo_ruta'] ?? '')), $needle)
                    || str_contains(mb_strtolower((string) ($row['descripcion_ruta'] ?? '')), $needle)
                    || str_contains(mb_strtolower((string) ($row['nombre_parada'] ?? '')), $needle)
            ));
        }

        $limit = max(1, min($limit, 500));

        return [
            'found' => true,
            'status' => 200,
            'cached' => $cached,
            'fuente' => 'ARESEP Costa Rica (Autobus.svc)',
            'total' => count($filtered),
            'data' => array_slice($filtered, 0, $limit),
        ];
    }

    /**
     * Auditar la tarifa_base configurada en una Ruta del ERP contra el pliego oficial de ARESEP.
     *
     * Exige coincidencia exacta por `codigo_ruta` cuando se especifica `codigo_ruta_aresep`
     * (evitando que `'40'` coincida falsamente con `'400'`), o coincidencia exacta por
     * `codigo_ruta`/`descripcion_ruta` contra el nombre de la ruta sin fallbacks difusos por destino.
     *
     * @return array<string, mixed>
     */
    public function auditarTarifaRuta(
        Ruta $ruta,
        ?string $codigoRutaAresep = null,
        bool $forceRefresh = false
    ): array {
        $loaded = $this->cargarPliegoTarifario($forceRefresh);

        if (! $loaded['ok']) {
            return [
                'found' => false,
                'status' => $loaded['status'],
                'message' => $loaded['message'],
                'circuit_open' => $loaded['circuit_open'],
                'ruta' => $this->resumenRuta($ruta),
            ];
        }

        $rows = $loaded['rows'];
        $coincidencias = [];

        if ($codigoRutaAresep !== null && trim($codigoRutaAresep) !== '') {
            $codigoTarget = mb_strtolower(trim($codigoRutaAresep));
            $coincidencias = array_values(array_filter(
                $rows,
                static fn (array $row): bool => mb_strtolower(trim((string) ($row['codigo_ruta'] ?? ''))) === $codigoTarget
            ));
        } else {
            $nombreTarget = mb_strtolower(trim((string) ($ruta->nombre ?? '')));
            if ($nombreTarget !== '') {
                $coincidencias = array_values(array_filter(
                    $rows,
                    static fn (array $row): bool => mb_strtolower(trim((string) ($row['codigo_ruta'] ?? ''))) === $nombreTarget
                        || mb_strtolower(trim((string) ($row['descripcion_ruta'] ?? ''))) === $nombreTarget
                ));
            }
        }

        if ($coincidencias === []) {
            return [
                'found' => false,
                'status' => 404,
                'message' => 'No se encontraron tarifas oficiales en ARESEP que coincidan exactamente con esta ruta.',
                'ruta' => $this->resumenRuta($ruta),
                'fuente' => 'ARESEP Costa Rica (PliegoTarifario.svc)',
            ];
        }

        $tarifaOficial = $coincidencias[0];
        $tarifaErp = (float) ($ruta->tarifa_base ?? 0);
        $tarifaAresep = (float) ($tarifaOficial['tarifa_regular'] ?? 0);

        $erpStr = self::parseFloat($tarifaErp, 2);
        $aresepStr = self::parseFloat($tarifaAresep, 2);
        $diferenciaCrc = (float) bcsub($erpStr, $aresepStr, 2);

        $diferenciaPct = 0.0;
        if (bccomp($aresepStr, '0.00', 2) > 0) {
            $ratio = bcdiv(bcsub($erpStr, $aresepStr, 4), $aresepStr, 6);
            $diferenciaPct = (float) bcmul($ratio, '100', 2);
        }

        $cumple = bccomp($aresepStr, '0.00', 2) <= 0 ? true : bccomp($erpStr, $aresepStr, 2) <= 0;

        return [
            'found' => true,
            'status' => 200,
            'fuente' => 'ARESEP Costa Rica (PliegoTarifario.svc)',
            'ruta' => $this->resumenRuta($ruta),
            'auditoria' => [
                'cumple_regulacion' => $cumple,
                'estado_auditoria' => $cumple ? 'conforme' : 'excede_tarifa_autorizada',
                'tarifa_erp_crc' => round($tarifaErp, 2),
                'tarifa_autorizada_aresep_crc' => round($tarifaAresep, 2),
                'diferencia_crc' => round($diferenciaCrc, 2),
                'diferencia_porcentaje' => round($diferenciaPct, 2),
                'tarifa_referencia_aresep' => $tarifaOficial,
                'coincidencias_encontradas' => count($coincidencias),
            ],
        ];
    }

    /**
     * Parsea valores numéricos en formato costarricense/internacional retornando un
     * string decimal exacto con precisión fija (sin multiplicar x100 montos como "450,00").
     *
     * Ejemplos:
     * - parseFloat("450,00")      === "450.00"
     * - parseFloat("₡1.250,50")   === "1250.50"
     * - parseFloat("1,250.50")    === "1250.50"
     * - parseFloat("1,250")       === "1250.00"
     * - parseFloat("9,932567", 6) === "9.932567"
     *
     * @return numeric-string
     */
    public static function parseFloat(mixed $value, int $scale = 2): string
    {
        $safeScale = max(0, min($scale, 8));

        if (is_int($value) || is_float($value)) {
            return number_format((float) $value, $safeScale, '.', '');
        }

        if (! is_string($value)) {
            return number_format(0.0, $safeScale, '.', '');
        }

        // Eliminar símbolo de colón, dólar, espacios y espacios no separables (NBSP)
        $clean = str_replace(['₡', '$', '¢', "\xC2\xA0", ' '], '', trim($value));
        if ($clean === '') {
            return number_format(0.0, $safeScale, '.', '');
        }

        $hasComma = str_contains($clean, ',');
        $hasDot = str_contains($clean, '.');

        if ($hasComma && $hasDot) {
            $lastComma = strrpos($clean, ',');
            $lastDot = strrpos($clean, '.');

            if ($lastComma !== false && $lastDot !== false && $lastComma > $lastDot) {
                // Formato europeo/CR: 1.250,50 -> 1250.50
                $clean = str_replace('.', '', $clean);
                $clean = str_replace(',', '.', $clean);
            } else {
                // Formato anglosajón: 1,250.50 -> 1250.50
                $clean = str_replace(',', '', $clean);
            }
        } elseif ($hasComma) {
            $commaCount = substr_count($clean, ',');
            if ($commaCount > 1) {
                // Múltiples comas = separadores de miles (ej: 1,250,000)
                $clean = str_replace(',', '', $clean);
            } else {
                [$intPart, $decPart] = explode(',', $clean, 2);
                $intDigits = ltrim($intPart, '+-');

                // En Costa Rica la coma es separador decimal ("450,00", "9,932567", "0,500");
                // solo interpretamos como separador de miles si tiene exactamente 3 dígitos
                // tras la coma con prefijo entero no cero de 1..3 dígitos (ej: "1,250").
                if (strlen($decPart) === 3 && ctype_digit($decPart) && $intDigits !== '' && $intDigits !== '0' && strlen($intDigits) <= 3 && ctype_digit($intDigits)) {
                    $clean = $intPart . $decPart;
                } else {
                    $clean = $intPart . '.' . $decPart;
                }
            }
        }

        if (! is_numeric($clean)) {
            return number_format(0.0, $safeScale, '.', '');
        }

        return number_format((float) $clean, $safeScale, '.', '');
    }

    /**
     * @return array{ok: bool, status: int, message: string, cached: bool, circuit_open: bool, rows: array<int, array<string, mixed>>}
     */
    private function cargarPliegoTarifario(bool $forceRefresh): array
    {
        $baseUrl = (string) config('costa_rica_apis.aresep.base_url');
        $path = (string) config('costa_rica_apis.aresep.pliego_path');
        $ttl = (int) config('costa_rica_apis.aresep.cache_ttl', 43200);
        $cacheKey = 'cr_public_api:aresep:pliego_tarifario';

        if (! $forceRefresh) {
            /** @var array<int, array<string, mixed>>|null $rows */
            $rows = Cache::get($cacheKey);
            if (is_array($rows)) {
                return [
                    'ok' => true,
                    'status' => 200,
                    'message' => 'OK',
                    'cached' => true,
                    'circuit_open' => false,
                    'rows' => $rows,
                ];
            }
        }

        $response = $this->fetchJsonArray("{$baseUrl}{$path}", 'ARESEP PliegoTarifario');
        if (! $response['ok']) {
            return [
                'ok' => false,
                'status' => $response['status'],
                'message' => $response['message'],
                'cached' => false,
                'circuit_open' => $response['circuit_open'],
                'rows' => [],
            ];
        }

        $rows = array_values(array_filter(
            array_map(fn (mixed $item): ?array => is_array($item) ? $this->normalizarTarifa($item) : null, $response['items']),
            static fn (?array $item): bool => $item !== null
        ));

        Cache::put($cacheKey, $rows, $ttl);

        return [
            'ok' => true,
            'status' => 200,
            'message' => 'OK',
            'cached' => false,
            'circuit_open' => false,
            'rows' => $rows,
        ];
    }

    /**
     * @param array<int, array<string, mixed>> $rows
     * @return array<int, array<string, mixed>>
     */
    private function filtrarTarifas(array $rows, ?string $filtroRuta, ?string $filtroOperador): array
    {
        return array_values(array_filter($rows, static function (array $row) use ($filtroRuta, $filtroOperador): bool {
            if ($filtroRuta !== null && trim($filtroRuta) !== '') {
                $needle = mb_strtolower(trim($filtroRuta));
                $matchRuta = str_contains(mb_strtolower((string) ($row['codigo_ruta'] ?? '')), $needle)
                    || str_contains(mb_strtolower((string) ($row['descripcion_ruta'] ?? '')), $needle)
                    || str_contains(mb_strtolower((string) ($row['ramal'] ?? '')), $needle);
                if (! $matchRuta) {
                    return false;
                }
            }

            if ($filtroOperador !== null && trim($filtroOperador) !== '') {
                $needleOp = mb_strtolower(trim($filtroOperador));
                if (! str_contains(mb_strtolower((string) ($row['operador'] ?? '')), $needleOp)) {
                    return false;
                }
            }

            return true;
        }));
    }

    /**
     * @param array<string, mixed> $item
     * @return array<string, mixed>
     */
    private function normalizarTarifa(array $item): array
    {
        return [
            'codigo_ruta' => trim((string) ($item['CodigoRuta'] ?? $item['Ruta'] ?? $item['codigo_ruta'] ?? '')),
            'descripcion_ruta' => trim((string) ($item['DescripcionRuta'] ?? $item['Descripcion'] ?? $item['NombreRuta'] ?? $item['descripcion_ruta'] ?? '')),
            'ramal' => trim((string) ($item['Ramal'] ?? $item['DescripcionRamal'] ?? $item['ramal'] ?? '')),
            'operador' => trim((string) ($item['Operador'] ?? $item['NombreOperador'] ?? $item['Empresa'] ?? $item['operador'] ?? '')),
            'tarifa_regular' => (float) self::parseFloat($item['TarifaRegular'] ?? $item['Tarifa'] ?? $item['MontoTarifa'] ?? $item['tarifa_regular'] ?? 0, 2),
            'tarifa_adulto_mayor' => (float) self::parseFloat($item['TarifaAdultoMayor'] ?? $item['tarifa_adulto_mayor'] ?? 0, 2),
            'vigencia' => trim((string) ($item['FechaVigencia'] ?? $item['Rige'] ?? $item['vigencia'] ?? '')),
            'resolucion' => trim((string) ($item['Resolucion'] ?? $item['NumeroResolucion'] ?? $item['resolucion'] ?? '')),
        ];
    }

    /**
     * @param array<string, mixed> $item
     * @return array<string, mixed>
     */
    private function normalizarParada(array $item): array
    {
        return [
            'codigo_ruta' => trim((string) ($item['CodigoRuta'] ?? $item['Ruta'] ?? $item['codigo_ruta'] ?? '')),
            'descripcion_ruta' => trim((string) ($item['DescripcionRuta'] ?? $item['NombreRuta'] ?? $item['descripcion_ruta'] ?? '')),
            'nombre_parada' => trim((string) ($item['NombreParada'] ?? $item['Parada'] ?? $item['Descripcion'] ?? $item['nombre_parada'] ?? '')),
            'provincia' => trim((string) ($item['Provincia'] ?? $item['provincia'] ?? '')),
            'canton' => trim((string) ($item['Canton'] ?? $item['canton'] ?? '')),
            'distrito' => trim((string) ($item['Distrito'] ?? $item['distrito'] ?? '')),
            'latitud' => (float) self::parseFloat($item['Latitud'] ?? $item['latitud'] ?? 0, 6),
            'longitud' => (float) self::parseFloat($item['Longitud'] ?? $item['longitud'] ?? 0, 6),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function resumenRuta(Ruta $ruta): array
    {
        return [
            'id' => $ruta->id,
            'nombre' => $ruta->nombre,
            'origen' => $ruta->origen,
            'destino' => $ruta->destino,
            'tarifa_base' => (float) ($ruta->tarifa_base ?? 0),
        ];
    }

    /**
     * @return array{ok: bool, status: int, message: string, circuit_open: bool, items: array<int, mixed>}
     */
    private function fetchJsonArray(string $url, string $context): array
    {
        if ($this->circuitBreaker->isOpen(self::CIRCUIT_SERVICE)) {
            return [
                'ok' => false,
                'status' => 503,
                'message' => "Servicio {$context} suspendido temporalmente por Circuit Breaker.",
                'circuit_open' => true,
                'items' => [],
            ];
        }

        try {
            $response = $this->httpClient()->get($url);

            if (! $response->successful()) {
                $this->circuitBreaker->recordFailure(self::CIRCUIT_SERVICE);

                return [
                    'ok' => false,
                    'status' => 502,
                    'message' => "{$context} respondió HTTP {$response->status()}",
                    'circuit_open' => false,
                    'items' => [],
                ];
            }

            $json = $response->json();
            if (! is_array($json)) {
                $this->circuitBreaker->recordFailure(self::CIRCUIT_SERVICE);

                return [
                    'ok' => false,
                    'status' => 502,
                    'message' => "{$context} devolvió un payload no JSON válido",
                    'circuit_open' => false,
                    'items' => [],
                ];
            }

            $this->circuitBreaker->recordSuccess(self::CIRCUIT_SERVICE);
            $items = $this->unwrapWcfCollection($json);

            return [
                'ok' => true,
                'status' => 200,
                'message' => 'OK',
                'circuit_open' => false,
                'items' => $items,
            ];
        } catch (Throwable $e) {
            $this->circuitBreaker->recordFailure(self::CIRCUIT_SERVICE);
            Log::warning("Error consultando {$context}", ['url' => $url, 'error' => $e->getMessage()]);

            return [
                'ok' => false,
                'status' => 503,
                'message' => "Servicio {$context} temporalmente no disponible",
                'circuit_open' => false,
                'items' => [],
            ];
        }
    }

    /**
     * Desenvuelve respuestas WCF/OData ({d: [...]}, {Obtener...Result: [...]}) o arreglos planos.
     *
     * @param array<mixed, mixed> $payload
     * @return array<int, mixed>
     */
    private function unwrapWcfCollection(array $payload): array
    {
        if (array_is_list($payload)) {
            return $payload;
        }

        foreach ($payload as $value) {
            if (is_array($value) && array_is_list($value)) {
                return $value;
            }
            if (is_array($value) && isset($value['results']) && is_array($value['results'])) {
                return array_values($value['results']);
            }
        }

        return [];
    }

    private function httpClient(): PendingRequest
    {
        $timeout = (int) config('costa_rica_apis.timeout', 8);
        $retries = (int) config('costa_rica_apis.retries', 2);
        $retryDelay = (int) config('costa_rica_apis.retry_delay_ms', 250);

        return Http::connectTimeout(3)
            ->timeout($timeout)
            ->retry($retries, $retryDelay, null, false)
            ->acceptJson()
            ->withHeaders(['User-Agent' => AppVersion::userAgent(includeUrl: true)]);
    }
}
