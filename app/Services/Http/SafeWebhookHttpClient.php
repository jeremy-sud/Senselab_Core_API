<?php

declare(strict_types=1);

namespace App\Services\Http;

use Closure;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

/**
 * Cliente HTTP endurecido para entrega y prueba de webhooks (SSRF Cero-Bypass).
 *
 * Protecciones implementadas:
 * 1. Allowlist estricta de esquema (`https` en producción; `http`/`https` en entornos no productivos)
 *    y puertos (`[443]` en producción; `[80, 443]` en desarrollo/testing).
 * 2. Resolución completa de registros DNS_A y DNS_AAAA rechazando si CUALQUIER IP pertenece a
 *    rangos privados, reservados, loopback, link-local/metadata, CGNAT (100.64.0.0/10),
 *    ULA IPv6 (fc00::/7), link-local IPv6 (fe80::/10) o IPv4-mapped IPv6 (::ffff:0:0/96).
 * 3. Fijación de IP validada mediante CURLOPT_RESOLVE contra ataques DNS Rebinding (TOCTOU).
 * 4. Deshabilitación estricta de redirecciones (`withoutRedirecting()`) para evitar SSRF vía 301/302/307/308.
 * 5. Sanitización de errores: nunca persiste ni expone cuerpos crudos de respuestas no-2xx.
 */
class SafeWebhookHttpClient
{
    /**
     * Rangos CIDR IPv4 bloqueados (privados, loopback, link-local, CGNAT, multicast, reservados).
     *
     * @var list<string>
     */
    private const BLOCKED_IPV4_CIDRS = [
        '0.0.0.0/8',          // This host / unspecified
        '10.0.0.0/8',         // RFC 1918 private
        '100.64.0.0/10',      // RFC 6598 CGNAT / Tailscale / Shared Address Space
        '127.0.0.0/8',        // Loopback
        '169.254.0.0/16',     // Link-local / Cloud Metadata (AWS/GCP/Azure/DO)
        '172.16.0.0/12',      // RFC 1918 private
        '192.0.0.0/24',       // IETF protocol assignments
        '192.0.2.0/24',       // TEST-NET-1
        '192.168.0.0/16',     // RFC 1918 private
        '198.18.0.0/15',      // Benchmarking
        '198.51.100.0/24',    // TEST-NET-2
        '203.0.113.0/24',     // TEST-NET-3
        '224.0.0.0/4',        // Multicast
        '240.0.0.0/4',        // Reserved / broadcast
    ];

    /**
     * Rangos CIDR IPv6 bloqueados (loopback, unspecified, ULA, link-local, IPv4-mapped, NAT64, multicast).
     *
     * @var list<string>
     */
    private const BLOCKED_IPV6_CIDRS = [
        '::/128',             // Unspecified
        '::1/128',            // Loopback
        '::ffff:0:0/96',      // IPv4-mapped IPv6
        '::/96',              // Deprecated IPv4-compatible IPv6
        '64:ff9b::/96',       // NAT64 well-known prefix
        '100::/64',           // Discard prefix
        '2001:db8::/32',      // Documentation
        'fc00::/7',           // Unique local address (ULA)
        'fe80::/10',          // Link-local
        'ff00::/8',           // Multicast
    ];

    /**
     * Hostnames explícitamente prohibidos independientemente del DNS.
     *
     * @var list<string>
     */
    private const BLOCKED_HOSTNAMES = [
        'localhost',
        'localhost.localdomain',
        'metadata',
        'metadata.google.internal',
        'metadata.goog',
        'instance-data',
        '0.0.0.0',
        '::1',
        '::',
    ];

    /**
     * Resolver DNS opcional para pruebas deterministas (firma: fn(string $host): list<string>).
     *
     * @var (Closure(string): list<string>)|null
     */
    private ?Closure $dnsResolver;

    /**
     * @param (Closure(string): list<string>)|null $dnsResolver
     */
    public function __construct(?Closure $dnsResolver = null)
    {
        $this->dnsResolver = $dnsResolver;
    }

