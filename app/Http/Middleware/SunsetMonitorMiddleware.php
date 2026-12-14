<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Middleware RFC 8594 (`Deprecation`, `Sunset`, `Link: rel="successor-version"`) — FASE 52 (Decision D5).
 *
 * Emite cabeceras estándar sobre rutas alias/heredadas para guiar a clientes hacia el contrato
 * canónico `/api/*` con ventana de apagado de 90 días (ver docs/architecture/ADR-002-api-versioning-canonical-strategy.md).
 */
class SunsetMonitorMiddleware
{
    private const string DEPRECATION_DATE = '@1797206400'; // 2026-12-14T00:00:00Z (RFC 9745)

    private const string SUNSET_HTTP_DATE = 'Sun, 14 Mar 2027 23:59:59 GMT';

    /**
     * Mapa de patrones de alias deprecados → URI sucesora canónica.
     *
     * @var array<string, string>
     */
    private const array DEPRECATED_ALIASES = [
        'api/v4/*' => '/api',
        'api/auth/*' => '/api',
        'api/user' => '/api/me',
        'api/ai/ocr/invoice' => '/api/ai/ocr/scan',
        'api/ai/ocr/batch' => '/api/ai/ocr/scan-multiple',
        'api/ai/ocr/capabilities' => '/api/ai/ocr/status',
        'api/v5/tenant/usage-limits' => '/api/v5/user/profile',
        'api/v5/tenant/billing' => '/api/v5/user/profile',
        'api/v5/tenant/change-plan' => '/api/v5/billing/subscription/upgrade',
        'api/horarios-ruta/*/seatmap' => '/api/v1/transport/trips/{trip}/seatmap',
        'api/horarios-ruta/*/hold-seat' => '/api/v1/transport/trips/{trip}/hold-seat',
        'api/horarios-ruta/*/release-seat' => '/api/v1/transport/trips/{trip}/release-seat',
        'api/tiquetes/cambiar-viaje' => '/api/v1/transport/tickets/change-trip',
        'api/tiquetes/verificar-reserva-fallida' => '/api/v1/transport/tickets/verify-failed-booking',
    ];

    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        foreach (self::DEPRECATED_ALIASES as $pattern => $successor) {
            if ($request->is($pattern)) {
                $response->headers->set('Deprecation', self::DEPRECATION_DATE);
                $response->headers->set('Sunset', self::SUNSET_HTTP_DATE);
                $response->headers->set('Link', sprintf('<%s>; rel="successor-version"', $successor), false);
                break;
            }
        }

        return $response;
    }
}
