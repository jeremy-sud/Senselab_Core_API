<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Support\AppVersion;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Cache;
use OpenApi\Attributes as OA;

#[OA\Tag(
    name: 'Health Check',
    description: 'Endpoints de monitoreo de salud del servicio para liveness/readiness probes y diagnóstico'
)]
class HealthCheckController extends Controller
{
    #[OA\Get(
        path: '/api/health/live',
        operationId: 'healthLiveness',
        summary: 'Liveness probe',
        description: 'Verifica si el servicio está vivo. Responde rápidamente si el proceso está corriendo',
        tags: ['Health Check'],
        responses: [
            new OA\Response(
                response: 200,
                description: 'Servicio activo',
                content: new OA\JsonContent(
                    properties: [
                        new OA\Property(property: 'status', type: 'string', example: 'alive'),
                        new OA\Property(property: 'timestamp', type: 'string', format: 'date-time'),
                        new OA\Property(property: 'version', type: 'string', example: AppVersion::CURRENT),
                        new OA\Property(property: 'environment', type: 'string', example: 'production'),
                    ]
                )
            ),
        ]
    )]
    public function liveness(): JsonResponse
    {
        return response()->json([
            'status' => 'alive',
            'timestamp' => now()->format('Y-m-d\TH:i:s.uP'),
            'version' => AppVersion::current(),
            'environment' => app()->environment(),
        ], 200);
    }

    #[OA\Get(
        path: '/api/health/ready',
        operationId: 'healthReadiness',
        summary: 'Readiness probe',
        description: 'Verifica que todos los servicios dependientes (BD, cache, storage) estén disponibles',
        tags: ['Health Check'],
        responses: [
            new OA\Response(
                response: 200,
                description: 'Servicio listo',
                content: new OA\JsonContent(
                    properties: [
                        new OA\Property(property: 'status', type: 'string', example: 'ready'),
                        new OA\Property(
                            property: 'checks',
                            type: 'object',
                            properties: [
                                new OA\Property(property: 'database', type: 'string', example: 'ok'),
                                new OA\Property(property: 'cache', type: 'string', example: 'ok'),
                                new OA\Property(property: 'storage', type: 'string', example: 'ok'),
                            ]
                        ),
                        new OA\Property(property: 'timestamp', type: 'string', format: 'date-time'),
                        new OA\Property(property: 'uptime_seconds', type: 'integer'),
                    ]
                )
            ),
            new OA\Response(response: 503, description: 'Servicio no disponible'),
        ]
    )]
    #[OA\Get(
        path: '/api/health',
        operationId: 'healthReadinessRoot',
        summary: 'Readiness probe (raíz)',
        description: 'Alias canónico raíz de /api/health/ready para balanceadores de carga.',
        tags: ['Health Check'],
        responses: [
            new OA\Response(response: 200, description: 'Servicio listo'),
            new OA\Response(response: 503, description: 'Servicio no disponible'),
        ]
    )]
    public function readiness(): JsonResponse
    {
        try {
            $checks = [];

            // ✅ Verificar Base de Datos con query real SELECT 1 (FASE 54 — SEC-20)
            try {
                DB::select('SELECT 1');
                $checks['database'] = 'ok';
            } catch (\Throwable $e) {
                $checks['database'] = 'error: ' . (config('app.debug') ? $e->getMessage() : 'connection failed');
                throw new \RuntimeException('Database connection failed', 0, $e);
            }

            // ✅ Verificar Cache/Redis — falla 503 si Redis es backend crítico de caché o colas
            $cacheDriver = (string) config('cache.default', 'file');
            $queueDriver = (string) config('queue.default', 'sync');
            $redisRequired = ($cacheDriver === 'redis' || $queueDriver === 'redis');

            if ($redisRequired) {
                try {
                    $connectionName = $cacheDriver === 'redis' ? 'cache' : 'queue';
                    \Illuminate\Support\Facades\Redis::connection($connectionName)->ping();
                    $checks['cache'] = 'ok';
                } catch (\Throwable $e) {
                    $checks['cache'] = 'error: ' . (config('app.debug') ? $e->getMessage() : 'redis unavailable');
                    throw new \RuntimeException('Redis connection failed', 0, $e);
                }
            } else {
                $checks['cache'] = 'ok';
            }

            // ✅ Verificar Storage
            try {
                if (!is_writable(storage_path('logs'))) {
                    throw new \Exception('Storage not writable');
                }
                $checks['storage'] = 'ok';
            } catch (\Exception $e) {
                $checks['storage'] = 'error: ' . (config('app.debug') ? $e->getMessage() : 'not writable');
                throw new \Exception('Storage not writable');
            }

            return response()->json([
                'status' => 'ready',
                'checks' => $checks,
                'timestamp' => now()->format('Y-m-d\TH:i:s.uP'),
                'uptime_seconds' => $this->getServerUptimeSeconds(),
            ], 200);
        } catch (\Exception $e) {
            return response()->json([
                'status' => 'not_ready',
                'error' => config('app.debug') ? $e->getMessage() : 'Error interno del servidor',
                'timestamp' => now()->format('Y-m-d\TH:i:s.uP'),
                'checks' => $checks,
            ], 503);
        }
    }

    #[OA\Get(
        path: '/api/health/details',
        operationId: 'healthDetails',
        summary: 'Detalles de salud del sistema',
        description: 'Información detallada del estado del servidor, BD, cache, PHP y recursos. Solo administradores',
        security: [['sanctum' => []]],
        tags: ['Health Check'],
        responses: [
            new OA\Response(response: 200, description: 'Detalles de salud del servidor'),
            new OA\Response(response: 403, description: 'Solo administradores'),
            new OA\Response(response: 500, description: 'Error interno del servidor'),
        ]
    )]
    public function details(Request $request): JsonResponse
    {
        // FASE 54 (SEC-20): Usar guard Sanctum explícito (evita 500 por auth()->user() null)
        /** @var \App\Models\Usuario|null $user */
        $user = auth('sanctum')->user();

        $hasPermission = $user !== null
            && ($user->can('view.admin') || $user->hasPermission('ver-sistema-detalles'));

        if (!$hasPermission) {
            return response()->json([
                'error' => 'Unauthorized',
                'message' => 'Only administrators can view details',
            ], 403);
        }

        try {
            return response()->json([
                'status' => 'ok',
                'application' => [
                    'name' => config('app.name', 'Senselab Core API'),
                    'version' => AppVersion::current(),
                    'environment' => app()->environment(),
                    'debug_mode' => (bool) config('app.debug'),
                    'timezone' => config('app.timezone'),
                ],
                'php' => [
                    'version' => PHP_VERSION,
                    'memory_limit_mb' => (int) ini_get('memory_limit'),
                    'memory_used_mb' => round(memory_get_usage(true) / 1024 / 1024, 2),
                    'peak_memory_mb' => round(memory_get_peak_usage(true) / 1024 / 1024, 2),
                    'max_execution_time_sec' => (int) ini_get('max_execution_time'),
                ],
                'database' => [
                    'connection' => config('database.default'),
                    'connected' => $this->isDatabaseConnected(),
                    'driver' => config('database.connections.' . config('database.default') . '.driver'),
                ],
                'cache' => [
                    'driver' => config('cache.default'),
                    'connected' => $this->isCacheConnected(),
                ],
                'server' => [
                    'uptime' => $this->getServerUptime(),
                    'uptime_seconds' => $this->getServerUptimeSeconds(),
                    'load_average' => $this->getLoadAverage(),
                    'disk_space_percent' => $this->getDiskUsagePercent(),
                ],
                'timestamp' => now()->format('Y-m-d\TH:i:s.uP'),
                'checked_at' => now()->format('Y-m-d H:i:s'),
            ], 200);
        } catch (\Throwable $e) {
            return response()->json([
                'status' => 'error',
                'message' => config('app.debug') ? $e->getMessage() : 'Error interno del servidor',
                'timestamp' => now()->format('Y-m-d\TH:i:s.uP'),
            ], 500);
        }
    }

    #[OA\Get(
        path: '/api/health/metrics',
        operationId: 'healthMetrics',
        summary: 'Métricas rápidas de monitoreo',
        description: 'Información simplificada de métricas del sistema para dashboards (protegido por metrics.auth)',
        security: [['sanctum' => []]],
        tags: ['Health Check'],
        responses: [
            new OA\Response(response: 200, description: 'Métricas obtenidas'),
            new OA\Response(response: 403, description: 'Acceso restringido a métricas internas'),
            new OA\Response(response: 500, description: 'Error al recopilar métricas'),
        ]
    )]
    public function metrics(): JsonResponse
    {
        try {
            $uptime = $this->getServerUptimeSeconds();

            return response()->json([
                'metrics' => [
                    'uptime_seconds' => $uptime,
                    'memory_used_mb' => round(memory_get_usage(true) / 1024 / 1024, 2),
                    'database_ok' => $this->isDatabaseConnected(),
                    'cache_ok' => $this->isCacheConnected(),
                    'storage_writable' => is_writable(storage_path()),
                ],
                'timestamp' => now()->format('Y-m-d\TH:i:s.uP'),
            ], 200);
        } catch (\Exception $e) {
            return response()->json([
                'error' => 'Unable to gather metrics',
                'message' => config('app.debug') ? $e->getMessage() : 'Error interno del servidor',
            ], 500);
        }
    }

    /**
     * ==================== HELPER METHODS ====================
     */

    /**
     * Verificar conexión a BD
     */
    private function isDatabaseConnected(): bool
    {
        try {
            DB::select('SELECT 1');
            return true;
        } catch (\Throwable) {
            return false;
        }
    }

    /**
     * Verificar conexión a Cache/Redis
     */
    private function isCacheConnected(): bool
    {
        try {
            $cacheDriver = (string) config('cache.default', 'file');
            if ($cacheDriver === 'redis') {
                \Illuminate\Support\Facades\Redis::connection('cache')->ping();
            }
            return true;
        } catch (\Throwable) {
            return false;
        }
    }

    /**
     * Obtener uptime del servidor en formato legible
     */
    private function getServerUptime(): string
    {
        try {
            if (PHP_OS_FAMILY === 'Linux') {
                $uptime = @file_get_contents('/proc/uptime');
                if ($uptime !== false) {
                    $seconds = (int) explode(' ', trim($uptime))[0];
                    $days = intdiv($seconds, 86400);
                    $hours = intdiv($seconds % 86400, 3600);
                    $minutes = intdiv($seconds % 3600, 60);
                    return "{$days}d {$hours}h {$minutes}m";
                }
            }
        } catch (\Exception $e) {
            // silently fail
        }

        return 'unknown';
    }

    /**
     * Obtener uptime en segundos
     */
    private function getServerUptimeSeconds(): int
    {
        try {
            if (PHP_OS_FAMILY === 'Linux') {
                $uptime = file_get_contents('/proc/uptime');
                if ($uptime) {
                    $parts = explode(' ', trim($uptime));
                    return (int) $parts[0];
                }
            }
        } catch (\Exception $e) {
            // Silenciosamente falla
        }

        return 0;
    }

    /**
     * Obtener promedio de carga del sistema
     *
     * @return array<string, float>|null
     */
    private function getLoadAverage(): ?array
    {
        try {
            if (PHP_OS_FAMILY !== 'Windows') {
                $loadavg = sys_getloadavg();
                if ($loadavg === false) {
                    $loadavg = [0.0, 0.0, 0.0];
                }
                return [
                    '1min' => round($loadavg[0], 2),
                    '5min' => round($loadavg[1], 2),
                    '15min' => round($loadavg[2], 2),
                ];
            }
        } catch (\Exception $e) {
            return null;
        }

        return null;
    }

    /**
     * Obtener porcentaje de uso de disco
     */
    private function getDiskUsagePercent(): ?int
    {
        try {
            $disk_total = disk_total_space('/');
            $disk_free = disk_free_space('/');

            if ($disk_total > 0) {
                $percent = (($disk_total - $disk_free) / $disk_total) * 100;
                return (int) $percent;
            }
        } catch (\Exception $e) {
            return null;
        }

        return null;
    }
}
