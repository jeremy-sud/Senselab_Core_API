<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\IpUtils;
use Symfony\Component\HttpFoundation\Response;

/**
 * Middleware para la extracción y validación segura de cabeceras de proxy de Cloudflare.
 *
 * FASE 25.1 + Hardening v5.3.1:
 * Garantiza la lectura de CF-Connecting-IP y CF-Visitor únicamente cuando la petición
 * proviene de un proxy inverso de confianza (Caddy local, red privada Docker o lista
 * configurada en `config('trustedproxy.proxies')`). Previene IP spoofing directo.
 */
class TrustCloudflareProxy
{
    /**
     * Handle an incoming request.
     *
     * @param  \Closure(\Illuminate\Http\Request): (\Symfony\Component\HttpFoundation\Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        // Preservar siempre el peer TCP inmediato antes de cualquier reescritura de REMOTE_ADDR
        $originalRemoteAddr = (string) $request->server->get('REMOTE_ADDR', '');
        if (! $request->server->has('ORIG_REMOTE_ADDR') && $originalRemoteAddr !== '') {
            $request->server->set('ORIG_REMOTE_ADDR', $originalRemoteAddr);
        }

        if (! (bool) config('trustedproxy.cloudflare_enabled', true)) {
            return $next($request);
        }

        if (! $this->isFromTrustedProxy($request)) {
            return $next($request);
        }

        // 1. Extraer IP real del cliente desde Cloudflare si está presente y es válida
        if ($cfConnectingIp = $request->header('CF-Connecting-IP')) {
            $clientIp = trim((string) $cfConnectingIp);
            if (filter_var($clientIp, FILTER_VALIDATE_IP) !== false) {
                $request->server->set('REMOTE_ADDR', $clientIp);
            }
        }

        // 2. Extraer esquema seguro HTTPS desde el objeto JSON CF-Visitor
        if ($cfVisitor = $request->header('CF-Visitor')) {
            $visitor = json_decode((string) $cfVisitor, true);
            if (is_array($visitor) && isset($visitor['scheme']) && $visitor['scheme'] === 'https') {
                $request->server->set('HTTPS', 'on');
                $request->server->set('SERVER_PORT', 443);
            }
        }

        return $next($request);
    }

    /**
     * Verifica si el peer TCP inmediato pertenece a la lista de proxies de confianza.
     */
    private function isFromTrustedProxy(Request $request): bool
    {
        $trustedProxies = config('trustedproxy.proxies', ['127.0.0.1', '::1', '172.16.0.0/12', '10.0.0.0/8', '192.168.0.0/16']);

        if ($trustedProxies === '*' || $trustedProxies === ['*']) {
            return true;
        }

        if (! is_array($trustedProxies) || $trustedProxies === []) {
            return false;
        }

        $remoteAddr = (string) $request->server->get('REMOTE_ADDR', '');
        if ($remoteAddr === '' || filter_var($remoteAddr, FILTER_VALIDATE_IP) === false) {
            return false;
        }

        /** @var list<string> $proxyList */
        $proxyList = array_values(array_filter($trustedProxies, static fn (mixed $ip): bool => is_string($ip) && $ip !== ''));

        return IpUtils::checkIp($remoteAddr, $proxyList);
    }
}
