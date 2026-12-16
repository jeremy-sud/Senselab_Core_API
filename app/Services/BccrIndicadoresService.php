<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\TipoCambioHistorial;
use App\Services\Http\ExternalApiCircuitBreaker;
use App\Support\AppVersion;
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
 *
 * Endurecimiento FASE 56 (DOM-14):
 * - Transporte POST form-urlencoded (nunca expone Token/Correo en query string/logs).
 * - Validación estricta de código numérico y tope de ventana histórica de 365 días.
 * - Circuit Breaker compartido (`bccr`) + connectTimeout(3).
 * - Persistencia concurrente atómica vía `TipoCambioHistorial::upsert()`.
 */
class BccrIndicadoresService
{
    public const int MAX_RANGE_DAYS = 365;

    private const string CIRCUIT_SERVICE = 'bccr';

    private readonly ExternalApiCircuitBreaker $circuitBreaker;

    public function __construct(?ExternalApiCircuitBreaker $circuitBreaker = null)
    {
        $this->circuitBreaker = $circuitBreaker ?? new ExternalApiCircuitBreaker();
    }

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
        if (! $this->isConfigured()) {
            return [
                'found' => false,
                'configured' => false,
                'status' => 503,
                'message' => 'Servicio BCCR no configurado. Defina BCCR_TOKEN y BCCR_EMAIL en el entorno.',
                'data' => [],
            ];
        }

        $codigo = $this->resolverCodigoIndicador($indicador);
        if (preg_match('/^\d{1,10}$/', $codigo) !== 1) {
            return [
                'found' => false,
                'configured' => true,
                'status' => 422,
                'message' => 'El código de indicador económico BCCR debe ser estrictamente numérico (1 a 10 dígitos).',
                'data' => [],
            ];
        }

        $inicioCarbon = Carbon::parse($fechaInicio)->startOfDay();
        $finCarbon = Carbon::parse($fechaFin)->startOfDay();

        if ($finCarbon->lt($inicioCarbon)) {
            return [
                'found' => false,
                'configured' => true,
                'status' => 422,
                'message' => 'fecha_fin debe ser igual o posterior a fecha_inicio.',
                'data' => [],
            ];
        }

