<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\TipoCambioHistorial;
use Carbon\Carbon;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use SimpleXMLElement;
use Throwable;

/**
 * Cliente para el Web Service de Indicadores Económicos del BCCR
 * (wsindicadoreseconomicos.asmx / ObtenerIndicadoresEconomicosXML).
 *
 * Soporta series históricas de Tipo de Cambio (317 compra / 318 venta),
 * Tasa Básica Pasiva (423), Tasa de Política Monetaria (3541), IPC (25482)
 * o cualquier código numérico oficial del BCCR.
 */
class BccrIndicadoresService
{
    public function isConfigured(): bool
    {
        $token = trim((string) config('costa_rica_apis.bccr.token', ''));
        $email = trim((string) config('costa_rica_apis.bccr.email', ''));

        return $token !== '' && $email !== '';
    }

    /**
     * Resuelve alias legibles (tc_compra, tc_venta, tbp, tpm, ipc) a su código BCCR oficial.
     */
    public function resolverCodigoIndicador(string $indicador): string
    {
        $clean = strtolower(trim($indicador));
        /** @var array<string, string> $map */
        $map = (array) config('costa_rica_apis.bccr.indicadores', []);

        return $map[$clean] ?? trim($indicador);
    }

    /**
     * Consultar una serie histórica de un indicador económico en el BCCR.
     *
     * @return array<string, mixed>
     */
    public function consultarIndicador(
        string $indicador,
        string $fechaInicio,
        string $fechaFin,
        bool $subNiveles = false,
        bool $forceRefresh = false
    ): array {
        if (!$this->isConfigured()) {
            return [
                'found' => false,
                'configured' => false,
                'status' => 503,
                'message' => 'Servicio BCCR no configurado. Defina BCCR_TOKEN y BCCR_EMAIL en el entorno.',
                'data' => [],
            ];
        }

        $codigo = $this->resolverCodigoIndicador($indicador);
        $inicioCarbon = Carbon::parse($fechaInicio);
        $finCarbon = Carbon::parse($fechaFin);

        if ($finCarbon->lt($inicioCarbon)) {
            return [
                'found' => false,
                'configured' => true,
                'status' => 422,
                'message' => 'fecha_fin debe ser igual o posterior a fecha_inicio.',
                'data' => [],
            ];
        }

        $cacheKey = sprintf(
            'cr_public_api:bccr:ind:%s:%s:%s:%s',
            $codigo,
            $inicioCarbon->toDateString(),
            $finCarbon->toDateString(),
            $subNiveles ? 'S' : 'N'
        );

        if (!$forceRefresh) {
            /** @var array<string, mixed>|null $cached */
            $cached = Cache::get($cacheKey);
            if (is_array($cached)) {
                return [
                    ...$cached,
                    'cached' => true,
                ];
            }
        }

        $baseUrl = (string) config('costa_rica_apis.bccr.base_url');
        $url = "{$baseUrl}/ObtenerIndicadoresEconomicosXML";

        try {
            $response = $this->httpClient()->get($url, [
                'Indicador' => $codigo,
                'FechaInicio' => $inicioCarbon->format('d/m/Y'),
                'FechaFinal' => $finCarbon->format('d/m/Y'),
                'Nombre' => (string) config('costa_rica_apis.bccr.nombre', 'SenselabCoreAPI'),
                'SubNiveles' => $subNiveles ? 'S' : 'N',
                'CorreoElectronico' => (string) config('costa_rica_apis.bccr.email'),
                'Token' => (string) config('costa_rica_apis.bccr.token'),
            ]);

            if (!$response->successful()) {
                return [
                    'found' => false,
                    'configured' => true,
                    'status' => 502,
                    'message' => "BCCR WebService respondió HTTP {$response->status()}",
                    'data' => [],
                ];
            }

            $series = $this->parseIndicadoresXml($response->body(), $codigo);
            $resumen = $this->calcularResumen($series);

            $payload = [
                'found' => $series !== [],
                'configured' => true,
                'status' => $series !== [] ? 200 : 404,
                'cached' => false,
                'fuente' => 'BCCR Costa Rica (wsindicadoreseconomicos.asmx)',
                'indicador' => $codigo,
                'rango' => [
                    'fecha_inicio' => $inicioCarbon->toDateString(),
                    'fecha_fin' => $finCarbon->toDateString(),
                ],
                'total' => count($series),
                'resumen' => $resumen,
                'data' => $series,
            ];

            if ($series !== []) {
                $ttl = (int) config('costa_rica_apis.bccr.cache_ttl', 3600);
                Cache::put($cacheKey, $payload, $ttl);
            }

            return $payload;
        } catch (Throwable $e) {
            Log::warning('Error consultando BCCR WebService', [
                'indicador' => $codigo,
                'error' => $e->getMessage(),
            ]);

            return [
                'found' => false,
                'configured' => true,
                'status' => 503,
                'message' => 'Servicio Web del BCCR temporalmente no disponible',
                'data' => [],
            ];
        }
    }

