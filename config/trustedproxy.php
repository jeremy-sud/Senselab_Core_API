<?php

declare(strict_types=1);

/**
 * Configuración de seguridad perimetral y proxy inverso (Caddy + Cloudflare).
 *
 * Controla qué IPs de proxy pueden reescribir REMOTE_ADDR / cabeceras Cloudflare,
 * el acceso al endpoint Prometheus /api/metrics y el hook On-Demand TLS de Caddy.
 */

$parseList = static function (string $value): array {
    $items = array_filter(array_map('trim', explode(',', $value)), static fn (string $item): bool => $item !== '');

    return array_values($items);
};

$defaultProxies = '127.0.0.1,::1,172.16.0.0/12,10.0.0.0/8,192.168.0.0/16';
$rawProxies = (string) env('TRUSTED_PROXIES', $defaultProxies);

return [
    /*
     * Proxies de confianza (Caddy local, red Docker o '*' solo si se especifica explícitamente).
     */
    'proxies' => $rawProxies === '*' ? '*' : $parseList($rawProxies),

    /*
     * Habilita la lectura de cabeceras CF-Connecting-IP y CF-Visitor únicamente cuando
     * el peer inmediato (REMOTE_ADDR) pertenece a `proxies`.
     */
    'cloudflare_enabled' => filter_var(env('TRUST_CLOUDFLARE_PROXY', true), FILTER_VALIDATE_BOOL),

    /*
     * IPs/CIDRs autorizadas para consultar /api/metrics y /api/health/metrics sin Bearer token.
     */
    'metrics_allowed_ips' => $parseList((string) env('METRICS_ALLOWED_IPS', $defaultProxies)),

    /*
     * Token Bearer opcional para scrapers externos de Prometheus (Grafana Cloud, etc.).
     */
    'metrics_bearer_token' => env('METRICS_BEARER_TOKEN'),

    /*
     * Token interno opcional para el hook On-Demand TLS de Caddy (/api/internal/caddy/ask).
     */
    'caddy_ask_token' => env('CADDY_ASK_TOKEN'),

    /*
     * IPs/CIDRs autorizadas para consultar el hook interno On-Demand TLS de Caddy.
     */
    'caddy_allowed_ips' => $parseList((string) env('CADDY_ALLOWED_IPS', $defaultProxies)),

    /*
     * Destino CNAME oficial esperado para verificar dominios personalizados de inquilinos.
     */
    'custom_domain_cname_target' => strtolower(trim((string) env('TENANT_DOMAIN_CNAME_TARGET', 'cname.scisenselab.com'), '.')),
];
