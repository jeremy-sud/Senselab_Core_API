<?php

declare(strict_types=1);

namespace Tests\Unit\Services\Http;

use App\Services\Http\SafeWebhookHttpClient;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class SafeWebhookHttpClientTest extends TestCase
{
    #[Test]
    public function validate_url_rejects_empty_whitespace_control_chars_and_embedded_credentials(): void
    {
        $client = new SafeWebhookHttpClient(static fn (): array => ['93.184.216.34']);

        $empty = $client->validateUrl('');
        $this->assertFalse($empty['valid']);
        $this->assertSame('invalid_url', $empty['error_key']);

        $this->assertSame('invalid_url', $client->validateUrl("https://example.com/\nfoo")['error_key']);
        $this->assertSame('invalid_url', $client->validateUrl('not-a-url')['error_key']);
        $this->assertSame('invalid_url', $client->validateUrl('https://user:pass@example.com/hook')['error_key']);
        $this->assertSame('invalid_url', $client->validateUrl('https://user@example.com/hook')['error_key']);

        // Leading/trailing whitespace is trimmed and uppercase scheme/host normalized
        $trimmed = $client->validateUrl('  HTTPS://EXAMPLE.COM/hook  ', true);
        $this->assertTrue($trimmed['valid']);
        $this->assertSame('example.com', $trimmed['host']);
        $this->assertSame(443, $trimmed['port']);
    }

    #[Test]
    public function validate_url_enforces_scheme_and_port_allowlists_in_prod_and_non_prod(): void
    {
        $client = new SafeWebhookHttpClient(static fn (): array => ['93.184.216.34']);

        // Production requires https + 443 only
        $httpInProd = $client->validateUrl('http://example.com/hook', true);
        $this->assertFalse($httpInProd['valid']);
        $this->assertSame('invalid_scheme', $httpInProd['error_key']);
        $this->assertSame(['scheme' => 'http'], $httpInProd['error_params']);
        $this->assertStringContainsString('solo se permiten', (string) $httpInProd['error_message']);

        $port8080InProd = $client->validateUrl('https://example.com:8080/hook', true);
        $this->assertFalse($port8080InProd['valid']);
        $this->assertSame('blocked_port', $port8080InProd['error_key']);
        $this->assertSame(['port' => 8080], $port8080InProd['error_params']);

        $httpsInProd = $client->validateUrl('https://example.com/hook', true);
        $this->assertTrue($httpsInProd['valid']);
        $this->assertSame(443, $httpsInProd['port']);
        $this->assertSame('example.com', $httpsInProd['host']);
        $this->assertSame('93.184.216.34', $httpsInProd['pinned_ip']);

        // Non-production allows http:80 and https:443, rejects ftp & non-standard ports (incl. 444)
        $httpInDev = $client->validateUrl('http://example.com/hook', false);
        $this->assertTrue($httpInDev['valid']);
        $this->assertSame(80, $httpInDev['port']);

        $httpsInDev = $client->validateUrl('https://example.com/hook', false);
        $this->assertTrue($httpsInDev['valid']);
        $this->assertSame(443, $httpsInDev['port']);

        $ftpInDev = $client->validateUrl('ftp://example.com/file', false);
        $this->assertFalse($ftpInDev['valid']);
        $this->assertSame('invalid_scheme', $ftpInDev['error_key']);
        $this->assertSame(['scheme' => 'ftp'], $ftpInDev['error_params']);
        $this->assertStringContainsString('HTTP o HTTPS', (string) $ftpInDev['error_message']);

        foreach ([79, 81, 442, 444, 8443] as $blockedPort) {
            $res = $client->validateUrl("https://example.com:{$blockedPort}/hook", false);
            $this->assertFalse($res['valid'], "Port {$blockedPort} should be blocked");
            $this->assertSame('blocked_port', $res['error_key']);
            $this->assertSame(['port' => $blockedPort], $res['error_params']);
        }
    }

    #[Test]
    public function validate_url_blocks_internal_hostnames_and_unresolvable_hosts(): void
    {
        $client = new SafeWebhookHttpClient(static fn (): array => ['93.184.216.34']);

        foreach ([
            'https://localhost/hook' => 'localhost',
            'https://LOCALHOST/hook' => 'localhost',
            'https://localhost./hook' => 'localhost.',
            'https://sub.localhost/hook' => 'sub.localhost',
            'https://printer.local/hook' => 'printer.local',
            'https://metadata.google.internal/computeMetadata' => 'metadata.google.internal',
            'https://service.localdomain/hook' => 'service.localdomain',
        ] as $url => $expectedHost) {
            $res = $client->validateUrl($url, true);
            $this->assertFalse($res['valid'], "Should block {$url}");
            $this->assertSame('blocked_host', $res['error_key']);
            $this->assertSame(['host' => $expectedHost], $res['error_params']);
        }

        $unresolvable = new SafeWebhookHttpClient(static fn (): array => []);
        $res = $unresolvable->validateUrl('https://does-not-exist.example/hook', true);
        $this->assertFalse($res['valid']);
        $this->assertSame('unresolvable_host', $res['error_key']);
        $this->assertSame(['host' => 'does-not-exist.example'], $res['error_params']);
    }

    #[Test]
    public function validate_url_rejects_any_private_ip_and_prefers_ipv4_pinning_on_dual_stack(): void
    {
        // Mixed public + private DNS response must be rejected (zero-bypass)
        $mixedClient = new SafeWebhookHttpClient(static fn (): array => ['93.184.216.34', '10.0.0.5']);
        $mixedRes = $mixedClient->validateUrl('https://dual.example.com/hook', true);
        $this->assertFalse($mixedRes['valid']);
        $this->assertSame('private_network', $mixedRes['error_key']);
        $this->assertSame(['ip' => '10.0.0.5'], $mixedRes['error_params']);

        // Deduplicates, filters empty entries, and reindexes resolved IPs; prefers IPv4 pinning
        $dualPublic = new SafeWebhookHttpClient(static fn (): array => [
            '',
            '2606:2800:220:1:248:1893:25c8:1946',
            '93.184.216.34',
            '93.184.216.34',
        ]);
        $dualRes = $dualPublic->validateUrl('https://dual.example.com/hook', true);
        $this->assertTrue($dualRes['valid']);
        $this->assertSame('93.184.216.34', $dualRes['pinned_ip']);
        $this->assertSame(['2606:2800:220:1:248:1893:25c8:1946', '93.184.216.34'], $dualRes['resolved_ips']);

        // Literal public IPv4 & bracketed public/private IPv6
        $literal = $dualPublic->validateUrl('https://93.184.216.34/hook', true);
        $this->assertTrue($literal['valid']);
        $this->assertSame('93.184.216.34', $literal['pinned_ip']);

        $literalV6 = $dualPublic->validateUrl('https://[2606:2800:220:1:248:1893:25c8:1946]/hook', true);
        $this->assertTrue($literalV6['valid']);
        $this->assertSame('2606:2800:220:1:248:1893:25c8:1946', $literalV6['host']);
        $this->assertSame('2606:2800:220:1:248:1893:25c8:1946', $literalV6['pinned_ip']);

        $loopbackV6 = $dualPublic->validateUrl('https://[::1]/hook', true);
        $this->assertFalse($loopbackV6['valid']);
        $this->assertSame('blocked_host', $loopbackV6['error_key']);

        $linkLocalV6 = $dualPublic->validateUrl('https://[fe80::1]/hook', true);
        $this->assertFalse($linkLocalV6['valid']);
        $this->assertSame('private_network', $linkLocalV6['error_key']);
    }

    #[Test]
    public function is_public_safe_ip_blocks_all_private_cgnat_metadata_and_ipv6_ranges(): void
    {
        $client = new SafeWebhookHttpClient();

        // Public safe IPs (including exact bit-boundary neighbors outside IPv4/IPv6 CIDR blocks)
        foreach ([
            '93.184.216.34',
            '1.1.1.1',
            '100.63.255.255',  // just below 100.64.0.0/10
            '100.128.0.0',     // just above 100.64.0.0/10
            '2606:2800:220:1:248:1893:25c8:1946',
            '[2606:2800:220:1:248:1893:25c8:1946]',
            'fbff:ffff::1',    // just below fc00::/7
            'fe00::1',         // just above fc00::/7
            'fe7f:ffff::1',    // just below fe80::/10
            'fec0::1',         // just above fe80::/10
            '2001:db9::1',     // just above 2001:db8::/32
        ] as $publicIp) {
            $this->assertTrue($client->isPublicSafeIp($publicIp), "Should allow public IP {$publicIp}");
        }

        // Invalid / Private / Reserved / CGNAT / Metadata / IPv6 special ranges (including upper bit boundaries)
        foreach ([
            'not-an-ip',
            '0.0.0.1',
            '10.20.30.40',
            '100.64.0.1',
            '100.127.255.255', // upper bound of 100.64.0.0/10
            '127.0.0.1',
            '169.254.169.254',
            '172.16.0.1',
            '192.0.2.1',
            '192.168.1.1',
            '198.18.0.1',
            '198.51.100.1',
            '203.0.113.1',
            '224.0.0.1',
            '240.0.0.1',
            '::',
            '::1',
            '::ffff:127.0.0.1',
            '64:ff9b::1',
            '2001:db8::1',
            'fc00::1',
            'fd12::1',
            'fdff:ffff::1',    // upper bound of fc00::/7
            'fe80::1',
            'febf:ffff::1',    // upper bound of fe80::/10
            'ff02::1',
        ] as $ip) {
            $this->assertFalse($client->isPublicSafeIp($ip), "Should reject IP {$ip}");
        }
    }

    #[Test]
    public function post_json_blocks_ssrf_without_sending_http_request(): void
    {
        $client = new SafeWebhookHttpClient(static fn (): array => ['93.184.216.34']);
        Http::fake();

        $blocked = $client->postJson('https://127.0.0.1/hook', '{"a":1}', [], 10, true);
        $this->assertFalse($blocked['exitoso']);
        $this->assertTrue($blocked['bloqueado_ssrf']);
        $this->assertNull($blocked['codigo_respuesta']);
        $this->assertNull($blocked['respuesta']);
        $this->assertGreaterThanOrEqual(0, $blocked['latencia_ms']);
        $this->assertStringContainsString('127.0.0.1', (string) $blocked['error']);
        Http::assertNothingSent();
    }

    #[Test]
    public function post_json_handles_success_redirect_non2xx_and_connection_exception(): void
    {
        $client = new SafeWebhookHttpClient(static fn (): array => ['93.184.216.34']);

        Http::fake([
            'https://example.com/ok' => Http::response('A' . str_repeat('x', 2499), 200),
            'https://example.com/redir' => Http::response('', 302, ['Location' => 'http://169.254.169.254/']),
            'https://example.com/fail' => Http::response('SECRET_INTERNAL_BODY', 500),
            'https://example.com/timeout' => static function (): never {
                throw new ConnectionException('Connection timed out');
            },
        ]);

        // 1. Success 200 truncates body at exact 2000 chars starting at offset 0 and forwards headers/body
        $ok = $client->postJson('https://example.com/ok', '{"a":1}', ['X-Sig' => 'abc'], 10, true);
        $this->assertTrue($ok['exitoso']);
        $this->assertFalse($ok['bloqueado_ssrf']);
        $this->assertSame(200, $ok['codigo_respuesta']);
        $this->assertSame(2000, strlen((string) $ok['respuesta']));
        $this->assertStringStartsWith('A', (string) $ok['respuesta']);
        $this->assertNull($ok['error']);

        Http::assertSent(static fn (Request $request): bool => $request->url() === 'https://example.com/ok'
            && $request->hasHeader('X-Sig', 'abc')
            && $request->body() === '{"a":1}');

        // 2. Redirect 302 blocked as SSRF
        $redir = $client->postJson('https://example.com/redir', '{}', [], 10, true);
        $this->assertFalse($redir['exitoso']);
        $this->assertTrue($redir['bloqueado_ssrf']);
        $this->assertSame(302, $redir['codigo_respuesta']);
        $this->assertNull($redir['respuesta']);
        $this->assertStringContainsString('302', (string) $redir['error']);

        // 3. Non-2xx (500) hides raw body to prevent SSRF exfiltration
        $fail = $client->postJson('https://example.com/fail', '{}', [], 10, true);
        $this->assertFalse($fail['exitoso']);
        $this->assertFalse($fail['bloqueado_ssrf']);
        $this->assertSame(500, $fail['codigo_respuesta']);
        $this->assertNull($fail['respuesta']);
        $this->assertStringContainsString('500', (string) $fail['error']);

        // 4. ConnectionException handled cleanly
        $connErr = $client->postJson('https://example.com/timeout', '{}', [], 10, true);
        $this->assertFalse($connErr['exitoso']);
        $this->assertFalse($connErr['bloqueado_ssrf']);
        $this->assertNull($connErr['codigo_respuesta']);
        $this->assertNull($connErr['respuesta']);
        $this->assertNotNull($connErr['error']);
    }

    #[Test]
    public function post_json_configures_curl_dns_pinning_protocols_and_clamped_timeout(): void
    {
        $captured = [];
        Http::fake(static function (Request $request, array $options) use (&$captured) {
            $captured[] = ['url' => $request->url(), 'options' => $options];

            return Http::response('ok', 200);
        });

        // 1. Domain IPv4 in strict production with default timeout (10s)
        $ipv4Client = new SafeWebhookHttpClient(static fn (): array => ['93.184.216.34']);
        $resProd = $ipv4Client->postJson('https://example.com/hook', '{}', [], strictProduction: true);
        $this->assertTrue($resProd['exitoso']);

        $prodOpts = $captured[0]['options'];
        $this->assertFalse($prodOpts['allow_redirects']);
        $this->assertSame(10, $prodOpts['timeout']);
        $this->assertSame(['example.com:443:93.184.216.34'], $prodOpts['curl'][CURLOPT_RESOLVE]);
        $this->assertSame(CURLPROTO_HTTPS, $prodOpts['curl'][CURLOPT_PROTOCOLS]);
        $this->assertSame(0, $prodOpts['curl'][CURLOPT_REDIR_PROTOCOLS]);

        // 2. Domain IPv6 in non-production with clamped low timeout (0 -> 1)
        $ipv6Client = new SafeWebhookHttpClient(static fn (): array => ['2606:2800:220:1:248:1893:25c8:1946']);
        $resDev = $ipv6Client->postJson('http://ipv6.example.com/hook', '{}', [], 0, false);
        $this->assertTrue($resDev['exitoso']);

        $devOpts = $captured[1]['options'];
        $this->assertSame(1, $devOpts['timeout']);
        $this->assertSame(
            ['ipv6.example.com:80:[2606:2800:220:1:248:1893:25c8:1946]'],
            $devOpts['curl'][CURLOPT_RESOLVE]
        );
        $this->assertSame(CURLPROTO_HTTP | CURLPROTO_HTTPS, $devOpts['curl'][CURLOPT_PROTOCOLS]);
        $this->assertSame(0, $devOpts['curl'][CURLOPT_REDIR_PROTOCOLS]);

        // 3. Literal IP skips CURLOPT_RESOLVE and clamps high timeout (120 -> 60)
        $resIp = $ipv4Client->postJson('https://93.184.216.34/hook', '{}', [], 120, true);
        $this->assertTrue($resIp['exitoso']);

        $ipOpts = $captured[2]['options'];
        $this->assertSame(60, $ipOpts['timeout']);
        $this->assertFalse($ipOpts['allow_redirects']);
        $this->assertArrayNotHasKey('curl', $ipOpts);
    }
}
