<?php

declare(strict_types=1);

namespace App\Http\Controllers\API;

use App\Http\Controllers\Controller;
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
        path: '/api/',
        operationId: 'getEcosystemWelcome',
        summary: 'Información general del ecosistema Senselab Core API',
        description: 'Devuelve el estado operacional, versión y mapa oficial de subdominios del ecosistema Senselab.',
        tags: ['Sistema'],
        responses: [
            new OA\Response(
                response: 200,
                description: 'API operacional',
                content: new OA\JsonContent(
                    properties: [
                        new OA\Property(property: 'name', type: 'string', example: 'Senselab Core API 2.0'),
                        new OA\Property(property: 'status', type: 'string', example: 'operational'),
                        new OA\Property(property: 'version', type: 'string', example: '2.0.0'),
                        new OA\Property(property: 'documentation', type: 'string', example: 'https://api.scisenselab.com/api/documentation'),
                    ]
                )
            ),
        ]
    )]
    public function welcome(): JsonResponse
    {
        return response()->json([
            'name' => 'Senselab Core API 2.0',
            'status' => 'operational',
            'version' => '2.0.0',
            'model' => 'Senselab 2.0 — Plataforma Abierta y Gratuita',
            'documentation' => url('/api/documentation'),
            'ecosystem' => [
                'landing' => 'https://scisenselab.com',
                'erp' => 'https://app.scisenselab.com',
                'portal' => 'https://portal.scisenselab.com',
                'blog' => 'https://blog.scisenselab.com',
                'eon_ai' => 'https://eon.scisenselab.com',
                'core_api' => 'https://api.scisenselab.com',
            ],
            'support' => 'contacto@scisenselab.com',
            'github' => 'https://github.com/jeremy-sud/Senselab_Core_API',
        ]);
    }
}
