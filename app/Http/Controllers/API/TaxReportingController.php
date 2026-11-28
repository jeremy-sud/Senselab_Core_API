<?php

declare(strict_types=1);

namespace App\Http\Controllers\API;

use App\Http\Controllers\Controller;
use App\Models\Usuario;
use App\Services\TaxReportingService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use OpenApi\Attributes as OA;

/**
 * Controlador de Reportes Fiscales DGT Costa Rica (FASE 26.3).
 *
 * Delega el cálculo fiscal exacto a `TaxReportingService` (Service Layer).
 */
class TaxReportingController extends Controller
{
    public function __construct(
        private readonly TaxReportingService $taxReportingService
    ) {}

    /**
     * GET /api/reporting/tributario/d104
     */
    #[OA\Get(
        path: '/api/reporting/tributario/d104',
        operationId: 'generarReporteD104',
        summary: 'Consolidar Declaración Mensual de IVA (D-104)',
        description: 'Calcula IVA Débito Fiscal vs IVA Crédito Fiscal por período mensual según Ley 9635 de Costa Rica, con opción de persistir borrador en declaraciones_tributarias.',
        security: [['sanctum' => []]],
        tags: ['Reportes Fiscales DGT'],
        parameters: [
            new OA\Parameter(name: 'anio', in: 'query', required: false, schema: new OA\Schema(type: 'integer', example: 2026)),
            new OA\Parameter(name: 'mes', in: 'query', required: false, schema: new OA\Schema(type: 'integer', minimum: 1, maximum: 12, example: 11)),
            new OA\Parameter(name: 'guardar_borrador', in: 'query', required: false, schema: new OA\Schema(type: 'boolean', default: false)),
            new OA\Parameter(name: 'incluir_ordenes_compra', in: 'query', required: false, schema: new OA\Schema(type: 'boolean', default: true)),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Consolidación D-104 generada exitosamente'),
            new OA\Response(response: 403, description: 'Sin permiso ver-reportes'),
            new OA\Response(response: 422, description: 'Parámetros fiscales inválidos'),
        ]
    )]
    public function d104(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'anio' => ['nullable', 'integer', 'min:2020', 'max:2100'],
            'mes' => ['nullable', 'integer', 'min:1', 'max:12'],
            'guardar_borrador' => ['nullable', 'boolean'],
            'incluir_ordenes_compra' => ['nullable', 'boolean'],
        ]);

        /** @var Usuario $user */
        $user = $request->user();

        $anio = (int) ($validated['anio'] ?? now()->year);
        $mes = (int) ($validated['mes'] ?? now()->month);
        $guardarBorrador = filter_var($validated['guardar_borrador'] ?? false, FILTER_VALIDATE_BOOL);
        $incluirOrdenes = array_key_exists('incluir_ordenes_compra', $validated)
            ? filter_var($validated['incluir_ordenes_compra'], FILTER_VALIDATE_BOOL)
            : true;

        $reporte = $this->taxReportingService->generarD104(
            (int) $user->empresa_id,
            $anio,
            $mes,
            $guardarBorrador,
            $incluirOrdenes
        );

        return response()->json([
            'success' => true,
            'data' => $reporte,
        ]);
    }

    /**
     * GET /api/reporting/tributario/d151
     */
    #[OA\Get(
        path: '/api/reporting/tributario/d151',
        operationId: 'generarReporteD151',
        summary: 'Consolidar Declaración Anual D-151 (Terceros >= ₡2,500,000)',
        description: 'Agrupa ventas por cliente (V) y compras por proveedor (C) del año fiscal que igualan o superan el umbral DGT. Soporta exportación en JSON o CSV.',
        security: [['sanctum' => []]],
        tags: ['Reportes Fiscales DGT'],
        parameters: [
            new OA\Parameter(name: 'anio', in: 'query', required: false, schema: new OA\Schema(type: 'integer', example: 2026)),
            new OA\Parameter(name: 'umbral', in: 'query', required: false, schema: new OA\Schema(type: 'number', default: 2500000)),
            new OA\Parameter(name: 'formato', in: 'query', required: false, schema: new OA\Schema(type: 'string', enum: ['json', 'csv'], default: 'json')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Reporte D-151 en JSON o descarga CSV'),
            new OA\Response(response: 403, description: 'Sin permiso ver-reportes'),
            new OA\Response(response: 422, description: 'Parámetros inválidos'),
        ]
    )]
    public function d151(Request $request): JsonResponse|Response
    {
        $validated = $request->validate([
            'anio' => ['nullable', 'integer', 'min:2020', 'max:2100'],
            'umbral' => ['nullable', 'numeric', 'min:0'],
            'formato' => ['nullable', 'in:json,csv'],
        ]);

        /** @var Usuario $user */
        $user = $request->user();

        $anio = (int) ($validated['anio'] ?? now()->year);
        $umbral = isset($validated['umbral'])
            ? (float) $validated['umbral']
            : TaxReportingService::D151_DEFAULT_THRESHOLD_CRC;
        $formato = (string) ($validated['formato'] ?? 'json');

        $reporte = $this->taxReportingService->generarD151((int) $user->empresa_id, $anio, $umbral);

        if ($formato === 'csv') {
            $csv = $this->taxReportingService->exportarD151Csv($reporte);

            return response($csv, 200, [
                'Content-Type' => 'text/csv; charset=UTF-8',
                'Content-Disposition' => "attachment; filename=\"D151_{$anio}_empresa_{$user->empresa_id}.csv\"",
            ]);
        }

        return response()->json([
            'success' => true,
            'data' => $reporte,
        ]);
    }

    /**
     * GET /api/reporting/tributario/resumen-anual
     */
    #[OA\Get(
        path: '/api/reporting/tributario/resumen-anual',
        operationId: 'resumenAnualTributario',
        summary: 'Obtener resumen tributario anual consolidado (D-104 12 meses + D-151)',
        security: [['sanctum' => []]],
        tags: ['Reportes Fiscales DGT'],
        parameters: [
            new OA\Parameter(name: 'anio', in: 'query', required: false, schema: new OA\Schema(type: 'integer', example: 2026)),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Resumen anual D-104 y D-151'),
            new OA\Response(response: 403, description: 'Sin permiso ver-reportes'),
        ]
    )]
    public function resumenAnual(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'anio' => ['nullable', 'integer', 'min:2020', 'max:2100'],
        ]);

        /** @var Usuario $user */
        $user = $request->user();
        $anio = (int) ($validated['anio'] ?? now()->year);

        return response()->json([
            'success' => true,
            'data' => $this->taxReportingService->resumenAnualTributario((int) $user->empresa_id, $anio),
        ]);
    }
}