    /**
     * Sincronizar una serie histórica de tipo de cambio USD→CRC (compra 317 / venta 318)
     * desde BCCR hacia la tabla tipos_cambio_historial de forma idempotente multi-DB.
     *
     * @return array<string, mixed>
     */
    public function sincronizarTipoCambioHistorico(
        string $fechaInicio,
        string $fechaFin,
        bool $forceRefresh = true
    ): array {
        if (!$this->isConfigured()) {
            return [
                'found' => false,
                'configured' => false,
                'status' => 503,
                'message' => 'Servicio BCCR no configurado. Defina BCCR_TOKEN y BCCR_EMAIL en el entorno.',
                'total_sincronizados' => 0,
            ];
        }

        $compra = $this->consultarIndicador('tc_compra', $fechaInicio, $fechaFin, false, $forceRefresh);
        if (!($compra['found'] ?? false)) {
            return [
                'found' => false,
                'configured' => true,
                'status' => (int) ($compra['status'] ?? 502),
                'message' => (string) ($compra['message'] ?? 'No se obtuvieron datos de tipo de cambio compra (317) desde BCCR.'),
                'total_sincronizados' => 0,
            ];
        }

        $venta = $this->consultarIndicador('tc_venta', $fechaInicio, $fechaFin, false, $forceRefresh);
        if (!($venta['found'] ?? false)) {
            return [
                'found' => false,
                'configured' => true,
                'status' => (int) ($venta['status'] ?? 502),
                'message' => (string) ($venta['message'] ?? 'No se obtuvieron datos de tipo de cambio venta (318) desde BCCR.'),
                'total_sincronizados' => 0,
            ];
        }

        /** @var array<string, float> $porFechaCompra */
        $porFechaCompra = [];
        foreach ((array) ($compra['data'] ?? []) as $item) {
            if (is_array($item) && isset($item['fecha'], $item['valor'])) {
                $porFechaCompra[(string) $item['fecha']] = (float) $item['valor'];
            }
        }

        /** @var array<string, float> $porFechaVenta */
        $porFechaVenta = [];
        foreach ((array) ($venta['data'] ?? []) as $item) {
            if (is_array($item) && isset($item['fecha'], $item['valor'])) {
                $porFechaVenta[(string) $item['fecha']] = (float) $item['valor'];
            }
        }

        $fechas = array_values(array_unique(array_merge(array_keys($porFechaCompra), array_keys($porFechaVenta))));
        sort($fechas);

        $sincronizados = [];
        DB::transaction(static function () use ($fechas, $porFechaCompra, $porFechaVenta, &$sincronizados): void {
            foreach ($fechas as $fecha) {
                $tasaCompra = $porFechaCompra[$fecha] ?? null;
                $tasaVenta = $porFechaVenta[$fecha] ?? null;

                if ($tasaCompra === null || $tasaVenta === null) {
                    continue;
                }

                $attrs = [
                    'moneda_origen' => 'USD',
                    'moneda_destino' => 'CRC',
                    'fecha' => $fecha,
                    'tasa_compra' => $tasaCompra,
                    'tasa_venta' => $tasaVenta,
                    'fuente' => 'BCCR WebService',
                ];

                $existente = TipoCambioHistorial::where('moneda_origen', 'USD')
                    ->where('moneda_destino', 'CRC')
                    ->whereDate('fecha', $fecha)
                    ->first();

                if ($existente) {
                    $existente->update($attrs);
                    $registro = $existente->fresh();
                } else {
                    $registro = TipoCambioHistorial::create($attrs);
                }

                if ($registro !== null) {
                    $sincronizados[] = [
                        'id' => $registro->id,
                        'fecha' => $fecha,
                        'tasa_compra' => (float) $registro->tasa_compra,
                        'tasa_venta' => (float) $registro->tasa_venta,
                    ];
                }
            }
        });

        return [
            'found' => true,
            'configured' => true,
            'status' => 200,
            'fuente' => 'BCCR Costa Rica (wsindicadoreseconomicos.asmx)',
            'total_sincronizados' => count($sincronizados),
            'registros' => $sincronizados,
        ];
    }

