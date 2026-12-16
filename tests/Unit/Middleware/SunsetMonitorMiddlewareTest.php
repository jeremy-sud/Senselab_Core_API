<?php

declare(strict_types=1);

namespace Tests\Unit\Middleware;

use App\Http\Middleware\SunsetMonitorMiddleware;
use App\Support\AppVersion;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Tests para SunsetMonitorMiddleware
 */
#[CoversClass(SunsetMonitorMiddleware::class)]
class SunsetMonitorMiddlewareTest extends TestCase
{
    private SunsetMonitorMiddleware $middleware;

    protected function setUp(): void
    {
        parent::setUp();
        $this->middleware = new SunsetMonitorMiddleware();
    }

    #[Test]
    public function injects_deprecation_sunset_and_api_version_headers_on_v4_routes(): void
    {
        $request = Request::create('/api/v4/users', 'GET');
        $response = new JsonResponse(['data' => []]);

        $result = $this->middleware->handle($request, fn () => $response);

        $this->assertSame(AppVersion::current(), $result->headers->get(AppVersion::HEADER_NAME));
        $this->assertTrue($result->headers->has('Deprecation'));
        $this->assertTrue($result->headers->has('Sunset'));
        $this->assertSame('@1797206400', $result->headers->get('Deprecation'));
        $this->assertSame('Sun, 14 Mar 2027 23:59:59 GMT', $result->headers->get('Sunset'));
        $this->assertStringContainsString('rel="successor-version"', (string) $result->headers->get('Link'));
    }

    #[Test]
    public function injects_api_version_without_deprecation_headers_on_canonical_api_routes(): void
    {
        $request = Request::create('/api/v5/users', 'GET');
        $response = new JsonResponse(['data' => []]);

        $result = $this->middleware->handle($request, fn () => $response);

        $this->assertSame(AppVersion::current(), $result->headers->get(AppVersion::HEADER_NAME));
        $this->assertFalse($result->headers->has('Deprecation'));
        $this->assertFalse($result->headers->has('Sunset'));
    }

    #[Test]
    public function injects_api_version_on_api_root_and_skips_non_api_routes(): void
    {
        $apiRoot = $this->middleware->handle(
            Request::create('/api', 'GET'),
            fn () => new JsonResponse(['status' => 'operational'])
        );
        $this->assertSame(AppVersion::current(), $apiRoot->headers->get(AppVersion::HEADER_NAME));

        $webRoot = $this->middleware->handle(
            Request::create('/', 'GET'),
            fn () => new JsonResponse(['ok' => true])
        );
        $this->assertFalse($webRoot->headers->has(AppVersion::HEADER_NAME));
    }
}
