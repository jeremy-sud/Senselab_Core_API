<?php

declare(strict_types=1);

namespace App\Http\Controllers\API;

use App\Http\Controllers\Controller;
use App\Http\Requests\UpdateUserPreferencesRequest;
use App\Models\Usuario;
use App\Services\UserPreferenceService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use OpenApi\Attributes as OA;

/**
 * Controlador de preferencias persistidas del usuario autenticado.
 */
class UserPreferenceController extends Controller
{
    public function __construct(
        private readonly UserPreferenceService $preferenceService
    ) {
    }

    /**
     * Obtiene las preferencias actuales del usuario autenticado.
     */
    #[OA\Get(
        path: '/api/v5/user/preferences',
        operationId: 'getUserPreferences',
        summary: 'Obtener preferencias del usuario autenticado',
        security: [['sanctum' => []]],
        tags: ['Portal B2B'],
        responses: [
            new OA\Response(
                response: 200,
                description: 'Preferencias actuales del usuario',
                content: new OA\JsonContent(
                    properties: [
                        new OA\Property(property: 'newsletter', type: 'boolean', example: true),
                        new OA\Property(property: 'subscribe_newsletter', type: 'boolean', example: true),
                    ]
                )
            ),
            new OA\Response(response: 401, description: 'No autenticado'),
        ]
    )]
    public function show(Request $request): JsonResponse
    {
        /** @var Usuario $user */
        $user = $request->user();

        return response()->json($this->preferenceService->getPreferences($user));
    }

    /**
     * Actualiza y persiste las preferencias del usuario autenticado.
     */
    #[OA\Post(
        path: '/api/v5/user/preferences',
        operationId: 'updateUserPreferences',
        summary: 'Actualizar preferencias del usuario autenticado',
        security: [['sanctum' => []]],
        tags: ['Portal B2B'],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                properties: [
                    new OA\Property(property: 'newsletter', type: 'boolean', example: true),
                    new OA\Property(property: 'subscribe_newsletter', type: 'boolean', example: true),
                ]
            )
        ),
        responses: [
            new OA\Response(
                response: 200,
                description: 'Preferencias actualizadas correctamente',
                content: new OA\JsonContent(
                    properties: [
                        new OA\Property(property: 'newsletter', type: 'boolean', example: true),
                        new OA\Property(property: 'subscribe_newsletter', type: 'boolean', example: true),
                    ]
                )
            ),
            new OA\Response(response: 401, description: 'No autenticado'),
            new OA\Response(response: 422, description: 'Datos inválidos'),
        ]
    )]
    public function update(UpdateUserPreferencesRequest $request): JsonResponse
    {
        /** @var array{newsletter?: bool, subscribe_newsletter?: bool} $validated */
        $validated = $request->validated();

        /** @var Usuario $user */
        $user = $request->user();

        return response()->json($this->preferenceService->updatePreferences($user, $validated));
    }
}
