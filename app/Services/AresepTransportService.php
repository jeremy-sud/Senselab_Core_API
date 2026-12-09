<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Ruta;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Conector para servicios de datos abiertos de ARESEP Costa Rica (Intendencia de Transporte).
 * - PliegoTarifario.svc (tarifas oficiales reguladas de autobuses)
 * - Autobus.svc (paradas y trazado oficial de rutas)
 */
class AresepTransportService
{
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
        $baseUrl = (string) config('costa_rica_apis.aresep.base_url');
        $path = (string) config('costa_rica_apis.aresep.pliego_path');
        $ttl = (int) config('costa_rica_apis.aresep.cache_ttl', 43200);
        $cacheKey = 'cr_public_api:aresep:pliego_tarifario';

        $cached = false;
        /** @var array<int, array<string, mixed>>|null $rows */
        $rows = !$forceRefresh ? Cache::get($cacheKey) : null;

        if (is_array($rows)) {
            $cached = true;
        } else {
            $response = $this->fetchJsonArray("{$baseUrl}{$path}", 'ARESEP PliegoTarifario');
            if (!$response['ok']) {
                return [
                    'found' => false,
                    'status' => $response['status'],
                    'message' => $response['message'],
                    'data' => [],
                    'total' => 0,
                    'fuente' => 'ARESEP Costa Rica (PliegoTarifario.svc)',
                ];
            }

            $rows = array_values(array_filter(
                array_map(fn (mixed $item): ?array => is_array($item) ? $this->normalizarTarifa($item) : null, $response['items']),
                static fn (?array $item): bool => $item !== null
            ));

            Cache::put($cacheKey, $rows, $ttl);
        }

        $filtered = $this->filtrarTarifas($rows, $filtroRuta, $filtroOperador);
        $totalFiltrado = count($filtered);
        $limit = max(1, min($limit, 500));

        return [
            'found' => true,
            'status' => 200,
            'cached' => $cached,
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
        $rows = !$forceRefresh ? Cache::get($cacheKey) : null;

        if (is_array($rows)) {
            $cached = true;
        } else {
            $response = $this->fetchJsonArray("{$baseUrl}{$path}", 'ARESEP Autobus');
            if (!$response['ok']) {
                return [
                    'found' => false,
                    'status' => $response['status'],
                    'message' => $response['message'],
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
     * @return array<string, mixed>
     */
    public function auditarTarifaRuta(
        Ruta $ruta,
        ?string $codigoRutaAresep = null,
        bool $forceRefresh = false
    ): array {
        $pliego = $this->obtenerPliegoTarifario(
            $codigoRutaAresep ?? $ruta->nombre,
            null,
            $forceRefresh,
            50
        );

        if (!($pliego['found'] ?? false)) {
            return [
                'found' => false,
                'status' => (int) ($pliego['status'] ?? 503),
                'message' => (string) ($pliego['message'] ?? 'No se pudo consultar el pliego tarifario de ARESEP.'),
                'ruta' => $this->resumenRuta($ruta),
            ];
        }

        /** @var array<int, array<string, mixed>> $coincidencias */
        $coincidencias = is_array($pliego['data'] ?? null) ? $pliego['data'] : [];

        // Si la búsqueda por nombre exacto no arrojó resultados, intentar por origen/destino
        if ($coincidencias === [] && $codigoRutaAresep === null && !empty($ruta->destino)) {
            $fallback = $this->obtenerPliegoTarifario((string) $ruta->destino, null, false, 50);
            if (is_array($fallback['data'] ?? null)) {
                $coincidencias = $fallback['data'];
            }
        }

        if ($coincidencias === []) {
            return [
                'found' => false,
                'status' => 404,
                'message' => 'No se encontraron tarifas oficiales en ARESEP que coincidan con esta ruta.',
                'ruta' => $this->resumenRuta($ruta),
                'fuente' => $pliego['fuente'] ?? 'ARESEP Costa Rica (PliegoTarifario.svc)',
            ];
        }

        $tarifaOficial = $coincidencias[0];
        $tarifaErp = (float) ($ruta->tarifa_base ?? 0);
        $tarifaAresep = (float) ($tarifaOficial['tarifa_regular'] ?? 0);

        $erpStr = number_format($tarifaErp, 2, '.', '');
        $aresepStr = number_format($tarifaAresep, 2, '.', '');
        $diferenciaCrc = (float) bcsub($erpStr, $aresepStr, 2);

        $diferenciaPct = 0.0;
        if ($tarifaAresep > 0.0) {
            $ratio = bcdiv(bcsub($erpStr, $aresepStr, 4), $aresepStr, 6);
            $diferenciaPct = (float) bcmul($ratio, '100', 2);
        }

        $cumple = $tarifaAresep <= 0.0 ? true : bccomp($erpStr, $aresepStr, 2) <= 0;

        return [
            'found' => true,
            'status' => 200,
            'fuente' => $pliego['fuente'] ?? 'ARESEP Costa Rica (PliegoTarifario.svc)',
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
                if (!$matchRuta) {
                    return false;
                }
            }

            if ($filtroOperador !== null && trim($filtroOperador) !== '') {
                $needleOp = mb_strtolower(trim($filtroOperador));
                if (!str_contains(mb_strtolower((string) ($row['operador'] ?? '')), $needleOp)) {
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
            'tarifa_regular' => $this->parseFloat($item['TarifaRegular'] ?? $item['Tarifa'] ?? $item['MontoTarifa'] ?? $item['tarifa_regular'] ?? 0),
            'tarifa_adulto_mayor' => $this->parseFloat($item['TarifaAdultoMayor'] ?? $item['tarifa_adulto_mayor'] ?? 0),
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
            'latitud' => $this->parseFloat($item['Latitud'] ?? $item['latitud'] ?? 0),
            'longitud' => $this->parseFloat($item['Longitud'] ?? $item['longitud'] ?? 0),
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
     * @return array{ok: bool, status: int, message: string, items: array<int, mixed>}
     */
    private function fetchJsonArray(string $url, string $context): array
    {
        try {
            $response = $this->httpClient()->get($url);

            if (!$response->successful()) {
                return [
                    'ok' => false,
                    'status' => 502,
                    'message' => "{$context} respondió HTTP {$response->status()}",
                    'items' => [],
                ];
            }

            $json = $response->json();
            if (!is_array($json)) {
                return [
                    'ok' => false,
                    'status' => 502,
                    'message' => "{$context} devolvió un payload no JSON válido",
                    'items' => [],
                ];
            }

            $items = $this->unwrapWcfCollection($json);

            return [
                'ok' => true,
                'status' => 200,
                'message' => 'OK',
                'items' => $items,
            ];
        } catch (Throwable $e) {
            Log::warning("Error consultando {$context}", ['url' => $url, 'error' => $e->getMessage()]);

            return [
                'ok' => false,
                'status' => 503,
                'message' => "Servicio {$context} temporalmente no disponible",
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

        return Http::timeout($timeout)
            ->retry($retries, $retryDelay, null, false)
            ->acceptJson()
            ->withHeaders(['User-Agent' => 'SenselabCoreAPI/5.5 (+https://api.scisenselab.com)']);
    }

    private function parseFloat(mixed $value): float
    {
        if (is_numeric($value)) {
            return (float) $value;
        }

        if (is_string($value)) {
            $clean = str_replace([',', '₡', ' '], ['', '', ''], trim($value));
            if (is_numeric($clean)) {
                return (float) $clean;
            }
        }

        return 0.0;
    }
}
