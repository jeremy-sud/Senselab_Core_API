<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Services\Compliance\AuditHashChainService;
use App\Services\ComplianceDashboardService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Carbon\Carbon;
use OpenApi\Attributes as OA;

/**
 * Controller: ComplianceDashboardController - Dashboard de Compliance GDPR
 */
#[OA\Tag(
    name: 'Compliance',
    description: 'Dashboard de cumplimiento GDPR, auditoría, retención de datos y reportes de compliance'
)]
class ComplianceDashboardController extends Controller
{
    /**
     * Middleware de autorización
     */
    public function __construct(
        private readonly ComplianceDashboardService $service,
        private readonly AuditHashChainService $auditHashChainService,
    ) {
        $this->middleware('auth:sanctum');
        $this->middleware('permission:ver-compliance');
    }

    #[OA\Get(
        path: '/api/compliance/dashboard',
        operationId: 'getComplianceDashboard',
        summary: 'Panel principal de compliance',
        description: 'Obtiene un resumen del estado de compliance: auditoría, GDPR, retención de datos y protección',
        security: [['sanctum' => []]],
        tags: ['Compliance'],
        responses: [
            new OA\Response(response: 200, description: 'Dashboard obtenido exitosamente'),
            new OA\Response(response: 401, description: 'No autenticado'),
            new OA\Response(response: 403, description: 'Sin permisos de compliance'),
            new OA\Response(response: 500, description: 'Error interno del servidor'),
        ]
    )]
    public function getDashboard(Request $request): JsonResponse
    {
        try {
            $summary = $this->service->getDashboardSummary();

            return response()->json([
                'success' => true,
                'dashboard' => $summary,
                'timestamp' => Carbon::now()->toIso8601String(),
            ]);
        } catch (\Exception $e) {
            if ($e instanceof \App\Exceptions\DomainException || $e instanceof \Illuminate\Validation\ValidationException || $e instanceof \Illuminate\Auth\Access\AuthorizationException || $e instanceof \Illuminate\Auth\AuthenticationException || $e instanceof \Illuminate\Database\Eloquent\ModelNotFoundException || $e instanceof \Symfony\Component\HttpKernel\Exception\HttpExceptionInterface) {
                throw $e;
            }
            return response()->json([
                'success' => false,
                'message' => config('app.debug') ? 'Error obteniendo dashboard: ' . $e->getMessage() : 'Error obteniendo dashboard',
            ], 500);
        }
    }

    #[OA\Get(
        path: '/api/compliance/audit-logs',
        operationId: 'getComplianceAuditLogs',
        summary: 'Listar audit logs',
        description: 'Obtiene logs de auditoría con filtros complejos: acción, usuario, modelo, datos sensibles y fechas',
        security: [['sanctum' => []]],
        tags: ['Compliance'],
        parameters: [
            new OA\Parameter(name: 'action', in: 'query', required: false, schema: new OA\Schema(type: 'string', enum: ['created', 'updated', 'deleted'])),
            new OA\Parameter(name: 'user_id', in: 'query', required: false, schema: new OA\Schema(type: 'integer')),
            new OA\Parameter(name: 'model_type', in: 'query', required: false, schema: new OA\Schema(type: 'string')),
            new OA\Parameter(name: 'sensitive_only', in: 'query', required: false, schema: new OA\Schema(type: 'boolean')),
            new OA\Parameter(name: 'date_from', in: 'query', required: false, schema: new OA\Schema(type: 'string', format: 'date')),
            new OA\Parameter(name: 'date_to', in: 'query', required: false, schema: new OA\Schema(type: 'string', format: 'date')),
            new OA\Parameter(name: 'ip', in: 'query', required: false, schema: new OA\Schema(type: 'string')),
            new OA\Parameter(name: 'per_page', in: 'query', required: false, schema: new OA\Schema(type: 'integer', default: 20)),
            new OA\Parameter(name: 'pagination', in: 'query', required: false, schema: new OA\Schema(type: 'string', enum: ['offset', 'cursor'], default: 'offset')),
            new OA\Parameter(name: 'cursor', in: 'query', required: false, schema: new OA\Schema(type: 'string')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Logs obtenidos'),
            new OA\Response(response: 401, description: 'No autenticado'),
            new OA\Response(response: 403, description: 'Sin permisos'),
            new OA\Response(response: 500, description: 'Error interno del servidor'),
        ]
    )]
    public function getAuditLogs(Request $request): JsonResponse
    {
        try {
            $filtros = $request->only(['action', 'user_id', 'model_type', 'ip', 'date_from', 'date_to']);
            if ($request->boolean('sensitive_only')) {
                $filtros['sensitive_only'] = true;
            }

            $perPage = max(1, min(100, (int) $request->input('per_page', 20)));
            if ($request->input('pagination') === 'cursor') {
                $cursor = $request->input('cursor');
                $cursorLogs = $this->service->getAuditLogsCursor($filtros, $perPage, is_string($cursor) ? $cursor : null);

                return $this->cursorPaginatedResponse($cursorLogs);
            }

            $logs = $this->service->getAuditLogs($filtros, $perPage);

            return response()->json([
                'success' => true,
                'data' => $logs->items(),
                'pagination' => [
                    'total' => $logs->total(),
                    'per_page' => $logs->perPage(),
                    'current_page' => $logs->currentPage(),
                    'last_page' => $logs->lastPage(),
                ],
            ]);
        } catch (\Exception $e) {
            if ($e instanceof \App\Exceptions\DomainException || $e instanceof \Illuminate\Validation\ValidationException || $e instanceof \Illuminate\Auth\Access\AuthorizationException || $e instanceof \Illuminate\Auth\AuthenticationException || $e instanceof \Illuminate\Database\Eloquent\ModelNotFoundException || $e instanceof \Symfony\Component\HttpKernel\Exception\HttpExceptionInterface) {
                throw $e;
            }
            return response()->json([
                'success' => false,
                'message' => config('app.debug') ? 'Error obteniendo logs: ' . $e->getMessage() : 'Error obteniendo logs',
            ], 500);
        }
    }

    #[OA\Get(
        path: '/api/compliance/audit-logs/{id}',
        operationId: 'getComplianceAuditLogDetail',
        summary: 'Detalle de audit log',
        description: 'Obtiene el detalle completo de un registro de auditoría específico',
        security: [['sanctum' => []]],
        tags: ['Compliance'],
        parameters: [
            new OA\Parameter(name: 'id', in: 'path', required: true, description: 'ID del audit log', schema: new OA\Schema(type: 'string')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Detalle del log'),
            new OA\Response(response: 401, description: 'No autenticado'),
            new OA\Response(response: 404, description: 'Log no encontrado'),
            new OA\Response(response: 500, description: 'Error interno del servidor'),
        ]
    )]
    public function getAuditLogDetail(string $id): JsonResponse
    {
        try {
            return response()->json([
                'success' => true,
                'data' => $this->service->getAuditLogDetail($id),
            ]);
        } catch (\Exception $e) {
            if ($e instanceof \App\Exceptions\DomainException || $e instanceof \Illuminate\Validation\ValidationException || $e instanceof \Illuminate\Auth\Access\AuthorizationException || $e instanceof \Illuminate\Auth\AuthenticationException || $e instanceof \Illuminate\Database\Eloquent\ModelNotFoundException || $e instanceof \Symfony\Component\HttpKernel\Exception\HttpExceptionInterface) {
                throw $e;
            }
            return response()->json(['error' => 'Log no encontrado'], 404);
        }
    }

    #[OA\Get(
        path: '/api/compliance/retention-policies',
        operationId: 'getRetentionPolicies',
        summary: 'Listar políticas de retención',
        description: 'Obtiene las políticas de retención de datos configuradas',
        security: [['sanctum' => []]],
        tags: ['Compliance'],
        parameters: [
            new OA\Parameter(name: 'per_page', in: 'query', required: false, schema: new OA\Schema(type: 'integer', default: 10)),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Políticas listadas'),
            new OA\Response(response: 401, description: 'No autenticado'),
            new OA\Response(response: 403, description: 'Sin permisos'),
            new OA\Response(response: 500, description: 'Error interno del servidor'),
        ]
    )]
    public function getRetentionPolicies(Request $request): JsonResponse
    {
        try {
            $policies = $this->service->getRetentionPolicies((int) $request->input('per_page', 10));

            return response()->json([
                'success' => true,
                'data' => $policies->items(),
                'pagination' => [
                    'total' => $policies->total(),
                    'per_page' => $policies->perPage(),
                ],
            ]);
        } catch (\Exception $e) {
            if ($e instanceof \App\Exceptions\DomainException || $e instanceof \Illuminate\Validation\ValidationException || $e instanceof \Illuminate\Auth\Access\AuthorizationException || $e instanceof \Illuminate\Auth\AuthenticationException || $e instanceof \Illuminate\Database\Eloquent\ModelNotFoundException || $e instanceof \Symfony\Component\HttpKernel\Exception\HttpExceptionInterface) {
                throw $e;
            }
            return response()->json([
                'success' => false,
                'message' => config('app.debug') ? 'Error obteniendo políticas: ' . $e->getMessage() : 'Error obteniendo políticas',
            ], 500);
        }
    }

    #[OA\Get(
        path: '/api/compliance/retention-policies/{id}',
        operationId: 'getRetentionPolicyDetail',
        summary: 'Detalle de política de retención',
        description: 'Obtiene detalles completos de una política de retención de datos incluyendo estadísticas de ejecución',
        security: [['sanctum' => []]],
        tags: ['Compliance'],
        parameters: [
            new OA\Parameter(name: 'id', in: 'path', required: true, description: 'ID de la política', schema: new OA\Schema(type: 'string')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Detalle de política'),
            new OA\Response(response: 401, description: 'No autenticado'),
            new OA\Response(response: 404, description: 'Política no encontrada'),
            new OA\Response(response: 500, description: 'Error interno del servidor'),
        ]
    )]
    public function getRetentionPolicyDetail(string $id): JsonResponse
    {
        try {
            return response()->json([
                'success' => true,
                'data' => $this->service->getRetentionPolicyDetail($id),
            ]);
        } catch (\Exception $e) {
            if ($e instanceof \App\Exceptions\DomainException || $e instanceof \Illuminate\Validation\ValidationException || $e instanceof \Illuminate\Auth\Access\AuthorizationException || $e instanceof \Illuminate\Auth\AuthenticationException || $e instanceof \Illuminate\Database\Eloquent\ModelNotFoundException || $e instanceof \Symfony\Component\HttpKernel\Exception\HttpExceptionInterface) {
                throw $e;
            }
            return response()->json(['error' => 'Política no encontrada'], 404);
        }
    }

    #[OA\Post(
        path: '/api/compliance/retention-policies/{id}/execute',
        operationId: 'executeRetentionPolicy',
        summary: 'Ejecutar política de retención',
        description: 'Ejecuta manualmente una política de retención de datos. Requiere que la política esté habilitada',
        security: [['sanctum' => []]],
        tags: ['Compliance'],
        parameters: [
            new OA\Parameter(name: 'id', in: 'path', required: true, description: 'ID de la política', schema: new OA\Schema(type: 'string')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Política ejecutada'),
            new OA\Response(response: 400, description: 'Política deshabilitada'),
            new OA\Response(response: 401, description: 'No autenticado'),
            new OA\Response(response: 404, description: 'Política no encontrada'),
            new OA\Response(response: 500, description: 'Error interno del servidor'),
        ]
    )]
    public function executeRetentionPolicy(string $id, Request $request): JsonResponse
    {
        try {
            $result = $this->service->executeRetentionPolicy($id);
            $this->service->logManualRetentionExecution($id, $request->user(), $request->ip());

            return response()->json([
                'success' => $result['success'],
                'message' => $result['message'],
                'details' => [
                    'action' => $result['action'] ?? null,
                    'affected_rows' => $result['affected'] ?? 0,
                ],
            ]);
        } catch (\App\Exceptions\BusinessException $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], 400);
        } catch (\Exception $e) {
            if ($e instanceof \App\Exceptions\DomainException || $e instanceof \Illuminate\Validation\ValidationException || $e instanceof \Illuminate\Auth\Access\AuthorizationException || $e instanceof \Illuminate\Auth\AuthenticationException || $e instanceof \Illuminate\Database\Eloquent\ModelNotFoundException || $e instanceof \Symfony\Component\HttpKernel\Exception\HttpExceptionInterface) {
                throw $e;
            }
            return response()->json([
                'success' => false,
                'message' => config('app.debug') ? 'Error ejecutando política: ' . $e->getMessage() : 'Error ejecutando política',
            ], 500);
        }
    }

    #[OA\Get(
        path: '/api/compliance/report/gdpr',
        operationId: 'getGdprComplianceReport',
        summary: 'Reporte de cumplimiento GDPR',
        description: 'Genera un reporte detallado de cumplimiento GDPR para el período especificado',
        security: [['sanctum' => []]],
        tags: ['Compliance'],
        parameters: [
            new OA\Parameter(name: 'date_from', in: 'query', required: false, description: 'Fecha inicio (default: 3 meses atrás)', schema: new OA\Schema(type: 'string', format: 'date')),
            new OA\Parameter(name: 'date_to', in: 'query', required: false, description: 'Fecha fin (default: hoy)', schema: new OA\Schema(type: 'string', format: 'date')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Reporte generado'),
            new OA\Response(response: 401, description: 'No autenticado'),
            new OA\Response(response: 403, description: 'Sin permisos'),
            new OA\Response(response: 500, description: 'Error interno del servidor'),
        ]
    )]
    public function getGdprComplianceReport(Request $request): JsonResponse
    {
        try {
            $from = Carbon::parse($request->input('date_from', Carbon::now()->subMonths(3)));
            $to = Carbon::parse($request->input('date_to', Carbon::now()));

            $report = $this->service->getGdprComplianceReport($from, $to);

            return response()->json([
                'success' => true,
                'report' => $report,
            ]);
        } catch (\Exception $e) {
            if ($e instanceof \App\Exceptions\DomainException || $e instanceof \Illuminate\Validation\ValidationException || $e instanceof \Illuminate\Auth\Access\AuthorizationException || $e instanceof \Illuminate\Auth\AuthenticationException || $e instanceof \Illuminate\Database\Eloquent\ModelNotFoundException || $e instanceof \Symfony\Component\HttpKernel\Exception\HttpExceptionInterface) {
                throw $e;
            }
            return response()->json([
                'success' => false,
                'message' => config('app.debug') ? 'Error generando reporte: ' . $e->getMessage() : 'Error generando reporte',
            ], 500);
        }
    }

    #[OA\Get(
        path: '/api/compliance/audit-integrity',
        operationId: 'verifyComplianceAuditIntegrity',
        summary: 'Verificar integridad criptográfica CNPT de audit_logs',
        description: 'Verifica la cadena HMAC-SHA256 secuencial de registros de auditoría del inquilino actual para certificar ausencia de manipulación o borrados (CNPT Costa Rica).',
        security: [['sanctum' => []]],
        tags: ['Compliance'],
        responses: [
            new OA\Response(
                response: 200,
                description: 'Resultado de verificación de integridad de la cadena',
                content: new OA\JsonContent(
                    properties: [
                        new OA\Property(property: 'success', type: 'boolean', example: true),
                        new OA\Property(property: 'valid', type: 'boolean', example: true),
                        new OA\Property(property: 'algorithm', type: 'string', example: 'hmac-sha256'),
                        new OA\Property(property: 'total_checked', type: 'integer', example: 42),
                        new OA\Property(property: 'violations_count', type: 'integer', example: 0),
                    ]
                )
            ),
            new OA\Response(response: 401, description: 'No autenticado'),
            new OA\Response(response: 403, description: 'Sin permisos'),
        ]
    )]
    public function verifyAuditIntegrity(Request $request): JsonResponse
    {
        $user = $request->user();
        $empresaId = $user !== null && is_numeric($user->getAttribute('empresa_id'))
            ? (int) $user->getAttribute('empresa_id')
            : null;

        $report = $this->auditHashChainService->verifyChain($empresaId);

        return response()->json([
            'success' => true,
            'valid' => $report['valid'],
            'algorithm' => $report['algorithm'],
            'total_checked' => $report['total_checked'],
            'tenants_checked' => $report['tenants_checked'],
            'violations_count' => $report['violations_count'],
            'violations' => $report['violations'],
            'tenants' => $report['tenants'],
            'verified_at' => Carbon::now()->toIso8601String(),
        ]);
    }
}
