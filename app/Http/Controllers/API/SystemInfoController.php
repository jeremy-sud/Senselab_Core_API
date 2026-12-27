<?php

declare(strict_types=1);

namespace App\Http\Controllers\API;

use App\Http\Controllers\Controller;
use App\Http\Middleware\SunsetMonitorMiddleware;
use App\Support\AppVersion;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use OpenApi\Attributes as OA;

/**
 * Controlador de información raíz del ecosistema Senselab Core API.
 *
 * Reemplaza los closures en routes/web.php y routes/api.php para habilitar
 * `php artisan route:cache` en producción.
 */
class SystemInfoController extends Controller
{
    /**
     * Redirige la raíz web a la documentación interactiva OpenAPI/Swagger.
     */
    public function redirectToDocumentation(): RedirectResponse
    {
        return redirect('/api/documentation');
    }

    /**
     * Endpoint de bienvenida e información del ecosistema Senselab.
     */
    #[OA\Get(
        path: '/api',
        operationId: 'getEcosystemWelcome',
        summary: 'Información general del ecosistema Senselab Core API',
        description: 'Devuelve el estado operacional, versión SemVer activa, estrategia de versionado (ADR-002) y mapa oficial de subdominios del ecosistema Senselab.',
        tags: ['Sistema'],
        responses: [
            new OA\Response(
                response: 200,
                description: 'API operacional',
                content: new OA\JsonContent(
                    properties: [
                        new OA\Property(property: 'name', type: 'string', example: 'Senselab Core API'),
                        new OA\Property(property: 'status', type: 'string', example: 'operational'),
                        new OA\Property(property: 'version', type: 'string', example: AppVersion::CURRENT),
                        new OA\Property(
                            property: 'api_versioning',
                            type: 'object',
                            properties: [
                                new OA\Property(property: 'strategy', type: 'string', example: 'canonical-uri-semver'),
                                new OA\Property(property: 'canonical_prefix', type: 'string', example: '/api'),
                                new OA\Property(property: 'version_header', type: 'string', example: 'X-API-Version'),
                                new OA\Property(property: 'deprecation_standard', type: 'string', example: 'RFC 8594 / RFC 9745'),
                                new OA\Property(property: 'sunset_date', type: 'string', format: 'date-time', example: SunsetMonitorMiddleware::SUNSET_ISO_DATE),
                            ]
                        ),
                        new OA\Property(property: 'license', type: 'string', example: 'Apache-2.0'),
                        new OA\Property(property: 'documentation', type: 'string', example: 'https://api.scisenselab.com/api/documentation'),
                    ]
                )
            ),
        ]
    )]
    public function welcome(): JsonResponse
    {
        return response()->json([
            'name' => (string) config('app.name', 'Senselab Core API'),
            'status' => 'operational',
            'version' => AppVersion::current(),
            'api_versioning' => [
                'strategy' => 'canonical-uri-semver',
                'canonical_prefix' => AppVersion::CANONICAL_PREFIX,
                'version_header' => AppVersion::HEADER_NAME,
                'deprecation_standard' => 'RFC 8594 / RFC 9745',
                'sunset_date' => SunsetMonitorMiddleware::SUNSET_ISO_DATE,
            ],
            'license' => 'Apache-2.0',
            'documentation' => url('/api/documentation'),
            'ecosystem' => [
                'landing' => 'https://scisenselab.com',
                'erp' => 'https://app.scisenselab.com',
                'portal' => 'https://portal.scisenselab.com',
                'blog' => 'https://blog.scisenselab.com',
                // Eón es únicamente un proyecto IoT independiente de Senselab (sin función actual en Core API ni ERP; la IA utiliza Google Gemini)
                'eon_iot' => 'https://eon.scisenselab.com',
                'core_api' => 'https://api.scisenselab.com',
            ],
            'support' => 'contacto@scisenselab.com',
            'github' => 'https://github.com/jeremy-sud/Senselab_Core_API',
        ]);
    }
}
