<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\AI;

use App\Http\Controllers\Controller;
use App\Http\Requests\AI\GenerateAiReportRequest;
use App\Http\Requests\AI\GenerateCustomContentRequest;
use App\Http\Requests\AI\GenerateInvoiceEmailRequest;
use App\Http\Requests\AI\GeneratePaymentReminderRequest;
use App\Http\Requests\AI\GenerateThankYouEmailRequest;
use App\Services\AI\ContentContextService;
use App\Services\AI\ContentGeneratorService;
use Illuminate\Http\JsonResponse;
use OpenApi\Attributes as OA;

#[OA\Tag(
    name: 'AI - Generación de Contenido',
    description: 'Endpoints para generación automática de emails, recordatorios, descripciones y reportes usando IA'
)]
class ContentController extends Controller
{
    public function __construct(
        private ContentGeneratorService $contentService,
        private ContentContextService $contextService
    ) {
    }

    #[OA\Post(
        path: '/api/ai/content/payment-reminder',
        operationId: 'generatePaymentReminder',
        summary: 'Generar recordatorio de pago',
        description: 'Genera un recordatorio de pago personalizado para un cliente con facturas pendientes',
        security: [['sanctum' => []]],
        tags: ['AI - Generación de Contenido'],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['cliente_id'],
                properties: [
                    new OA\Property(property: 'cliente_id', type: 'integer', example: 1),
                    new OA\Property(property: 'factura_ids', type: 'array', items: new OA\Items(type: 'integer')),
                    new OA\Property(property: 'tone', type: 'string', enum: ['friendly', 'formal', 'urgent'], example: 'friendly'),
                ]
            )
        ),
        responses: [
            new OA\Response(response: 200, description: 'Recordatorio generado exitosamente'),
            new OA\Response(response: 401, description: 'No autenticado'),
            new OA\Response(response: 404, description: 'No se encontraron facturas pendientes'),
            new OA\Response(response: 422, description: 'Datos de validación inválidos'),
            new OA\Response(response: 500, description: 'Error interno del servidor'),
        ]
    )]
    public function generatePaymentReminder(GeneratePaymentReminderRequest $request): JsonResponse
    {
        $validated = $request->validated();

        try {
            $empresaId = (int) $this->authenticatedUser($request)->empresa_id;
            $this->contentService->setEmpresa($this->contextService->getEmpresaContext($empresaId));

            $documentoIds = $validated['cuenta_cobrar_ids']
                ?? $validated['venta_ids']
                ?? $validated['factura_ids']
                ?? null;

            $cuentaCobrar = $this->contextService->getPendingReceivableContext(
                $empresaId,
                (int) $validated['cliente_id'],
                is_array($documentoIds) ? array_map('intval', $documentoIds) : null
            );

            if ($cuentaCobrar === null) {
                return response()->json([
                    'success' => false,
                    'message' => 'No se encontraron facturas o cuentas por cobrar pendientes para este cliente',
                ], 404);
            }

            $tone = (string) ($validated['tone'] ?? 'friendly');
            $tipo = match ($tone) {
                'urgent' => 'cobro_urgente',
                'formal' => 'recordatorio_formal',
                default => 'recordatorio_amigable',
            };

            $result = $this->contentService->generatePaymentReminder($cuentaCobrar, $tipo);

            return response()->json([
                'success' => true,
                'data' => $result,
            ]);
        } catch (\Exception $e) {
            if ($e instanceof \App\Exceptions\DomainException || $e instanceof \Illuminate\Validation\ValidationException || $e instanceof \Illuminate\Auth\Access\AuthorizationException || $e instanceof \Illuminate\Auth\AuthenticationException || $e instanceof \Illuminate\Database\Eloquent\ModelNotFoundException || $e instanceof \Symfony\Component\HttpKernel\Exception\HttpExceptionInterface) {
                throw $e;
            }
            return response()->json([
                'success' => false,
                'message' => 'Error al generar recordatorio de pago',
                'error' => config('app.debug') ? $e->getMessage() : 'Error interno del servidor',
            ], 500);
        }
    }

    #[OA\Post(
        path: '/api/ai/content/thank-you',
        operationId: 'generateThankYouEmail',
        summary: 'Generar mensaje de agradecimiento',
        description: 'Genera un mensaje de agradecimiento personalizado (WhatsApp/email) para un cliente',
        security: [['sanctum' => []]],
        tags: ['AI - Generación de Contenido'],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['cliente_id'],
                properties: [
                    new OA\Property(property: 'cliente_id', type: 'integer', example: 1),
                    new OA\Property(property: 'context', type: 'string', enum: ['payment', 'purchase', 'loyalty', 'referral'], example: 'purchase'),
                ]
            )
        ),
        responses: [
            new OA\Response(response: 200, description: 'Mensaje generado exitosamente'),
            new OA\Response(response: 401, description: 'No autenticado'),
            new OA\Response(response: 422, description: 'Datos de validación inválidos'),
            new OA\Response(response: 500, description: 'Error interno del servidor'),
        ]
    )]
    public function generateThankYouEmail(GenerateThankYouEmailRequest $request): JsonResponse
    {
        $validated = $request->validated();

        try {
            $empresaId = (int) $this->authenticatedUser($request)->empresa_id;
            $this->contentService->setEmpresa($this->contextService->getEmpresaContext($empresaId));

            $cliente = $this->contextService->getClienteContext($empresaId, (int) $validated['cliente_id']);
            if ($cliente === null) {
                return response()->json([
                    'success' => false,
                    'message' => 'Cliente no encontrado',
                ], 404);
            }

            $cuentaCobrar = [
                'cliente_nombre' => $cliente['nombre'],
                'numero_factura' => 'Agradecimiento',
                'saldo_pendiente' => 0,
                'dias_mora' => 0,
            ];

            $result = $this->contentService->generateWhatsAppMessage($cuentaCobrar, 'agradecimiento');

            return response()->json([
                'success' => true,
                'data' => $result,
            ]);
        } catch (\Exception $e) {
            if ($e instanceof \App\Exceptions\DomainException || $e instanceof \Illuminate\Validation\ValidationException || $e instanceof \Illuminate\Auth\Access\AuthorizationException || $e instanceof \Illuminate\Auth\AuthenticationException || $e instanceof \Illuminate\Database\Eloquent\ModelNotFoundException || $e instanceof \Symfony\Component\HttpKernel\Exception\HttpExceptionInterface) {
                throw $e;
            }
            return response()->json([
                'success' => false,
                'message' => 'Error al generar email de agradecimiento',
                'error' => config('app.debug') ? $e->getMessage() : 'Error interno del servidor',
            ], 500);
        }
    }

    #[OA\Post(
        path: '/api/ai/content/invoice-email',
        operationId: 'generateInvoiceEmail',
        summary: 'Generar email de factura',
        description: 'Genera un email formal con carta de cobro para acompañar el envío de una factura',
        security: [['sanctum' => []]],
        tags: ['AI - Generación de Contenido'],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['factura_id'],
                properties: [
                    new OA\Property(property: 'factura_id', type: 'integer', example: 1),
                    new OA\Property(property: 'include_details', type: 'boolean', example: true),
                ]
            )
        ),
        responses: [
            new OA\Response(response: 200, description: 'Email generado exitosamente'),
            new OA\Response(response: 401, description: 'No autenticado'),
            new OA\Response(response: 404, description: 'Factura no encontrada'),
            new OA\Response(response: 422, description: 'Datos de validación inválidos'),
            new OA\Response(response: 500, description: 'Error interno del servidor'),
        ]
    )]
    public function generateInvoiceEmail(GenerateInvoiceEmailRequest $request): JsonResponse
    {
        $validated = $request->validated();

        try {
            $empresaId = (int) $this->authenticatedUser($request)->empresa_id;
            $documentId = (int) ($validated['venta_id'] ?? $validated['factura_id']);

            $this->contentService->setEmpresa($this->contextService->getEmpresaContext($empresaId));
            $cuentaCobrar = $this->contextService->getInvoiceDocumentContext($empresaId, $documentId);

            if ($cuentaCobrar === null) {
                return response()->json([
                    'success' => false,
                    'message' => 'Factura no encontrada',
                ], 404);
            }

            $result = $this->contentService->generateFormalLetter($cuentaCobrar);

            return response()->json([
                'success' => true,
                'data' => $result,
            ]);
        } catch (\Exception $e) {
            if ($e instanceof \App\Exceptions\DomainException || $e instanceof \Illuminate\Validation\ValidationException || $e instanceof \Illuminate\Auth\Access\AuthorizationException || $e instanceof \Illuminate\Auth\AuthenticationException || $e instanceof \Illuminate\Database\Eloquent\ModelNotFoundException || $e instanceof \Symfony\Component\HttpKernel\Exception\HttpExceptionInterface) {
                throw $e;
            }
            return response()->json([
                'success' => false,
                'message' => 'Error al generar email de factura',
                'error' => config('app.debug') ? $e->getMessage() : 'Error interno del servidor',
            ], 500);
        }
    }

    #[OA\Post(
        path: '/api/ai/content/report',
        operationId: 'generateAIReport',
        summary: 'Generar reporte narrativo con IA',
        description: 'Genera un reporte narrativo sobre un período específico usando IA',
        security: [['sanctum' => []]],
        tags: ['AI - Generación de Contenido'],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['start_date', 'end_date'],
                properties: [
                    new OA\Property(property: 'start_date', type: 'string', format: 'date', example: '2026-01-01'),
                    new OA\Property(property: 'end_date', type: 'string', format: 'date', example: '2026-03-31'),
                    new OA\Property(property: 'report_type', type: 'string', enum: ['sales', 'financial', 'inventory', 'general'], example: 'general'),
                ]
            )
        ),
        responses: [
            new OA\Response(response: 200, description: 'Reporte generado exitosamente'),
            new OA\Response(response: 401, description: 'No autenticado'),
            new OA\Response(response: 422, description: 'Datos de validación inválidos'),
            new OA\Response(response: 500, description: 'Error interno del servidor'),
        ]
    )]
    public function generateReport(GenerateAiReportRequest $request): JsonResponse
    {
        $validated = $request->validated();

        try {
            $empresaId = (int) $this->authenticatedUser($request)->empresa_id;
            $reportType = (string) ($validated['report_type'] ?? 'general');

            $this->contentService->setEmpresa($this->contextService->getEmpresaContext($empresaId));

            $datos = [
                'tipo_reporte' => $reportType,
                'fecha_inicio' => $validated['start_date'],
                'fecha_fin' => $validated['end_date'],
                'monto' => 0,
            ];

            $result = $this->contentService->generateNotification('meta_alcanzada', $datos);

            return response()->json([
                'success' => true,
                'data' => $result,
                'meta' => [
                    'generated_at' => now()->toIso8601String(),
                    'period' => [
                        'start' => $validated['start_date'],
                        'end' => $validated['end_date'],
                    ],
                ],
            ]);
        } catch (\Exception $e) {
            if ($e instanceof \App\Exceptions\DomainException || $e instanceof \Illuminate\Validation\ValidationException || $e instanceof \Illuminate\Auth\Access\AuthorizationException || $e instanceof \Illuminate\Auth\AuthenticationException || $e instanceof \Illuminate\Database\Eloquent\ModelNotFoundException || $e instanceof \Symfony\Component\HttpKernel\Exception\HttpExceptionInterface) {
                throw $e;
            }
            return response()->json([
                'success' => false,
                'message' => 'Error al generar reporte',
                'error' => config('app.debug') ? $e->getMessage() : 'Error interno del servidor',
            ], 500);
        }
    }

    #[OA\Post(
        path: '/api/ai/content/custom',
        operationId: 'generateCustomContent',
        summary: 'Generar contenido personalizado',
        description: 'Genera contenido personalizado a partir de un prompt libre, opcionalmente vinculado a un producto',
        security: [['sanctum' => []]],
        tags: ['AI - Generación de Contenido'],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['prompt'],
                properties: [
                    new OA\Property(property: 'prompt', type: 'string', maxLength: 1000, example: 'Genera descripción de producto'),
                    new OA\Property(property: 'producto_id', type: 'integer', example: 1),
                    new OA\Property(property: 'type', type: 'string', enum: ['email', 'sms', 'social', 'notification', 'product'], example: 'product'),
                ]
            )
        ),
        responses: [
            new OA\Response(response: 200, description: 'Contenido generado exitosamente'),
            new OA\Response(response: 401, description: 'No autenticado'),
            new OA\Response(response: 422, description: 'Datos de validación inválidos'),
            new OA\Response(response: 500, description: 'Error interno del servidor'),
        ]
    )]
    public function generateCustomContent(GenerateCustomContentRequest $request): JsonResponse
    {
        $validated = $request->validated();

        try {
            $empresaId = (int) $this->authenticatedUser($request)->empresa_id;
            $type = (string) ($validated['type'] ?? 'product');

            $this->contentService->setEmpresa($this->contextService->getEmpresaContext($empresaId));

            if ($type === 'product' && isset($validated['producto_id'])) {
                $producto = $this->contextService->getProductContext($empresaId, (int) $validated['producto_id']);

                if ($producto !== null) {
                    $result = $this->contentService->generateProductDescription([
                        'nombre' => $producto['nombre'],
                        'categoria' => $producto['categoria'],
                        'caracteristicas' => $producto['descripcion'],
                        'precio' => $producto['precio_venta'],
                        'id' => $producto['id'],
                    ]);

                    return response()->json([
                        'success' => true,
                        'data' => $result,
                    ]);
                }
            }

            $result = $this->contentService->generateNotification('meta_alcanzada', [
                'prompt' => (string) $validated['prompt'],
                'monto' => 0,
            ]);

            return response()->json([
                'success' => true,
                'data' => $result,
            ]);
        } catch (\Exception $e) {
            if ($e instanceof \App\Exceptions\DomainException || $e instanceof \Illuminate\Validation\ValidationException || $e instanceof \Illuminate\Auth\Access\AuthorizationException || $e instanceof \Illuminate\Auth\AuthenticationException || $e instanceof \Illuminate\Database\Eloquent\ModelNotFoundException || $e instanceof \Symfony\Component\HttpKernel\Exception\HttpExceptionInterface) {
                throw $e;
            }
            return response()->json([
                'success' => false,
                'message' => 'Error al generar contenido personalizado',
                'error' => config('app.debug') ? $e->getMessage() : 'Error interno del servidor',
            ], 500);
        }
    }
}
