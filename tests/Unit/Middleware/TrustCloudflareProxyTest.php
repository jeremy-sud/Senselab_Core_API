<?php

declare(strict_types=1);

namespace Tests\Unit\Middleware;

use App\Http\Middleware\TrustCloudflareProxy;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

#[CoversClass(TrustCloudflareProxy::class)]
class TrustCloudflareProxyTest extends TestCase
{
    private TrustCloudflareProxy $middleware;

    protected function setUp(): void
    {
        parent::setUp();
        config()->set('trustedproxy.cloudflare_enabled', true);
        config()->set('trustedproxy.proxies', ['127.0.0.1', '::1', '172.16.0.0/12', '10.0.0.0/8', '192.168.0.0/16']);
        $this->middleware = new TrustCloudflareProxy();
    }

    #[Test]
    public function extracts_valid_client_ip_from_cf_connecting_ip_header(): void
    {
        $request = Request::create('/api/health/live', 'GET');
        $request->server->set('REMOTE_ADDR', '127.0.0.1');
        $request->headers->set('CF-Connecting-IP', '201.200.55.99');

        $this->middleware->handle($request, function ($req) {
            $this->assertEquals('201.200.55.99', $req->server->get('REMOTE_ADDR'));

            return new JsonResponse(['ok' => true]);
        });
    }

    #[Test]
    public function ignores_invalid_cf_connecting_ip_values(): void
    {
        $request = Request::create('/api/health/live', 'GET');
        $request->server->set('REMOTE_ADDR', '127.0.0.1');
        $request->headers->set('CF-Connecting-IP', 'invalid-ip-string');

        $this->middleware->handle($request, function ($req) {
            $this->assertEquals('127.0.0.1', $req->server->get('REMOTE_ADDR'));

            return new JsonResponse(['ok' => true]);
        });
    }

    #[Test]
    public function sets_https_when_cf_visitor_declares_https(): void
    {
        $request = Request::create('http://api.scisenselab.com/api/health', 'GET');
        $request->server->set('REMOTE_ADDR', '127.0.0.1');
        $request->headers->set('CF-Visitor', '{"scheme":"https"}');

        $this->middleware->handle($request, function ($req) {
            $this->assertEquals('on', $req->server->get('HTTPS'));
            $this->assertEquals(443, $req->server->get('SERVER_PORT'));

            return new JsonResponse(['ok' => true]);
        });
    }

    #[Test]
    public function blocks_ip_spoofing_from_untrusted_remote_peer(): void
    {
        $request = Request::create('/api/health/live', 'GET');
        $request->server->set('REMOTE_ADDR', '198.51.100.77');
        $request->headers->set('CF-Connecting-IP', '127.0.0.1');
        $request->headers->set('CF-Visitor', '{"scheme":"https"}');

        $this->middleware->handle($request, function ($req) {
            $this->assertEquals('198.51.100.77', $req->server->get('REMOTE_ADDR'));
            $this->assertNotEquals('on', $req->server->get('HTTPS'));

            return new JsonResponse(['ok' => true]);
        });
    }

    #[Test]
    public function trusts_private_docker_subnet_proxies(): void
    {
        $request = Request::create('/api/health/live', 'GET');
        $request->server->set('REMOTE_ADDR', '172.28.0.5');
        $request->headers->set('CF-Connecting-IP', '186.15.20.30');

        $this->middleware->handle($request, function ($req) {
            $this->assertEquals('186.15.20.30', $req->server->get('REMOTE_ADDR'));

            return new JsonResponse(['ok' => true]);
        });
    }
}
