<?php

declare(strict_types=1);

namespace App\Http\Controllers\API;

use App\Http\Controllers\Controller;
use App\Http\Requests\SaveTenantPaymentMethodRequest;
use App\Http\Requests\UpgradeTenantSubscriptionRequest;
use App\Services\TenantSubscriptionService;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use OpenApi\Attributes as OA;

class TenantSubscriptionController extends Controller
{
    public function __construct(
        private readonly TenantSubscriptionService $subscriptionService
    ) {
    }

    /**
     * Obtener el perfil del usuario autenticado con sus límites y uso de cuotas.
     */
    #[OA\Get(
        path: '/api/v5/user/profile',
        operationId: 'getTenantProfile',
        summary: 'Obtener perfil y límites del plan ERP',
        description: 'Retorna la información del usuario junto con su suscripción activa, límites del plan y consumos del mes actual.',
        security: [['sanctum' => []]],
        tags: ['Suscripciones'],
        responses: [
            new OA\Response(
                response: 200,
                description: 'Perfil y límites obtenidos exitosamente',
                content: new OA\JsonContent(
                    properties: [
                        new OA\Property(property: 'status', type: 'string', example: 'success'),
                        new OA\Property(
                            property: 'user',
                            properties: [
                                new OA\Property(property: 'id', type: 'string', example: '1'),
                                new OA\Property(property: 'name', type: 'string', example: 'Jeremy Arias Solano'),
                                new OA\Property(property: 'email', type: 'string', example: 'admin@scisenselab.com'),
                                new OA\Property(property: 'company_name', type: 'string', example: 'Senselab Partners S.A.'),
                                new OA\Property(property: 'twofa_enabled', type: 'boolean', example: true),
                                new OA\Property(
                                    property: 'linked_platforms',
                                    properties: [
                                        new OA\Property(property: 'google', type: 'boolean', example: true),
                                        new OA\Property(property: 'apple', type: 'boolean', example: false),
                                        new OA\Property(property: 'github', type: 'boolean', example: true),
                                        new OA\Property(property: 'microsoft', type: 'boolean', example: false)
                                    ]
                                ),
                                new OA\Property(
                                    property: 'subscription',
                                    properties: [
                                        new OA\Property(property: 'plan', type: 'string', example: 'business'),
                                        new OA\Property(property: 'status', type: 'string', example: 'active'),
                                        new OA\Property(property: 'price', type: 'number', example: 149),
                                        new OA\Property(property: 'billing_period', type: 'string', example: 'annual'),
                                        new OA\Property(
                                            property: 'usage',
                                            properties: [
                                                new OA\Property(
                                                    property: 'active_users',
                                                    properties: [
                                                        new OA\Property(property: 'used', type: 'integer', example: 1),
                                                        new OA\Property(property: 'max', type: 'mixed', example: 'unlimited')
                                                    ]
                                                ),
                                                new OA\Property(
                                                    property: 'invoices_month',
                                                    properties: [
                                                        new OA\Property(property: 'used', type: 'integer', example: 74),
                                                        new OA\Property(property: 'max', type: 'mixed', example: 'unlimited')
                                                    ]
                                                ),
                                                new OA\Property(
                                                    property: 'ai_queries_month',
                                                    properties: [
                                                        new OA\Property(property: 'used', type: 'integer', example: 42),
                                                        new OA\Property(property: 'max', type: 'mixed', example: 'unlimited')
                                                    ]
                                                )
                                            ]
                                        )
                                    ]
                                )
                            ]
                        )
                    ]
                )
            ),
            new OA\Response(
                response: 401,
                description: 'No autenticado'
            )
        ]
    )]
    public function getProfile(Request $request): JsonResponse
    {
        /** @var \App\Models\Usuario $user */
        $user = Auth::user();

        return response()->json($this->subscriptionService->getProfile($user));
    }

    /**
     * Obtener los métodos de pago registrados en Stripe.
     */
    #[OA\Get(
        path: '/api/v5/tenant/payment-methods',
        operationId: 'listTenantPaymentMethods',
        summary: 'Listar métodos de pago registrados en Stripe',
        security: [['sanctum' => []]],
        tags: ['Suscripciones'],
        responses: [
            new OA\Response(response: 200, description: 'Listado de métodos de pago'),
            new OA\Response(response: 401, description: 'No autenticado'),
        ]
    )]
    public function getPaymentMethods(Request $request): JsonResponse
    {
        /** @var \App\Models\Usuario $user */
        $user = Auth::user();

        try {
            return response()->json($this->subscriptionService->getPaymentMethods($user));
        } catch (\Exception $e) {
            if ($e instanceof \App\Exceptions\DomainException || $e instanceof \Illuminate\Validation\ValidationException || $e instanceof \Illuminate\Auth\Access\AuthorizationException || $e instanceof \Illuminate\Auth\AuthenticationException || $e instanceof \Illuminate\Database\Eloquent\ModelNotFoundException || $e instanceof \Symfony\Component\HttpKernel\Exception\HttpExceptionInterface) {
                throw $e;
            }
            Log::error('[Stripe PaymentMethods] Failed to retrieve cards: ' . $e->getMessage());
            return response()->json([
                'error' => 'No se pudieron recuperar las tarjetas desde Stripe.'
            ], 500);
        }
    }

    /**
     * Asociar un PaymentMethod (tarjeta tokenizada) al cliente en Stripe.
     */
    #[OA\Post(
        path: '/api/v5/tenant/payment-methods',
        operationId: 'saveTenantPaymentMethod',
        summary: 'Asociar método de pago Stripe al tenant',
        description: 'Asocia un PaymentMethod tokenizado de Stripe como método predeterminado del cliente.',
        security: [['sanctum' => []]],
        tags: ['Suscripciones'],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                properties: [
                    new OA\Property(property: 'payment_method_id', type: 'string', example: 'pm_1Q2w3e4r5t6y'),
                ]
            )
        ),
        responses: [
            new OA\Response(response: 200, description: 'Método de pago registrado exitosamente'),
            new OA\Response(response: 422, description: 'Datos inválidos o error de Stripe'),
            new OA\Response(response: 503, description: 'Pasarela Stripe no configurada'),
        ]
    )]
    public function savePaymentMethod(SaveTenantPaymentMethodRequest $request): JsonResponse
    {
        /** @var \App\Models\Usuario $user */
        $user = Auth::user();

        try {
            $result = $this->subscriptionService->savePaymentMethod(
                $user,
                (string) $request->validated('payment_method_id')
            );

            return response()->json($result['payload'], $result['status']);
        } catch (\Exception $e) {
            if ($e instanceof \App\Exceptions\DomainException || $e instanceof \Illuminate\Validation\ValidationException || $e instanceof \Illuminate\Auth\Access\AuthorizationException || $e instanceof \Illuminate\Auth\AuthenticationException || $e instanceof \Illuminate\Database\Eloquent\ModelNotFoundException || $e instanceof \Symfony\Component\HttpKernel\Exception\HttpExceptionInterface) {
                throw $e;
            }
            Log::error('[Stripe PaymentMethod Attachment] Failed: ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'message' => 'Error al registrar la tarjeta: ' . $e->getMessage()
            ], 422);
        }
    }

    /**
     * Crear o actualizar la suscripción del inquilino en Stripe.
     */
    #[OA\Post(
        path: '/api/v5/billing/subscription/upgrade',
        operationId: 'upgradeTenantSubscription',
        summary: 'Actualizar plan de suscripción del tenant',
        description: 'Cambia el plan SaaS del tenant y recalcula sus cuotas de usuarios, facturas mensuales y consultas IA.',
        security: [['sanctum' => []]],
        tags: ['Suscripciones'],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['plan'],
                properties: [
                    new OA\Property(property: 'plan', type: 'string', enum: ['free', 'starter', 'pro', 'business', 'enterprise'], example: 'business'),
                ]
            )
        ),
        responses: [
            new OA\Response(response: 200, description: 'Suscripción actualizada'),
            new OA\Response(response: 402, description: 'Método de pago requerido'),
            new OA\Response(response: 422, description: 'Plan inválido o error de pasarela'),
            new OA\Response(response: 503, description: 'Pasarela Stripe no configurada en este entorno'),
        ]
    )]
    public function upgradeSubscription(UpgradeTenantSubscriptionRequest $request): JsonResponse
    {
        /** @var \App\Models\Usuario $user */
        $user = Auth::user();

        try {
            $result = $this->subscriptionService->upgradeSubscription(
                $user,
                (string) $request->validated('plan')
            );

            return response()->json($result['payload'], $result['status']);
        } catch (\Exception $e) {
            if ($e instanceof \App\Exceptions\DomainException || $e instanceof \Illuminate\Validation\ValidationException || $e instanceof \Illuminate\Auth\Access\AuthorizationException || $e instanceof \Illuminate\Auth\AuthenticationException || $e instanceof \Illuminate\Database\Eloquent\ModelNotFoundException || $e instanceof \Symfony\Component\HttpKernel\Exception\HttpExceptionInterface) {
                throw $e;
            }
            Log::error('[Stripe Upgrade] Subscription update failed: ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'message' => 'Error al procesar la suscripción: ' . $e->getMessage()
            ], 422);
        }
    }

    /**
     * Procesar Webhooks de Stripe de manera asíncrona.
     */
    #[OA\Post(
        path: '/api/v5/billing/stripe-webhook',
        operationId: 'handleStripeWebhook',
        summary: 'Receptor firmado de webhooks Stripe',
        tags: ['Suscripciones'],
        responses: [
            new OA\Response(response: 200, description: 'Webhook procesado'),
            new OA\Response(response: 400, description: 'Firma Stripe-Signature inválida'),
            new OA\Response(response: 503, description: 'Stripe o webhook secret no configurado'),
        ]
    )]
    public function handleStripeWebhook(Request $request): JsonResponse
    {
        $result = $this->subscriptionService->handleStripeWebhook(
            $request->getContent(),
            $request->header('Stripe-Signature')
        );

        return response()->json($result['payload'], $result['status']);
    }
}