        if ($inicioCarbon->diffInDays($finCarbon) > self::MAX_RANGE_DAYS) {
            return [
                'found' => false,
                'configured' => true,
                'status' => 422,
                'message' => 'El rango máximo permitido por consulta al BCCR es de ' . self::MAX_RANGE_DAYS . ' días.',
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

        if (! $forceRefresh) {
            /** @var array<string, mixed>|null $cached */
            $cached = Cache::get($cacheKey);
            if (is_array($cached)) {
                return [
                    ...$cached,
                    'cached' => true,
                ];
            }
        }

        if ($this->circuitBreaker->isOpen(self::CIRCUIT_SERVICE)) {
            return [
                'found' => false,
                'configured' => true,
                'status' => 503,
                'circuit_open' => true,
                'message' => 'Servicio Web del BCCR temporalmente suspendido por Circuit Breaker tras fallos consecutivos.',
                'data' => [],
            ];
        }

        $baseUrl = rtrim((string) config('costa_rica_apis.bccr.base_url'), '/');
        $url = "{$baseUrl}/ObtenerIndicadoresEconomicosXML";

        try {
            // POST application/x-www-form-urlencoded evita filtrar Token y CorreoElectronico en URLs/logs
            $response = $this->httpClient()
                ->asForm()
                ->post($url, [
                    'Indicador' => $codigo,
                    'FechaInicio' => $inicioCarbon->format('d/m/Y'),
                    'FechaFinal' => $finCarbon->format('d/m/Y'),
                    'Nombre' => (string) config('costa_rica_apis.bccr.nombre', 'SenselabCoreAPI'),
                    'SubNiveles' => $subNiveles ? 'S' : 'N',
                    'CorreoElectronico' => (string) config('costa_rica_apis.bccr.email'),
                    'Token' => (string) config('costa_rica_apis.bccr.token'),
                ]);

            if (! $response->successful()) {
                $this->circuitBreaker->recordFailure(self::CIRCUIT_SERVICE);

                return [
                    'found' => false,
                    'configured' => true,
                    'status' => 502,
                    'message' => "BCCR WebService respondió HTTP {$response->status()}",
                    'data' => [],
                ];
            }

            $this->circuitBreaker->recordSuccess(self::CIRCUIT_SERVICE);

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
            $this->circuitBreaker->recordFailure(self::CIRCUIT_SERVICE);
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
     * desde BCCR hacia la tabla tipos_cambio_historial de forma atómica e idempotente vía upsert().
     *
     * @return array<string, mixed>
     */
    public function sincronizarTipoCambioHistorico(
        string $fechaInicio,
        string $fechaFin,
        bool $forceRefresh = true
    ): array {
        if (! $this->isConfigured()) {
            return [
                'found' => false,
                'configured' => false,
                'status' => 503,
                'message' => 'Servicio BCCR no configurado. Defina BCCR_TOKEN y BCCR_EMAIL en el entorno.',
                'total_sincronizados' => 0,
            ];
        }

        $compra = $this->consultarIndicador('tc_compra', $fechaInicio, $fechaFin, false, $forceRefresh);
        if (! ($compra['found'] ?? false)) {
            return [
                'found' => false,
                'configured' => true,
                'status' => (int) ($compra['status'] ?? 502),
                'message' => (string) ($compra['message'] ?? 'No se obtuvieron datos de tipo de cambio compra (317) desde BCCR.'),
                'total_sincronizados' => 0,
            ];
        }

        $venta = $this->consultarIndicador('tc_venta', $fechaInicio, $fechaFin, false, $forceRefresh);
        if (! ($venta['found'] ?? false)) {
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

        $rowsToUpsert = [];
        $fechasSincronizadas = [];
        $ahora = now();

        foreach ($fechas as $fecha) {
            $tasaCompra = $porFechaCompra[$fecha] ?? null;
            $tasaVenta = $porFechaVenta[$fecha] ?? null;

            if ($tasaCompra === null || $tasaVenta === null) {
                continue;
            }

            $rowsToUpsert[] = [
                'fecha' => $fecha,
                'moneda_origen' => 'USD',
                'moneda_destino' => 'CRC',
                'tasa_compra' => $tasaCompra,
                'tasa_venta' => $tasaVenta,
                'fuente' => 'BCCR WebService',
                'creado_en' => $ahora,
            ];
            $fechasSincronizadas[] = $fecha;
        }

        /** @var array<int, array{id: int, fecha: string, tasa_compra: float, tasa_venta: float}> $sincronizados */
        $sincronizados = [];

        if ($rowsToUpsert !== []) {
            DB::transaction(static function () use ($rowsToUpsert, $fechasSincronizadas, &$sincronizados): void {
                TipoCambioHistorial::upsert(
                    $rowsToUpsert,
                    ['fecha', 'moneda_origen', 'moneda_destino'],
                    ['tasa_compra', 'tasa_venta', 'fuente']
                );

                $registros = TipoCambioHistorial::where('moneda_origen', 'USD')
                    ->where('moneda_destino', 'CRC')
                    ->whereIn('fecha', $fechasSincronizadas)
                    ->orderBy('fecha')
                    ->get();

                foreach ($registros as $registro) {
                    $fechaRegistro = $registro->fecha->toDateString();

                    $sincronizados[] = [
                        'id' => (int) $registro->id,
                        'fecha' => $fechaRegistro,
                        'tasa_compra' => (float) $registro->tasa_compra,
                        'tasa_venta' => (float) $registro->tasa_venta,
                    ];
                }
            });
        }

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
            if (! is_array($nodes)) {
                return [];
            }

            $result = [];
            foreach ($nodes as $node) {
                $fechaRaw = trim((string) ($node->DES_FECHA ?? ''));
                $valorRaw = trim((string) ($node->NUM_VALOR ?? ''));
                $codigoRaw = trim((string) ($node->COD_INDICADORINTERNO ?? $codigoFallback));

                if ($fechaRaw === '' || ! is_numeric($valorRaw)) {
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

        return Http::connectTimeout(3)
            ->timeout($timeout)
            ->retry($retries, $retryDelay, null, false)
            ->withHeaders(['User-Agent' => AppVersion::userAgent(includeUrl: true)]);
    }
}