    /**
     * Valida una URL de webhook y devuelve los detalles de conexión seguros (host, puerto e IP fijada).
     *
     * @return array{
     *     valid: bool,
     *     error_key: string|null,
     *     error_params: array<string, mixed>,
     *     error_message: string|null,
     *     host: string|null,
     *     port: int|null,
     *     pinned_ip: string|null,
     *     resolved_ips: list<string>
     * }
     */
    public function validateUrl(string $rawUrl, ?bool $strictProduction = null): array
    {
        $url = trim($rawUrl);

        if ($url === '' || preg_match('/[\x00-\x1F\x7F\s]/', $url) === 1) {
            return $this->invalid('invalid_url', [], 'La URL del webhook no tiene un formato válido.');
        }

        if (filter_var($url, FILTER_VALIDATE_URL) === false) {
            return $this->invalid('invalid_url', [], 'La URL del webhook no tiene un formato válido.');
        }

        $parsed = parse_url($url);
        if (! is_array($parsed) || empty($parsed['host']) || empty($parsed['scheme'])) {
            return $this->invalid('invalid_url', [], 'La URL del webhook no contiene esquema u host válido.');
        }

        // Rechazar credenciales embebidas (user:pass@host) que causan discrepancias de parseo SSRF
        if (isset($parsed['user']) || isset($parsed['pass'])) {
            return $this->invalid('invalid_url', [], 'La URL del webhook no puede incluir credenciales embebidas.');
        }

        $isProduction = $strictProduction ?? app()->environment('production');
        $scheme = strtolower((string) $parsed['scheme']);
        $allowedSchemes = $isProduction ? ['https'] : ['http', 'https'];

        if (! in_array($scheme, $allowedSchemes, true)) {
            return $this->invalid(
                'invalid_scheme',
                ['scheme' => $scheme],
                $isProduction
                    ? 'En producción solo se permiten URLs de webhook con esquema HTTPS.'
                    : 'El esquema de la URL del webhook debe ser HTTP o HTTPS.'
            );
        }

        $port = isset($parsed['port'])
            ? (int) $parsed['port']
            : ($scheme === 'https' ? 443 : 80);

        $allowedPorts = $isProduction ? [443] : [80, 443];
        if (! in_array($port, $allowedPorts, true)) {
            return $this->invalid(
                'blocked_port',
                ['port' => $port],
                "El puerto {$port} no está permitido para webhooks."
            );
        }

        $rawHost = strtolower((string) $parsed['host']);
        $host = trim($rawHost, '[]');

        if ($host === '' || $this->isBlockedHostname($host)) {
            return $this->invalid(
                'blocked_host',
                ['host' => $host],
                "El host '{$host}' está bloqueado por política de seguridad SSRF."
            );
        }

        // Resolver todas las IPs (A y AAAA) o validar literal IP directamente
        $ips = $this->resolveAllIps($host);
        if ($ips === []) {
            return $this->invalid(
                'unresolvable_host',
                ['host' => $host],
                "No se pudo resolver el host '{$host}' a una dirección IP válida."
            );
        }

        // Rechazar si CUALQUIER IP resuelta es privada, reservada o interna
        foreach ($ips as $ip) {
            if (! $this->isPublicSafeIp($ip)) {
                return $this->invalid(
                    'private_network',
                    ['ip' => $ip],
                    "La dirección IP resuelta ({$ip}) pertenece a una red privada o reservada no permitida."
                );
            }
        }

        // Preferir IPv4 para pinning determinista cuando hay dual-stack
        $pinnedIp = $ips[0];
        foreach ($ips as $candidateIp) {
            if (filter_var($candidateIp, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) !== false) {
                $pinnedIp = $candidateIp;
                break;
            }
        }

        return [
            'valid' => true,
            'error_key' => null,
            'error_params' => [],
            'error_message' => null,
            'host' => $host,
            'port' => $port,
            'pinned_ip' => $pinnedIp,
            'resolved_ips' => $ips,
        ];
    }

