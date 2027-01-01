<?php

declare(strict_types=1);

namespace App\Http\Controllers\API;

use App\Http\Controllers\Controller;
use App\DTOs\API\VentaCreateDTO;
use App\Services\VentaService;
use App\Models\Venta;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use App\Http\Requests\StoreVentaRequest;
use App\Http\Requests\UpdateVentaRequest;
use App\Http\Requests\VentaReportePdfRequest;
use App\Http\Requests\VentaTotalPeriodoRequest;
use Illuminate\Http\Response;
use App\Http\Resources\VentaResource;
use App\Traits\HasEmpresaContext;
use OpenApi\Attributes as OA;

/**
 * VentaController - Versión Refactorizada (FASE 4.2)
 *
 * Controlador simplificado usando Service Layer Pattern
 * Delegación: Validación (FormRequest) → DTO → Service → Response
 *
 * Reducción de líneas: 818 → 240 (-71%)
 * Complejidad ciclomática: Reducida significativamente
 * Testabilidad: Mejorada por inyección de dependencias
 *
 * Refactorización completada: 12 de febrero de 2026
 */
class VentaController extends Controller
{
    use HasEmpresaContext;

    public function __construct(private VentaService $ventaService)
    {
    }

    /**
     * GET /api/ventas
     * Listar ventas con paginación y filtros opcionales
     */
    #[OA\Get(
        path: '/api/ventas',
        summary: 'Listar ventas',
        description: 'Obtiene un listado paginado de ventas con filtros opcionales (soporta ?pagination=cursor)',
        security: [['sanctum' => []]],
        tags: ['Ventas'],
        parameters: [
            new OA\Parameter(name: 'per_page', in: 'query', required: false, schema: new OA\Schema(type: 'integer', default: 15)),
            new OA\Parameter(name: 'pagination', in: 'query', required: false, schema: new OA\Schema(type: 'string', enum: ['offset', 'cursor'], default: 'offset')),
            new OA\Parameter(name: 'cursor', in: 'query', required: false, schema: new OA\Schema(type: 'string')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Operación exitosa'),
            new OA\Response(response: 401, description: 'No autenticado'),
            new OA\Response(response: 403, description: 'No autorizado')
        ]
    )]
    public function index(Request $request): AnonymousResourceCollection|JsonResponse
    {
        $this->authorize('viewAny', Venta::class);
        $this->resolveEmpresaOrFail($request->input('empresa_id'));

        $perPage = max(1, min(100, (int) $request->input('per_page', 15)));

        if ($request->input('pagination') === 'cursor') {
            $cursor = $request->input('cursor');
            $ventasCursor = $this->ventaService->listarCursor(
                perPage: $perPage,
                cursor: is_string($cursor) ? $cursor : null,
                clienteId: $request->filled('cliente_id') ? (int) $request->input('cliente_id') : null,
                inicio: $request->filled(['fecha_inicio', 'fecha_fin']) ? new \DateTime((string) $request->input('fecha_inicio')) : null,
                fin: $request->filled(['fecha_inicio', 'fecha_fin']) ? new \DateTime((string) $request->input('fecha_fin')) : null,
            );

            return $this->cursorPaginatedResponse($ventasCursor, VentaResource::class);
        }

        $ventas = match (true) {
            $request->filled('cliente_id')
                => $this->ventaService->porCliente((int) $request->input('cliente_id'), $perPage),

            $request->filled(['fecha_inicio', 'fecha_fin'])
                => $this->ventaService->entreFechas(
                    new \DateTime($request->input('fecha_inicio')),
                    new \DateTime($request->input('fecha_fin')),
                    $perPage
                ),

            default => $this->ventaService->listar($perPage)
        };

        return VentaResource::collection($ventas);
    }

    /**
     * POST /api/ventas
     * Crear nueva venta con cálculo automático de totales
     */
    #[OA\Post(
        path: '/api/ventas',
        summary: 'Crear una nueva venta',
        description: 'Registra una nueva venta con detalles y calcula totales automáticamente',
        security: [['sanctum' => []]],
        tags: ['Ventas'],
        responses: [
            new OA\Response(response: 201, description: 'Recurso creado exitosamente'),
            new OA\Response(response: 401, description: 'No autenticado'),
            new OA\Response(response: 422, description: 'Error de validación')
        ]
    )]
    public function store(StoreVentaRequest $request): JsonResponse
    {
        $this->authorize('create', Venta::class);

        try {
            $dto = VentaCreateDTO::fromRequest($request);
            $venta = $this->ventaService->crear($dto);
            $venta->load('facturaElectronica');

            return response()->json([
                'data' => VentaResource::make($venta)->resolve()
            ], 201);
        } catch (\Throwable $e) {
            return response()->json([
                'message' => 'Error al crear venta',
                'error' => config('app.debug') ? $e->getMessage() : 'Error interno del servidor'
            ], 422);
        }
    }

    /**
     * GET /api/ventas/{id}
     * Obtener detalle completo de una venta
     */
    #[OA\Get(
        path: '/api/ventas/{venta}',
        summary: 'Obtener una venta específica',
        description: 'Obtiene los detalles completos de una venta incluyendo detalles de línea',
        security: [['sanctum' => []]],
        tags: ['Ventas'],
        responses: [
            new OA\Response(response: 200, description: 'Operación exitosa'),
            new OA\Response(response: 401, description: 'No autenticado'),
            new OA\Response(response: 403, description: 'No autorizado')
        ]
    )]
    public function show(int $id): JsonResponse
    {
        $venta = $this->ventaService->obtener($id);

        if (!$venta) {
            return response()->json(['message' => 'Venta no encontrada'], 404);
        }

        $this->authorize('view', $venta);
        $this->assertEmpresa($venta);

        return response()->json(VentaResource::make($venta)->resolve());
    }

    /**
     * PUT /api/ventas/{id}
     * Actualizar observaciones y estado de venta
     */
    #[OA\Put(
        path: '/api/ventas/{venta}',
        summary: 'Actualizar una venta',
        description: 'Actualiza observaciones y estado de venta',
        security: [['sanctum' => []]],
        tags: ['Ventas'],
        responses: [
            new OA\Response(response: 200, description: 'Recurso actualizado exitosamente'),
            new OA\Response(response: 401, description: 'No autenticado'),
            new OA\Response(response: 404, description: 'Recurso no encontrado'),
            new OA\Response(response: 422, description: 'Error de validación')
        ]
    )]
    public function update(UpdateVentaRequest $request, int $id): JsonResponse
    {
        $venta = $this->ventaService->obtener($id);

        if (!$venta) {
            return response()->json(['message' => 'Venta no encontrada'], 404);
        }

        $this->authorize('update', $venta);
        $this->assertEmpresa($venta);

        try {
            if ($request->filled('estado_venta')) {
                $venta = $this->ventaService->cambiarEstado(
                    $venta,
                    $request->input('estado_venta')
                );
            }

            if ($request->filled('observaciones')) {
                $venta = $this->ventaService->actualizarObservaciones($venta, (string) $request->input('observaciones'));
            }

            return response()->json(VentaResource::make($venta->fresh())->resolve());
        } catch (\Throwable $e) {
            return response()->json([
                'message' => 'Error al actualizar venta',
                'error' => config('app.debug') ? $e->getMessage() : 'Error interno del servidor'
            ], 422);
        }
    }

    /**
     * DELETE /api/ventas/{id}
     * Anular una venta
     */
    #[OA\Delete(
        path: '/api/ventas/{venta}',
        summary: 'Anular una venta',
        description: 'Marca la venta como anulada y no eliminable',
        security: [['sanctum' => []]],
        tags: ['Ventas'],
        responses: [
            new OA\Response(response: 200, description: 'Recurso eliminado exitosamente'),
            new OA\Response(response: 401, description: 'No autenticado'),
            new OA\Response(response: 404, description: 'Recurso no encontrado')
        ]
    )]
    public function destroy(int $id): JsonResponse
    {
        $venta = $this->ventaService->obtener($id);

        if (!$venta) {
            return response()->json(['message' => 'Venta no encontrada'], 404);
        }

        $this->authorize('delete', $venta);
        $this->assertEmpresa($venta);

        try {
            $this->ventaService->anular($venta);

            return response()->json(['message' => 'Venta anulada exitosamente']);
        } catch (\Throwable $e) {
            return response()->json([
                'message' => 'Error al anular venta',
                'error' => config('app.debug') ? $e->getMessage() : 'Error interno del servidor'
            ], 500);
        }
    }

    /**
     * GET /api/ventas/reporte/total-periodo
     * Total de ventas en período
     */
    public function totalPeriodo(VentaTotalPeriodoRequest $request): JsonResponse
    {
        $validated = $request->validated();
        $inicio = new \DateTime((string) $validated['fecha_inicio']);
        $fin = new \DateTime((string) $validated['fecha_fin']);

        $total = $this->ventaService->totalEnPeriodo($inicio, $fin);

        return response()->json([
            'total' => $total,
            'periodo' => [
                'inicio' => $inicio->format('Y-m-d'),
                'fin' => $fin->format('Y-m-d'),
            ],
        ]);
    }

    #[OA\Post(
        path: '/api/ventas/reportes/pdf',
        operationId: 'generateVentasPdfReport',
        summary: 'Generar reporte de ventas en PDF',
        description: 'Genera y descarga un reporte PDF con el listado y total acumulado de ventas del tenant en el rango indicado.',
        security: [['sanctum' => []]],
        tags: ['Ventas', 'Reportes'],
        requestBody: new OA\RequestBody(
            required: false,
            content: new OA\JsonContent(
                properties: [
                    new OA\Property(property: 'fecha_inicio', type: 'string', format: 'date', example: '2026-01-01'),
                    new OA\Property(property: 'fecha_fin', type: 'string', format: 'date', example: '2026-12-31'),
                    new OA\Property(property: 'estado', type: 'string', example: 'Completada'),
                ]
            )
        ),
        responses: [
            new OA\Response(response: 200, description: 'Archivo PDF generado'),
            new OA\Response(response: 401, description: 'No autenticado'),
        ]
    )]
    public function generatePdfReport(VentaReportePdfRequest $request): Response
    {
        $this->authorize('viewAny', Venta::class);
        $pdfBinary = $this->ventaService->generarReportePdf($this->resolveEmpresaOrFail(), $request->validated());

        return response($pdfBinary, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="reporte-ventas-' . now()->format('Ymd-His') . '.pdf"',
        ]);
    }
}
