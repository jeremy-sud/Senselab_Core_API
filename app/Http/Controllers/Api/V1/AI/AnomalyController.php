<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\AI;

use App\Http\Controllers\Controller;
use App\Services\AI\AnomalyDetectionService;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use OpenApi\Attributes as OA;

#[OA\Tag(
    name: 'AI - Detección de Anomalías',
    description: 'Endpoints para detección de anomalías financieras mediante IA'
)]
class AnomalyController extends Controller
{
    public function __construct(
        private AnomalyDetectionService $anomalyService
    ) {}

    #[OA\Post(
        path: '/api/ai/anomalies/sales',
        operationId: 'detectSalesAnomalies',
        summary: 'Detectar anomalías en ventas',
        description: 'Analiza transacciones de ventas para detectar patrones anómalos usando IA',
        security: [['sanctum' => []]],
        tags: ['AI - Detección de Anomalías'],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['start_date', 'end_date'],
                properties: [
                    new OA\Property(property: 'start_date', type: 'string', format: 'date', example: '2026-01-01'),
                    new OA\Property(property: 'end_date', type: 'string', format: 'date', example: '2026-03-31'),
                    new OA\Property(property: 'sensitivity', type: 'string', enum: ['low', 'medium', 'high'], example: 'medium'),
                ]
            )
        ),
        responses: [
            new OA\Response(response: 200, description: 'Anomalías detectadas exitosamente'),
            new OA\Response(response: 401, description: 'No autenticado'),
            new OA\Response(response: 422, description: 'Datos de validación inválidos'),
            new OA\Response(response: 500, description: 'Error interno del servidor'),
        ]
    )]
    public function detectSalesAnomalies(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'start_date' => 'required|date',
            'end_date' => 'required|date|after_or_equal:start_date',
            'sensitivity' => 'nullable|in:low,medium,high',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Datos de validación inválidos',
                'errors' => $validator->errors(),
            ], 422);
        }

        try {
            $empresaId = $request->user()->empresa_id;
            $startDate = Carbon::parse($request->input('start_date'));

            $this->anomalyService->setEmpresa($empresaId);
            $result = $this->anomalyService->detectSalesAnomalies($startDate);

            return response()->json([
                'success' => true,
                'data' => $result,
                'meta' => [
                    'period' => [
                        'start' => $request->input('start_date'),
                        'end' => $request->input('end_date'),
                    ],
                    'sensitivity' => $request->input('sensitivity', 'medium'),
                    'analyzed_at' => now()->toIso8601String(),
                ],
            ]);
        } catch (\Exception $e) {
            if ($e instanceof \App\Exceptions\DomainException || $e instanceof \Illuminate\Validation\ValidationException || $e instanceof \Illuminate\Auth\Access\AuthorizationException || $e instanceof \Illuminate\Auth\AuthenticationException || $e instanceof \Illuminate\Database\Eloquent\ModelNotFoundException || $e instanceof \Symfony\Component\HttpKernel\Exception\HttpExceptionInterface) {
                throw $e;
            }
            return response()->json([
                'success' => false,
                'message' => 'Error al detectar anomalías en ventas',
                'error' => config('app.debug') ? $e->getMessage() : 'Error interno del servidor',
            ], 500);
        }
    }

    #[OA\Post(
        path: '/api/ai/anomalies/cash-flow',
        operationId: 'detectCashFlowAnomalies',
        summary: 'Detectar anomalías en flujo de caja',
        description: 'Analiza el flujo de caja para identificar movimientos inusuales',
        security: [['sanctum' => []]],
        tags: ['AI - Detección de Anomalías'],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['start_date', 'end_date'],
                properties: [
                    new OA\Property(property: 'start_date', type: 'string', format: 'date', example: '2026-01-01'),
                    new OA\Property(property: 'end_date', type: 'string', format: 'date', example: '2026-03-31'),
                ]
            )
        ),
        responses: [
            new OA\Response(response: 200, description: 'Anomalías de flujo de caja detectadas'),
            new OA\Response(response: 401, description: 'No autenticado'),
            new OA\Response(response: 422, description: 'Datos de validación inválidos'),
            new OA\Response(response: 500, description: 'Error interno del servidor'),
        ]
    )]
    public function detectCashFlowAnomalies(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'start_date' => 'required|date',
            'end_date' => 'required|date|after_or_equal:start_date',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Datos de validación inválidos',
                'errors' => $validator->errors(),
            ], 422);
        }

        try {
            $empresaId = $request->user()->empresa_id;
            $startDate = Carbon::parse($request->input('start_date'));

            $this->anomalyService->setEmpresa($empresaId);
            $result = $this->anomalyService->detectCashAnomalies($startDate);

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
                'message' => 'Error al detectar anomalías en flujo de caja',
                'error' => config('app.debug') ? $e->getMessage() : 'Error interno del servidor',
            ], 500);
        }
    }

    #[OA\Post(
        path: '/api/ai/anomalies/accounting',
        operationId: 'detectAccountingAnomalies',
        summary: 'Detectar anomalías contables',
        description: 'Detecta descuentos excesivos y patrones contables irregulares',
        security: [['sanctum' => []]],
        tags: ['AI - Detección de Anomalías'],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['start_date', 'end_date'],
                properties: [
                    new OA\Property(property: 'start_date', type: 'string', format: 'date', example: '2026-01-01'),
                    new OA\Property(property: 'end_date', type: 'string', format: 'date', example: '2026-03-31'),
                ]
            )
        ),
        responses: [
            new OA\Response(response: 200, description: 'Anomalías contables detectadas'),
            new OA\Response(response: 401, description: 'No autenticado'),
            new OA\Response(response: 422, description: 'Datos de validación inválidos'),
            new OA\Response(response: 500, description: 'Error interno del servidor'),
        ]
    )]
    public function detectAccountingAnomalies(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'start_date' => 'required|date',
            'end_date' => 'required|date|after_or_equal:start_date',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Datos de validación inválidos',
                'errors' => $validator->errors(),
            ], 422);
        }

        try {
            $empresaId = $request->user()->empresa_id;
            $startDate = Carbon::parse($request->input('start_date'));

            $this->anomalyService->setEmpresa($empresaId);
            $result = $this->anomalyService->detectDiscountAnomalies($startDate);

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
                'message' => 'Error al detectar anomalías contables',
                'error' => config('app.debug') ? $e->getMessage() : 'Error interno del servidor',
            ], 500);
        }
    }

    #[OA\Post(
        path: '/api/ai/anomalies/audit',
        operationId: 'runFullAudit',
        summary: 'Ejecutar auditoría completa',
        description: 'Ejecuta un análisis integral de anomalías: ventas, flujo de caja, contabilidad y descuentos',
        security: [['sanctum' => []]],
        tags: ['AI - Detección de Anomalías'],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['start_date', 'end_date'],
                properties: [
                    new OA\Property(property: 'start_date', type: 'string', format: 'date', example: '2026-01-01'),
                    new OA\Property(property: 'end_date', type: 'string', format: 'date', example: '2026-03-31'),
                    new OA\Property(property: 'include_ai_analysis', type: 'boolean', example: true),
                ]
            )
        ),
        responses: [
            new OA\Response(response: 200, description: 'Auditoría completa ejecutada'),
            new OA\Response(response: 401, description: 'No autenticado'),
            new OA\Response(response: 422, description: 'Datos de validación inválidos'),
            new OA\Response(response: 500, description: 'Error interno del servidor'),
        ]
    )]
    public function runFullAudit(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'start_date' => 'required|date',
            'end_date' => 'required|date|after_or_equal:start_date',
            'include_ai_analysis' => 'nullable|boolean',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Datos de validación inválidos',
                'errors' => $validator->errors(),
            ], 422);
        }

        try {
            $empresaId = $request->user()->empresa_id;
            $startDate = Carbon::parse($request->input('start_date'));
            $endDate = Carbon::parse($request->input('end_date'));
            $days = (int) $startDate->diffInDays($endDate);

            $this->anomalyService->setEmpresa($empresaId);
            $result = $this->anomalyService->runFullAnalysis($days);

            return response()->json([
                'success' => true,
                'data' => $result,
                'meta' => [
                    'audit_date' => now()->toIso8601String(),
                    'period' => [
                        'start' => $request->input('start_date'),
                        'end' => $request->input('end_date'),
                    ],
                ],
            ]);
        } catch (\Exception $e) {
            if ($e instanceof \App\Exceptions\DomainException || $e instanceof \Illuminate\Validation\ValidationException || $e instanceof \Illuminate\Auth\Access\AuthorizationException || $e instanceof \Illuminate\Auth\AuthenticationException || $e instanceof \Illuminate\Database\Eloquent\ModelNotFoundException || $e instanceof \Symfony\Component\HttpKernel\Exception\HttpExceptionInterface) {
                throw $e;
            }
            return response()->json([
                'success' => false,
                'message' => 'Error al ejecutar auditoría completa',
                'error' => config('app.debug') ? $e->getMessage() : 'Error interno del servidor',
            ], 500);
        }
    }
}