    /**
     * Envía una petición POST de webhook de forma segura:
     * - Revalida SSRF y resuelve DNS justo antes de conectar.
     * - Fija la IP vía CURLOPT_RESOLVE para bloquear DNS Rebinding (TOCTOU).
     * - Deshabilita redirects (`withoutRedirecting()`).
     * - Nunca retorna cuerpos crudos en respuestas no-2xx.
     *
     * @param array<string, string> $headers
     * @return array{
     *     exitoso: bool,
     *     bloqueado_ssrf: bool,
     *     codigo_respuesta: int|null,
     *     latencia_ms: int,
     *     respuesta: string|null,
     *     error: string|null
     * }
     */
    public function postJson(
        string $url,
        string $payloadJson,
        array $headers = [],
        int $timeoutSeconds = 10,
        ?bool $strictProduction = null
    ): array {
        $startTime = microtime(true);
        $validation = $this->validateUrl($url, $strictProduction);

        if (! $validation['valid'] || $validation['host'] === null || $validation['port'] === null || $validation['pinned_ip'] === null) {
            return [
                'exitoso' => false,
                'bloqueado_ssrf' => true,
                'codigo_respuesta' => null,
                'latencia_ms' => (int) ((microtime(true) - $startTime) * 1000),
                'respuesta' => null,
                'error' => $validation['error_message'] ?? 'URL destino bloqueada por política SSRF.',
            ];
        }

        $host = $validation['host'];
        $port = $validation['port'];
        $pinnedIp = $validation['pinned_ip'];

        $options = [
            'allow_redirects' => false,
        ];

        // Aplicar CURLOPT_RESOLVE cuando el host es un dominio (fija IP validada contra DNS rebinding)
        if (filter_var($host, FILTER_VALIDATE_IP) === false && defined('CURLOPT_RESOLVE')) {
            $resolveIp = str_contains($pinnedIp, ':') ? "[{$pinnedIp}]" : $pinnedIp;
            $curlOptions = [
                CURLOPT_RESOLVE => ["{$host}:{$port}:{$resolveIp}"],
            ];

            if (defined('CURLOPT_PROTOCOLS') && defined('CURLPROTO_HTTPS') && defined('CURLPROTO_HTTP')) {
                $isProduction = $strictProduction ?? app()->environment('production');
                $curlOptions[CURLOPT_PROTOCOLS] = $isProduction
                    ? CURLPROTO_HTTPS
                    : (CURLPROTO_HTTP | CURLPROTO_HTTPS);
            }

            if (defined('CURLOPT_REDIR_PROTOCOLS')) {
                $curlOptions[CURLOPT_REDIR_PROTOCOLS] = 0;
            }

            $options['curl'] = $curlOptions;
        }

        try {
            /** @var Response $response */
            $response = Http::timeout(max(1, min($timeoutSeconds, 60)))
                ->withoutRedirecting()
                ->withOptions($options)
                ->withHeaders($headers)
                ->withBody($payloadJson, 'application/json')
                ->post($url);

            $latencia = (int) ((microtime(true) - $startTime) * 1000);
            $status = $response->status();

            if ($response->redirect()) {
                return [
                    'exitoso' => false,
                    'bloqueado_ssrf' => true,
                    'codigo_respuesta' => $status,
                    'latencia_ms' => $latencia,
                    'respuesta' => null,
                    'error' => "Redirección HTTP {$status} bloqueada por política de seguridad SSRF.",
                ];
            }

            if ($response->successful()) {
                return [
                    'exitoso' => true,
                    'bloqueado_ssrf' => false,
                    'codigo_respuesta' => $status,
                    'latencia_ms' => $latencia,
                    'respuesta' => mb_substr($response->body(), 0, 2000),
                    'error' => null,
                ];
            }

            // Nunca persistir ni devolver el cuerpo crudo de respuestas no-2xx (evita exfiltración SSRF)
            return [
                'exitoso' => false,
                'bloqueado_ssrf' => false,
                'codigo_respuesta' => $status,
                'latencia_ms' => $latencia,
                'respuesta' => null,
                'error' => "El endpoint remoto respondió con código HTTP {$status}.",
            ];
        } catch (ConnectionException) {
            return [
                'exitoso' => false,
                'bloqueado_ssrf' => false,
                'codigo_respuesta' => null,
                'latencia_ms' => (int) ((microtime(true) - $startTime) * 1000),
                'respuesta' => null,
                'error' => 'Error de conexión con el endpoint remoto del webhook.',
            ];
        }
    }