    /**
     * Parsea el XML (simple o doblemente escapado dentro de <string>) retornado por BCCR.
     *
     * @return array<int, array{fecha: string, valor: float, codigo_indicador: string}>
     */
    public function parseIndicadoresXml(string $rawXml, string $codigoFallback = ''): array
    {
        $trimmed = trim($rawXml);
        if ($trimmed === '') {
            return [];
        }

        $previousErrors = libxml_use_internal_errors(true);
        try {
            $outer = simplexml_load_string($trimmed, SimpleXMLElement::class, LIBXML_NONET | LIBXML_NOCDATA);
            if ($outer === false) {
                return [];
            }

            // BCCR envuelve el DataSet XML escapado dentro del nodo raíz <string>...</string>
            $innerXml = $outer->getName() === 'string' ? trim((string) $outer) : $trimmed;
            $dataset = $outer->getName() === 'string'
                ? simplexml_load_string($innerXml, SimpleXMLElement::class, LIBXML_NONET | LIBXML_NOCDATA)
                : $outer;

            if ($dataset === false) {
                return [];
            }

            $nodes = $dataset->xpath('//INGC011_CAT_INDICADORECONOMIC');
            if (!is_array($nodes)) {
                return [];
            }

            $result = [];
            foreach ($nodes as $node) {
                $fechaRaw = trim((string) ($node->DES_FECHA ?? ''));
                $valorRaw = trim((string) ($node->NUM_VALOR ?? ''));
                $codigoRaw = trim((string) ($node->COD_INDICADORINTERNO ?? $codigoFallback));

                if ($fechaRaw === '' || !is_numeric($valorRaw)) {
                    continue;
                }

                try {
                    $fechaIso = Carbon::parse($fechaRaw)->toDateString();
                } catch (Throwable) {
                    continue;
                }

                $result[] = [
                    'fecha' => $fechaIso,
                    'valor' => round((float) $valorRaw, 4),
                    'codigo_indicador' => $codigoRaw,
                ];
            }

            usort($result, static fn (array $a, array $b): int => strcmp($a['fecha'], $b['fecha']));

            return $result;
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previousErrors);
        }
    }

    /**
     * @param array<int, array{fecha: string, valor: float, codigo_indicador: string}> $series
     * @return array<string, mixed>|null
     */
    private function calcularResumen(array $series): ?array
    {
        if ($series === []) {
            return null;
        }

        $valores = array_column($series, 'valor');
        $ultimo = $series[count($series) - 1];

        return [
            'minimo' => round(min($valores), 4),
            'maximo' => round(max($valores), 4),
            'promedio' => round(array_sum($valores) / count($valores), 4),
            'ultimo_valor' => $ultimo['valor'],
            'ultima_fecha' => $ultimo['fecha'],
        ];
    }

    private function httpClient(): PendingRequest
    {
        $timeout = (int) config('costa_rica_apis.timeout', 8);
        $retries = (int) config('costa_rica_apis.retries', 2);
        $retryDelay = (int) config('costa_rica_apis.retry_delay_ms', 250);

        return Http::timeout($timeout)
            ->retry($retries, $retryDelay, null, false)
            ->withHeaders(['User-Agent' => 'SenselabCoreAPI/5.5 (+https://api.scisenselab.com)']);
    }
}
