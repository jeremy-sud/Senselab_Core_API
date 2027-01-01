<?php

declare(strict_types=1);

namespace App\Http\Controllers\API;

use App\Http\Controllers\Controller;
use App\Http\Requests\SaveBillingCardRequest;
use App\Models\Usuario;
use App\Services\TenantBillingCardService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use OpenApi\Attributes as OA;

/**
 * Controlador para metadatos PCI-DSS seguros de la tarjeta vinculada al inquilino.
 */
class TenantBillingCardController extends Controller
{
    public function __construct(
        private readonly TenantBillingCardService $billingCardService
    ) {
    }

    /**
     * Obtiene los metadatos de la tarjeta vinculada al inquilino, o null si no tiene tarjeta registrada.
     */
    #[OA\Get(
        path: '/api/v5/billing/card',
        operationId: 'getTenantBillingCard',
        summary: 'Obtener tarjeta vinculada del inquilino',
        security: [['sanctum' => []]],
        tags: ['Suscripciones'],
        responses: [
            new OA\Response(
                response: 200,
                description: 'Metadatos de tarjeta vinculada o null si no existe',
                content: new OA\JsonContent(
                    nullable: true,
                    properties: [
                        new OA\Property(property: 'has_card', type: 'boolean', example: true),
                        new OA\Property(property: 'brand', type: 'string', example: 'visa'),
                        new OA\Property(property: 'last4', type: 'string', example: '4242'),
                        new OA\Property(property: 'expDate', type: 'string', example: '12/29'),
                        new OA\Property(property: 'exp_month', type: 'string', example: '12'),
                        new OA\Property(property: 'exp_year', type: 'string', example: '2029'),
                        new OA\Property(property: 'holder', type: 'string', example: 'Carlos Mendoza'),
                    ]
                )
            ),
            new OA\Response(response: 401, description: 'No autenticado'),
            new OA\Response(response: 403, description: 'Sin permiso ver-configuracion'),
        ]
    )]
    public function show(Request $request): JsonResponse
    {
        /** @var Usuario $user */
        $user = $request->user();

        $card = $this->billingCardService->getCard($user);
        if ($card === null) {
            return JsonResponse::fromJsonString('null', 200);
        }

        return response()->json($card);
    }

    /**
     * Registra o actualiza los metadatos seguros (sin PAN/CVC) de la tarjeta del inquilino.
     */
    #[OA\Post(
        path: '/api/v5/billing/card',
        operationId: 'saveTenantBillingCard',
        summary: 'Guardar metadatos de tarjeta vinculada del inquilino',
        security: [['sanctum' => []]],
        tags: ['Suscripciones'],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['brand', 'last4', 'expDate', 'holder'],
                properties: [
                    new OA\Property(property: 'brand', type: 'string', enum: ['visa', 'mastercard', 'amex', 'discover', 'generic'], example: 'visa'),
                    new OA\Property(property: 'last4', type: 'string', example: '4242'),
                    new OA\Property(property: 'expDate', type: 'string', example: '12/29'),
                    new OA\Property(property: 'holder', type: 'string', maxLength: 120, example: 'Carlos Mendoza'),
                    new OA\Property(property: 'stripe_payment_method_id', type: 'string', nullable: true, example: 'pm_1Q2w3e4r5t6y'),
                ]
            )
        ),
        responses: [
            new OA\Response(response: 200, description: 'Tarjeta registrada o actualizada exitosamente'),
            new OA\Response(response: 401, description: 'No autenticado'),
            new OA\Response(response: 403, description: 'Sin permiso editar-configuracion'),
            new OA\Response(response: 422, description: 'Datos inválidos o intento de envío de PAN/CVC'),
        ]
    )]
    public function store(SaveBillingCardRequest $request): JsonResponse
    {
        /** @var array{brand: string, last4: string, expDate: string, holder: string, stripe_payment_method_id?: string|null} $validated */
        $validated = $request->validated();

        /** @var Usuario $user */
        $user = $request->user();

        return response()->json($this->billingCardService->saveCard($user, $validated));
    }

    /**
     * Desvincula la tarjeta registrada del inquilino autenticado.
     */
    #[OA\Delete(
        path: '/api/v5/billing/card',
        operationId: 'deleteTenantBillingCard',
        summary: 'Eliminar tarjeta vinculada del inquilino',
        security: [['sanctum' => []]],
        tags: ['Suscripciones'],
        responses: [
            new OA\Response(
                response: 200,
                description: 'Tarjeta desvinculada correctamente',
                content: new OA\JsonContent(
                    properties: [
                        new OA\Property(property: 'success', type: 'boolean', example: true),
                        new OA\Property(property: 'removed', type: 'boolean', example: true),
                        new OA\Property(property: 'message', type: 'string', example: 'Tarjeta desvinculada correctamente.'),
                    ]
                )
            ),
            new OA\Response(response: 401, description: 'No autenticado'),
            new OA\Response(response: 403, description: 'Sin permiso editar-configuracion'),
        ]
    )]
    public function destroy(Request $request): JsonResponse
    {
        /** @var Usuario $user */
        $user = $request->user();

        $removed = $this->billingCardService->deleteCard($user);

        return response()->json([
            'success' => true,
            'removed' => $removed,
            'message' => 'Tarjeta desvinculada correctamente.',
        ]);
    }
}
