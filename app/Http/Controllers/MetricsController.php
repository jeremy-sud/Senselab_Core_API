<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Middleware\RequestMetricsMiddleware;
use App\Services\Observability\DeprecationTelemetryService;
use App\Services\QueueObservabilityService;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Redis;
use OpenApi\Attributes as OA;

/**
 * Controller: MetricsController - Métricas reales de la aplicación en formato Prometheus (FASE 54 — PERF-11).
 *
 * Expone métricas reales de:
 * - Salud de BD (`SELECT 1`), Redis DB 1 (`cache`) y Storage
 * - Latencias y conteo por patrón de ruta HTTP (`RequestMetricsMiddleware`)
 * - Colas del ecosistema y jobs fallidos (`QueueObservabilityService`)
 * - Memoria, uptime y hit-rate real de Redis DB 1 (`cache`)
 */
#[OA\Tag(
    name: 'Metrics',
    description: 'Endpoints de métricas en formato Prometheus para monitoreo y alertas'
)]
class MetricsController extends Controller
{
    public function __construct(
        private readonly QueueObservabilityService $queueObservability,
        private readonly DeprecationTelemetryService $deprecationTelemetry = new DeprecationTelemetryService(),
    ) {
    }

    #[OA\Get(
        path: '/api/metrics',
        operationId: 'getPrometheusMetrics',
        summary: 'Métricas Prometheus',
        description: 'Expone métricas reales del sistema en formato Prometheus text/plain 0.0.4 (protegido por metrics.auth)',
        security: [['sanctum' => []]],
        tags: ['Metrics'],
        responses: [
            new OA\Response(
                response: 200,
                description: 'Métricas en formato Prometheus (text/plain 0.0.4)',
                content: new OA\MediaType(
                    mediaType: 'text/plain',
                    schema: new OA\Schema(type: 'string', example: "# HELP app_health_check gauge\n# TYPE app_health_check gauge\napp_health_check 1")
                )
            ),
            new OA\Response(response: 403, description: 'Acceso restringido a métricas internas'),
            new OA\Response(response: 500, description: 'Error generando métricas'),
        ]
    )]
    public function index(): Response
    {
        try {
            $metrics = $this->collectAllMetrics();
            $output = $this->formatPrometheus($metrics);

            return response($output)
                ->header('Content-Type', 'text/plain; version=0.0.4; charset=utf-8')
                ->header('Cache-Control', 'no-cache, no-store, must-revalidate');
        } catch (\Throwable $e) {
            Log::error('Error generando métricas', ['error' => $e->getMessage()]);

            return response(config('app.debug') ? 'Error generando métricas: ' . $e->getMessage() : 'Error generando métricas', 500);
        }
    }

    #[OA\Get(
        path: '/api/metrics/health',
        operationId: 'getMetricsHealth',
        summary: 'Health check simplificado de métricas',
        description: 'Endpoint de health check rápido para monitoreo interno (protegido por metrics.auth)',
        security: [['sanctum' => []]],
        tags: ['Metrics'],
        responses: [
            new OA\Response(
                response: 200,
                description: 'Sistema saludable',
                content: new OA\JsonContent(
                    properties: [
                        new OA\Property(property: 'healthy', type: 'boolean', example: true),
                        new OA\Property(property: 'timestamp', type: 'string', format: 'date-time'),
                    ]
                )
            ),
            new OA\Response(response: 403, description: 'Acceso restringido a métricas internas'),
            new OA\Response(response: 503, description: 'Sistema no saludable'),
        ]
    )]
    public function health(): Response
    {
        try {
            $isHealthy = $this->checkHealth();
            $status = $isHealthy ? 200 : 503;

            return response((string) json_encode([
                'healthy' => $isHealthy,
                'timestamp' => now()->format('Y-m-d\TH:i:s.uP'),
            ]))->header('Content-Type', 'application/json')
                ->setStatusCode($status);
        } catch (\Throwable) {
            return response('0', 500);
        }
    }

    /**
     * @return array<int, array{name: string, help: string, type: string, samples: array<int, array{labels: array<string, string>, value: float|int}>}>
     */
    private function collectAllMetrics(): array
    {
        $hostname = gethostname() ?: 'unknown';
        $instanceLabels = ['instance' => $hostname];

        $metrics = [
            [
                'name' => 'app_health_check',
                'help' => 'Sistema está saludable (1=sí, 0=no)',
                'type' => 'gauge',
                'samples' => [['labels' => $instanceLabels, 'value' => $this->checkHealth() ? 1 : 0]],
            ],
            [
                'name' => 'app_memory_usage_bytes',
                'help' => 'Memoria usada por la aplicación en bytes',
                'type' => 'gauge',
                'samples' => [['labels' => $instanceLabels, 'value' => memory_get_usage(true)]],
            ],
            [
                'name' => 'app_memory_peak_bytes',
                'help' => 'Pico de memoria usada en bytes',
                'type' => 'gauge',
                'samples' => [['labels' => $instanceLabels, 'value' => memory_get_peak_usage(true)]],
            ],
            [
                'name' => 'app_uptime_seconds',
                'help' => 'Uptime del servidor en segundos',
                'type' => 'gauge',
                'samples' => [['labels' => $instanceLabels, 'value' => $this->getServerUptimeSeconds()]],
            ],
            [
                'name' => 'database_connections_active',
                'help' => 'Número de conexiones activas a la base de datos',
                'type' => 'gauge',
                'samples' => [[
                    'labels' => array_merge($instanceLabels, ['driver' => (string) config('database.default')]),
                    'value' => $this->getActiveConnectionCount(),
                ]],
            ],
            [
                'name' => 'cache_hit_rate_percent',
                'help' => 'Porcentaje real de hits en Redis DB 1 (cache)',
                'type' => 'gauge',
                'samples' => [[
                    'labels' => ['driver' => (string) config('cache.default'), 'connection' => 'cache'],
                    'value' => $this->getCacheHitRate(),
                ]],
            ],
            [
                'name' => 'php_info',
                'help' => 'Versión de PHP',
                'type' => 'gauge',
                'samples' => [[
                    'labels' => array_merge($instanceLabels, ['version' => PHP_VERSION]),
                    'value' => 1,
                ]],
            ],
        ];

        // Métricas reales de colas asíncronas (QueueObservabilityService — PERF-11)
        try {
            $queueState = $this->queueObservability->obtenerEstado(1);
            $queueSamples = [];
            $queues = is_array($queueState['queues'] ?? null) ? $queueState['queues'] : [];
            foreach ($queues as $queueName => $size) {
                $queueSamples[] = [
                    'labels' => array_merge($instanceLabels, [
                        'queue' => (string) $queueName,
                        'connection' => (string) ($queueState['connection'] ?? 'sync'),
                    ]),
                    'value' => (int) $size,
                ];
            }

            if ($queueSamples !== []) {
                $metrics[] = [
                    'name' => 'queue_pending_jobs',
                    'help' => 'Jobs pendientes por cola del ecosistema',
                    'type' => 'gauge',
                    'samples' => $queueSamples,
                ];
            }

            $metrics[] = [
                'name' => 'queue_failed_jobs_total',
                'help' => 'Cantidad total de jobs fallidos en failed_jobs',
                'type' => 'gauge',
                'samples' => [['labels' => $instanceLabels, 'value' => (int) ($queueState['failed_jobs_count'] ?? 0)]],
            ];
        } catch (\Throwable $e) {
            Log::debug('No se pudieron recolectar métricas de colas', ['error' => $e->getMessage()]);
        }

        // Métricas reales de latencias y conteo HTTP por patrón de ruta (RequestMetricsMiddleware — PERF-11)
        $httpSnapshot = RequestMetricsMiddleware::getMetricsSnapshot();
        $summary = is_array($httpSnapshot['summary'] ?? null) ? $httpSnapshot['summary'] : [];
        $metrics[] = [
            'name' => 'http_requests_total',
            'help' => 'Total de solicitudes HTTP registradas por patrón de ruta',
            'type' => 'counter',
            'samples' => $this->buildHttpRequestSamples($httpSnapshot, $instanceLabels),
        ];
        $metrics[] = [
            'name' => 'http_request_duration_avg_ms',
            'help' => 'Duración promedio en milisegundos por patrón de ruta',
            'type' => 'gauge',
            'samples' => $this->buildHttpDurationSamples($httpSnapshot, $instanceLabels),
        ];
        $metrics[] = [
            'name' => 'http_error_rate_percent',
            'help' => 'Porcentaje global de respuestas HTTP 5xx',
            'type' => 'gauge',
            'samples' => [['labels' => $instanceLabels, 'value' => (float) ($summary['error_rate_percent'] ?? 0.0)]],
        ];

        // Telemetría Pre-Sunset ADR-002 (cardinalidad acotada <= 14 alias — FASE 62.3)
        try {
            $deprecations = $this->deprecationTelemetry->getSummary();
            $deprecationSamples = [];
            foreach ($deprecations['aliases'] as $alias) {
                $deprecationSamples[] = [
                    'labels' => array_merge($instanceLabels, [
                        'alias' => $alias['pattern'],
                        'successor' => $alias['successor'],
                    ]),
                    'value' => $alias['hits'],
                ];
            }

            $metrics[] = [
                'name' => 'senselab_api_deprecated_requests_total',
                'help' => 'Total de solicitudes recibidas en alias deprecados RFC 8594 / ADR-002',
                'type' => 'counter',
                'samples' => $deprecationSamples,
            ];
            $metrics[] = [
                'name' => 'senselab_api_deprecated_days_until_sunset',
                'help' => 'Días restantes hasta el apagado oficial Sunset (ADR-002)',
                'type' => 'gauge',
                'samples' => [[
                    'labels' => array_merge($instanceLabels, ['sunset_date' => $deprecations['sunset_date']]),
                    'value' => $deprecations['days_until_sunset'],
                ]],
            ];
        } catch (\Throwable $e) {
            Log::debug('No se pudieron recolectar métricas de deprecaciones', ['error' => $e->getMessage()]);
        }

        return $metrics;
    }

    /**
     * @param array<string, mixed> $snapshot
     * @param array<string, string> $instanceLabels
     * @return array<int, array{labels: array<string, string>, value: int}>
     */
    private function buildHttpRequestSamples(array $snapshot, array $instanceLabels): array
    {
        $endpoints = is_array($snapshot['endpoints'] ?? null) ? $snapshot['endpoints'] : [];
        if ($endpoints === []) {
            return [['labels' => array_merge($instanceLabels, ['method' => 'ALL', 'route' => 'none']), 'value' => 0]];
        }

        $samples = [];
        foreach ($endpoints as $routeKey => $stats) {
            [$method, $route] = $this->splitRouteKey((string) $routeKey);
            $samples[] = [
                'labels' => array_merge($instanceLabels, ['method' => $method, 'route' => $route]),
                'value' => (int) ($stats['requests'] ?? 0),
            ];
        }

        return $samples;
    }

    /**
     * @param array<string, mixed> $snapshot
     * @param array<string, string> $instanceLabels
     * @return array<int, array{labels: array<string, string>, value: float}>
     */
    private function buildHttpDurationSamples(array $snapshot, array $instanceLabels): array
    {
        $endpoints = is_array($snapshot['endpoints'] ?? null) ? $snapshot['endpoints'] : [];
        if ($endpoints === []) {
            return [['labels' => array_merge($instanceLabels, ['method' => 'ALL', 'route' => 'none']), 'value' => 0.0]];
        }

        $samples = [];
        foreach ($endpoints as $routeKey => $stats) {
            [$method, $route] = $this->splitRouteKey((string) $routeKey);
            $samples[] = [
                'labels' => array_merge($instanceLabels, ['method' => $method, 'route' => $route]),
                'value' => (float) ($stats['avg_duration_ms'] ?? 0.0),
            ];
        }

        return $samples;
    }

    /**
     * @return array{0: string, 1: string}
     */
    private function splitRouteKey(string $routeKey): array
    {
        $parts = explode(':', $routeKey, 2);
        if (count($parts) === 2) {
            return [$parts[0], $parts[1]];
        }

        return ['UNKNOWN', $routeKey];
    }

    /**
     * @param array<int, array{name: string, help: string, type: string, samples: array<int, array{labels: array<string, string>, value: float|int}>}> $metrics
     */
    private function formatPrometheus(array $metrics): string
    {
        $output = '';

        foreach ($metrics as $metric) {
            $output .= "# HELP {$metric['name']} {$metric['help']}\n";
            $output .= "# TYPE {$metric['name']} {$metric['type']}\n";

            foreach ($metric['samples'] as $sample) {
                $labelParts = [];
                foreach ($sample['labels'] as $key => $value) {
                    $escaped = str_replace(['\\', '"', "\n"], ['\\\\', '\\"', '\\n'], $value);
                    $labelParts[] = "{$key}=\"{$escaped}\"";
                }
                $labelString = implode(',', $labelParts);
                $output .= "{$metric['name']}{{$labelString}} {$sample['value']}\n";
            }

            $output .= "\n";
        }

        return $output;
    }

    private function checkHealth(): bool
    {
        try {
            DB::select('SELECT 1');

            $cacheDriver = (string) config('cache.default', 'file');
            if ($cacheDriver === 'redis') {
                Redis::connection('cache')->ping();
            }

            if (!is_writable(storage_path('logs'))) {
                return false;
            }

            return true;
        } catch (\Throwable) {
            return false;
        }
    }

    private function getActiveConnectionCount(): int
    {
        try {
            $driver = (string) config('database.default');

            if ($driver === 'mysql') {
                $result = DB::select("SHOW STATUS WHERE Variable_name = 'Threads_connected'");

                return (int) ($result[0]->Value ?? 1);
            }

            if ($driver === 'pgsql') {
                $result = DB::select('SELECT count(*) as total FROM pg_stat_activity WHERE state IS NOT NULL');

                return (int) ($result[0]->total ?? 1);
            }
        } catch (\Throwable $e) {
            Log::debug('No se pudo obtener conexiones activas de BD', ['error' => $e->getMessage()]);
        }

        return 1;
    }

    private function getCacheHitRate(): float
    {
        try {
            if ((string) config('cache.default') === 'redis') {
                /** @var \Illuminate\Redis\Connections\Connection $connection */
                $connection = Redis::connection('cache');
                /** @var array<string, mixed>|string $info */
                $info = $connection->command('info', ['stats']);

                if (is_array($info)) {
                    $hits = (int) ($info['keyspace_hits'] ?? 0);
                    $misses = (int) ($info['keyspace_misses'] ?? 0);
                    $total = $hits + $misses;

                    return $total > 0 ? round(($hits / $total) * 100, 2) : 0.0;
                }
            }
        } catch (\Throwable $e) {
            Log::debug('No se pudo obtener cache hit rate', ['error' => $e->getMessage()]);
        }

        return 0.0;
    }

    private function getServerUptimeSeconds(): int
    {
        try {
            if (PHP_OS_FAMILY === 'Linux') {
                $uptime = @file_get_contents('/proc/uptime');
                if ($uptime !== false) {
                    $parts = explode(' ', trim($uptime));

                    return (int) $parts[0];
                }
            }
        } catch (\Throwable) {
            // Sistema no soporta /proc/uptime
        }

        return 0;
    }
}