    /**
     * Verifica si una IP (IPv4 o IPv6) es públicamente enrutable y segura contra SSRF.
     */
    public function isPublicSafeIp(string $ip): bool
    {
        $cleanIp = trim($ip, '[]');

        if (filter_var($cleanIp, FILTER_VALIDATE_IP) === false) {
            return false;
        }

        // Rechazar inmediatamente si PHP la clasifica como privada o reservada
        if (filter_var($cleanIp, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false) {
            return false;
        }

        if (filter_var($cleanIp, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) !== false) {
            foreach (self::BLOCKED_IPV4_CIDRS as $cidr) {
                if ($this->ipv4InCidr($cleanIp, $cidr)) {
                    return false;
                }
            }

            return true;
        }

        // IPv6
        foreach (self::BLOCKED_IPV6_CIDRS as $cidr) {
            if ($this->ipv6InCidr($cleanIp, $cidr)) {
                return false;
            }
        }

        return true;
    }

    /**
     * Resuelve TODOS los registros DNS_A y DNS_AAAA de un host (o retorna la IP literal).
     *
     * @return list<string>
     */
    private function resolveAllIps(string $host): array
    {
        if (filter_var($host, FILTER_VALIDATE_IP) !== false) {
            return [$host];
        }

        if ($this->dnsResolver !== null) {
            $custom = ($this->dnsResolver)($host);

            return array_values(array_unique(array_filter(
                $custom,
                static fn (mixed $ip): bool => is_string($ip) && filter_var($ip, FILTER_VALIDATE_IP) !== false
            )));
        }

        $ips = [];

        $aRecords = @dns_get_record($host, DNS_A);
        if (is_array($aRecords)) {
            foreach ($aRecords as $record) {
                if (isset($record['ip']) && is_string($record['ip'])) {
                    $ips[] = $record['ip'];
                }
            }
        }

        $aaaaRecords = @dns_get_record($host, DNS_AAAA);
        if (is_array($aaaaRecords)) {
            foreach ($aaaaRecords as $record) {
                if (isset($record['ipv6']) && is_string($record['ipv6'])) {
                    $ips[] = $record['ipv6'];
                }
            }
        }

        if ($ips === []) {
            $fallback = @gethostbynamel($host);
            if (is_array($fallback)) {
                foreach ($fallback as $ip) {
                    if (is_string($ip) && filter_var($ip, FILTER_VALIDATE_IP) !== false) {
                        $ips[] = $ip;
                    }
                }
            }
        }

        return array_values(array_unique($ips));
    }

    private function isBlockedHostname(string $host): bool
    {
        $normalized = rtrim(strtolower($host), '.');

        if (in_array($normalized, self::BLOCKED_HOSTNAMES, true)) {
            return true;
        }

        return str_ends_with($normalized, '.localhost')
            || str_ends_with($normalized, '.local')
            || str_ends_with($normalized, '.internal')
            || str_ends_with($normalized, '.localdomain');
    }

    private function ipv4InCidr(string $ip, string $cidr): bool
    {
        [$subnet, $bitsStr] = explode('/', $cidr);
        $bits = (int) $bitsStr;

        $ipLong = ip2long($ip);
        $subnetLong = ip2long($subnet);

        if ($ipLong === false || $subnetLong === false) {
            return false;
        }

        $mask = $bits === 0 ? 0 : (-1 << (32 - $bits));

        return ($ipLong & $mask) === ($subnetLong & $mask);
    }

    /**
     * Comparación CIDR IPv6 exacta a nivel de bit (sin error de granularidad de byte).
     */
    private function ipv6InCidr(string $ip, string $cidr): bool
    {
        [$subnet, $bitsStr] = explode('/', $cidr);
        $bits = (int) $bitsStr;

        $ipBin = @inet_pton($ip);
        $subnetBin = @inet_pton($subnet);

        if ($ipBin === false || $subnetBin === false || strlen($ipBin) !== 16 || strlen($subnetBin) !== 16) {
            return false;
        }

        $fullBytes = intdiv($bits, 8);
        $remainderBits = $bits % 8;

        $mask = str_repeat("\xff", $fullBytes);
        if ($remainderBits > 0) {
            $mask .= chr((0xff << (8 - $remainderBits)) & 0xff);
        }
        $mask = str_pad($mask, 16, "\x00");

        return ($ipBin & $mask) === ($subnetBin & $mask);
    }

    /**
     * @param array<string, mixed> $params
     * @return array{
     *     valid: bool,
     *     error_key: string|null,
     *     error_params: array<string, mixed>,
     *     error_message: string|null,
     *     host: string|null,
     *     port: int|null,
     *     pinned_ip: string|null,
     *     resolved_ips: list<string>
     * }
     */
    private function invalid(string $errorKey, array $params, string $message): array
    {
        return [
            'valid' => false,
            'error_key' => $errorKey,
            'error_params' => $params,
            'error_message' => $message,
            'host' => null,
            'port' => null,
            'pinned_ip' => null,
            'resolved_ips' => [],
        ];
    }
}
