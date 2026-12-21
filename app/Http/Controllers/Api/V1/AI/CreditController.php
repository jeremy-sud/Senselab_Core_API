<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\AI;

use App\Http\Controllers\Controller;
use App\Http\Requests\AI\BatchCalculateCreditRequest;
use App\Http\Requests\AI\CreditRankingRequest;
use App\Http\Requests\AI\EvaluateCreditTransactionRequest;
use App\Services\AI\CreditScoringService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use OpenApi\Attributes as OA;

#[OA\Tag(
    name: 'AI - Credit Scoring',
    description: 'Endpoints para análisis de riesgo crediticio y scoring de clientes mediante IA'
)]
class CreditController extends Controller
{
    public function __construct(
        private CreditScoringService $creditService
    ) {
    }

    #[OA\Get(
        path: '/api/ai/credit/score/{clienteId}',
        operationId: 'calculateCreditScore',
        summary: 'Calcular score de crédito',
        description: 'Calcula el score de crédito (0-100) de un cliente usando análisis de IA',
        security: [['sanctum' => []]],
        tags: ['AI - Credit Scoring'],
        parameters: [
            new OA\Parameter(name: 'clienteId', in: 'path', required: true, description: 'ID del cliente', schema: new OA\Schema(type: 'integer')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Score calculado exitosamente'),
            new OA\Response(response: 401, description: 'No autenticado'),
            new OA\Response(response: 404, description: 'Cliente no encontrado'),
            new OA\Response(response: 500, description: 'Error interno del servidor'),
        ]
    )]
    public function calculateScore(Request $request, int $clienteId): JsonResponse
    {
        try {
            $empresaId = (int) $this->authenticatedUser($request)->empresa_id;

            $this->creditService->setEmpresa($empresaId);
            $this->creditService->assertClienteBelongsToEmpresa($clienteId);
            $result = $this->creditService->calculateScore($clienteId);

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
                'message' => 'Error al calcular score de crédito',
                'error' => config('app.debug') ? $e->getMessage() : 'Error interno del servidor',
            ], 500);
        }
    }

    #[OA\Get(
        path: '/api/ai/credit/analysis/{clienteId}',
        operationId: 'getDetailedCreditAnalysis',
        summary: 'Análisis detallado de crédito',
        description: 'Obtiene análisis de crédito detallado con factores de riesgo desglosados',
        security: [['sanctum' => []]],
        tags: ['AI - Credit Scoring'],
        parameters: [
            new OA\Parameter(name: 'clienteId', in: 'path', required: true, description: 'ID del cliente', schema: new OA\Schema(type: 'integer')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Análisis detallado generado'),
            new OA\Response(response: 401, description: 'No autenticado'),
            new OA\Response(response: 404, description: 'Cliente no encontrado'),
            new OA\Response(response: 500, description: 'Error interno del servidor'),
        ]
    )]
    public function getDetailedAnalysis(Request $request, int $clienteId): JsonResponse
    {
        try {
            $empresaId = (int) $this->authenticatedUser($request)->empresa_id;

            $this->creditService->setEmpresa($empresaId);
            $this->creditService->assertClienteBelongsToEmpresa($clienteId);
            $result = $this->creditService->calculateScore($clienteId);

            // Enriquecer con análisis
            $result['detailed'] = true;
            $result['analyzed_at'] = now()->toIso8601String();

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
                'message' => 'Error al obtener análisis detallado',
                'error' => config('app.debug') ? $e->getMessage() : 'Error interno del servidor',
            ], 500);
        }
    }

    #[OA\Get(
        path: '/api/ai/credit/limit/{clienteId}',
        operationId: 'recommendCreditLimit',
        summary: 'Recomendar límite de crédito',
        description: 'Simula y recomienda un límite de crédito apropiado para el cliente',
        security: [['sanctum' => []]],
        tags: ['AI - Credit Scoring'],
        parameters: [
            new OA\Parameter(name: 'clienteId', in: 'path', required: true, description: 'ID del cliente', schema: new OA\Schema(type: 'integer')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Límite de crédito recomendado'),
            new OA\Response(response: 401, description: 'No autenticado'),
            new OA\Response(response: 404, description: 'Cliente no encontrado'),
            new OA\Response(response: 500, description: 'Error interno del servidor'),
        ]
    )]
    public function recommendCreditLimit(Request $request, int $clienteId): JsonResponse
    {
        try {
            $empresaId = (int) $this->authenticatedUser($request)->empresa_id;

            $this->creditService->setEmpresa($empresaId);
            $this->creditService->assertClienteBelongsToEmpresa($clienteId);

            // Simular con un monto base
            $result = $this->creditService->simulateCredit($clienteId, 500000, 30);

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
                'message' => 'Error al recomendar límite de crédito',
                'error' => config('app.debug') ? $e->getMessage() : 'Error interno del servidor',
            ], 500);
        }
    }

    #[OA\Post(
        path: '/api/ai/credit/batch',
        operationId: 'batchCalculateCreditScore',
        summary: 'Calcular scores masivo',
        description: 'Calcula scores de crédito para múltiples clientes en lote (máx 100)',
        security: [['sanctum' => []]],
        tags: ['AI - Credit Scoring'],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['cliente_ids'],
                properties: [
                    new OA\Property(property: 'cliente_ids', type: 'array', minItems: 1, maxItems: 100, items: new OA\Items(type: 'integer')),
                ]
            )
        ),
        responses: [
            new OA\Response(response: 200, description: 'Scores calculados'),
            new OA\Response(response: 401, description: 'No autenticado'),
            new OA\Response(response: 422, description: 'Datos de validación inválidos'),
            new OA\Response(response: 500, description: 'Error interno del servidor'),
        ]
    )]
    public function batchCalculate(BatchCalculateCreditRequest $request): JsonResponse
    {
        $validated = $request->validated();

        try {
            $empresaId = (int) $this->authenticatedUser($request)->empresa_id;
            $this->creditService->setEmpresa($empresaId);

            $results = [];
            $clienteIds = array_map('intval', $validated['cliente_ids']);

            foreach ($clienteIds as $clienteId) {
                try {
                    $score = $this->creditService->calculateScore($clienteId);
                    $results[] = array_merge(['cliente_id' => $clienteId], $score);
                } catch (\Exception $e) {
                    if ($e instanceof \App\Exceptions\DomainException || $e instanceof \Illuminate\Validation\ValidationException || $e instanceof \Illuminate\Auth\Access\AuthorizationException || $e instanceof \Illuminate\Auth\AuthenticationException || $e instanceof \Illuminate\Database\Eloquent\ModelNotFoundException || $e instanceof \Symfony\Component\HttpKernel\Exception\HttpExceptionInterface) {
                        throw $e;
                    }
                    $results[] = [
                        'cliente_id' => $clienteId,
                        'error' => config('app.debug') ? $e->getMessage() : 'Error interno del servidor',
                    ];
                }
            }

            return response()->json([
                'success' => true,
                'data' => [
                    'results' => $results,
                    'processed' => count($results),
                ],
            ]);
        } catch (\Exception $e) {
            if ($e instanceof \App\Exceptions\DomainException || $e instanceof \Illuminate\Validation\ValidationException || $e instanceof \Illuminate\Auth\Access\AuthorizationException || $e instanceof \Illuminate\Auth\AuthenticationException || $e instanceof \Illuminate\Database\Eloquent\ModelNotFoundException || $e instanceof \Symfony\Component\HttpKernel\Exception\HttpExceptionInterface) {
                throw $e;
            }
            return response()->json([
                'success' => false,
                'message' => 'Error al calcular scores masivos',
                'error' => config('app.debug') ? $e->getMessage() : 'Error interno del servidor',
            ], 500);
        }
    }

    #[OA\Get(
        path: '/api/ai/credit/ranking',
        operationId: 'getCreditRanking',
        summary: 'Ranking de clientes por score',
        description: 'Obtiene ranking de clientes ordenado por score de crédito, con filtro opcional por nivel de riesgo',
        security: [['sanctum' => []]],
        tags: ['AI - Credit Scoring'],
        parameters: [
            new OA\Parameter(name: 'order', in: 'query', required: false, schema: new OA\Schema(type: 'string', enum: ['asc', 'desc'], default: 'desc')),
            new OA\Parameter(name: 'limit', in: 'query', required: false, schema: new OA\Schema(type: 'integer', minimum: 1, maximum: 100, default: 20)),
            new OA\Parameter(name: 'risk_level', in: 'query', required: false, schema: new OA\Schema(type: 'string', enum: ['low', 'medium', 'high'])),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Ranking obtenido'),
            new OA\Response(response: 401, description: 'No autenticado'),
            new OA\Response(response: 422, description: 'Datos de validación inválidos'),
            new OA\Response(response: 500, description: 'Error interno del servidor'),
        ]
    )]
    public function getRanking(CreditRankingRequest $request): JsonResponse
    {
        $validated = $request->validated();

        try {
            $empresaId = (int) $this->authenticatedUser($request)->empresa_id;
            $limit = (int) ($validated['limit'] ?? 20);
            $riskLevel = $validated['risk_level'] ?? null;

            $this->creditService->setEmpresa($empresaId);

            if ($riskLevel === 'high') {
                $result = $this->creditService->getHighRiskClients($limit);
            } else {
                $result = $this->creditService->calculateAllScores($limit);
            }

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
                'message' => 'Error al obtener ranking',
                'error' => config('app.debug') ? $e->getMessage() : 'Error interno del servidor',
            ], 500);
        }
    }

    #[OA\Post(
        path: '/api/ai/credit/evaluate',
        operationId: 'evaluateCreditTransaction',
        summary: 'Evaluar riesgo de transacción',
        description: 'Evalúa el riesgo de una transacción específica simulando el crédito del cliente',
        security: [['sanctum' => []]],
        tags: ['AI - Credit Scoring'],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['cliente_id', 'amount'],
                properties: [
                    new OA\Property(property: 'cliente_id', type: 'integer', example: 1),
                    new OA\Property(property: 'amount', type: 'number', format: 'float', minimum: 0, example: 150000),
                    new OA\Property(property: 'payment_terms', type: 'integer', minimum: 0, maximum: 365, example: 30),
                ]
            )
        ),
        responses: [
            new OA\Response(response: 200, description: 'Riesgo evaluado'),
            new OA\Response(response: 401, description: 'No autenticado'),
            new OA\Response(response: 422, description: 'Datos de validación inválidos'),
            new OA\Response(response: 500, description: 'Error interno del servidor'),
        ]
    )]
    public function evaluateTransaction(EvaluateCreditTransactionRequest $request): JsonResponse
    {
        $validated = $request->validated();

        try {
            $empresaId = (int) $this->authenticatedUser($request)->empresa_id;

            $this->creditService->setEmpresa($empresaId);

            $result = $this->creditService->simulateCredit(
                (int) $validated['cliente_id'],
                (float) $validated['amount'],
                (int) ($validated['payment_terms'] ?? 30)
            );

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
                'message' => 'Error al evaluar transacción',
                'error' => config('app.debug') ? $e->getMessage() : 'Error interno del servidor',
            ], 500);
        }
    }
}
