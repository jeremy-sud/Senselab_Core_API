<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\IpUtils;
use Symfony\Component\HttpFoundation\Response;

/**
 * Protege los endpoints de telemetría interna (/api/metrics, /api/health/metrics)
 * contra exposición pública a través de Internet.
 *
 * Autoriza el acceso si se cumple cualquiera de estas condiciones:
 * 1. Token Bearer válido configurado en `METRICS_BEARER_TOKEN`.
 * 2. Usuario Sanctum autenticado con permiso `ver-configuracion`.
 * 3. Petición originada desde una IP interna permitida (`METRICS_ALLOWED_IPS`, ej. 127.0.0.1 / red Docker).
 */
class ProtectMetricsEndpoint
{
    /**
     * Handle an incoming request.
     *
     * @param  \Closure(\Illuminate\Http\Request): (\Symfony\Component\HttpFoundation\Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        // 1. Verificar Bearer token dedicado para scrapers (Prometheus / Grafana)
        $configuredToken = config('trustedproxy.metrics_bearer_token');
        if (is_string($configuredToken) && $configuredToken !== '') {
            $providedToken = $request->bearerToken();
            if (is_string($providedToken) && hash_equals($configuredToken, $providedToken)) {
                return $next($request);
            }
        }

        // 2. Verificar usuario Sanctum autenticado con permiso administrativo
        $user = auth('sanctum')->user();
        if ($user instanceof \App\Models\Usuario && $user->hasPermission('ver-configuracion')) {
            return $next($request);
        }

        // 3. Verificar si la IP del cliente (ya resuelta tras TrustCloudflareProxy) es interna
        $allowedIps = config('trustedproxy.metrics_allowed_ips', ['127.0.0.1', '::1', '172.16.0.0/12', '10.0.0.0/8', '192.168.0.0/16']);
        $clientIp = (string) ($request->ip() ?? '');

        if (is_array($allowedIps) && $clientIp !== '' && filter_var($clientIp, FILTER_VALIDATE_IP) !== false) {
            /** @var list<string> $ipList */
            $ipList = array_values(array_filter($allowedIps, static fn (mixed $ip): bool => is_string($ip) && $ip !== ''));
            if ($ipList !== [] && IpUtils::checkIp($clientIp, $ipList)) {
                return $next($request);
            }
        }

        return response()->json([
            'success' => false,
            'message' => 'Acceso denegado al endpoint de métricas internas.',
            'code' => 403,
        ], 403);
    }
}
