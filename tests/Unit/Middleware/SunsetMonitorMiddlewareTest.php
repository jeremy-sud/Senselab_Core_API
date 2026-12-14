<?php

declare(strict_types=1);

namespace Tests\Unit\Middleware;

use App\Http\Middleware\SunsetMonitorMiddleware;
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
    public function injects_deprecation_and_sunset_headers_on_v4_routes(): void
    {
        $request = Request::create('/api/v4/users', 'GET');
        $response = new JsonResponse(['data' => []]);

        $result = $this->middleware->handle($request, fn () => $response);

        $this->assertTrue($result->headers->has('Deprecation'));
        $this->assertTrue($result->headers->has('Sunset'));
        $this->assertSame('@1797206400', $result->headers->get('Deprecation'));
        $this->assertSame('Sun, 14 Mar 2027 23:59:59 GMT', $result->headers->get('Sunset'));
        $this->assertStringContainsString('rel="successor-version"', (string) $result->headers->get('Link'));
    }

    #[Test]
    public function does_not_inject_deprecation_and_sunset_headers_on_other_routes(): void
    {
        $request = Request::create('/api/v5/users', 'GET');
        $response = new JsonResponse(['data' => []]);

        $result = $this->middleware->handle($request, fn () => $response);

        $this->assertFalse($result->headers->has('Deprecation'));
        $this->assertFalse($result->headers->has('Sunset'));
    }
}
