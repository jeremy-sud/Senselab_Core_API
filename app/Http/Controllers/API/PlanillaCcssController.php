<?php

declare(strict_types=1);

namespace App\Http\Controllers\API;

use App\Http\Controllers\Controller;
use App\Http\Requests\DeclaracionD152Request;
use App\Http\Requests\StorePlanillaCcssRequest;
use App\Http\Requests\UpdatePlanillaCcssRequest;
use App\Models\PlanillaCcss;
use App\Services\PlanillaCcssService;
use App\Traits\HasCacheableQueries;
use App\Traits\HasEmpresaContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use OpenApi\Attributes as OA;

#[OA\Tag(
    name: 'Planillas CCSS',
    description: 'Gestión de planillas de Caja Costarricense de Seguro Social'
)]
class PlanillaCcssController extends Controller
{
    use HasCacheableQueries;
    use HasEmpresaContext;

    /** @var array<int, string> */
    protected array $cacheTags = ['planillas-ccss', 'nomina', 'ccss'];
    protected int $cacheTTL = 3600; // 1 hora - planillas estables una vez generadas

    public function __construct(
        private readonly PlanillaCcssService $service
    ) {
    }

    /**
     * Display a listing of the resource.
     */
    #[OA\Get(
        path: '/api/planillas-ccss',
        summary: 'Listar planillas CCSS',
        security: [['sanctum' => []]],
        tags: ['Planillas CCSS'],
        responses: [
        new OA\Response(response: 200, description: 'Listado de planillas CCSS'),
        ]
    )]

    public function index(Request $request): JsonResponse
    {
        $this->authorize('viewAny', PlanillaCcss::class);

        /** @var \App\Models\Usuario $user */
        $user = auth('sanctum')->user();
        $perPage = (int) $request->get('per_page', 20);
        $filtros = $request->only(['estado', 'periodo', 'fecha_desde', 'fecha_hasta']);

        $cacheKey = $this->getCacheKey('index', [
            'empresa_id' => $user->empresa_id,
            ...$filtros,
            'per_page' => $perPage,
        ]);

        $planillas = $this->cacheQueryIfEnabled($cacheKey, fn () => $this->service->listar($user->empresa_id, $filtros, $perPage));

        return response()->json($planillas);
    }

    /**
     * Store a newly created resource in storage.
     */
    #[OA\Post(
        path: '/api/planillas-ccss',
        summary: 'Crear planilla CCSS',
        security: [['sanctum' => []]],
        tags: ['Planillas CCSS'],
        responses: [
        new OA\Response(response: 201, description: 'planilla CCSS creado'),
        new OA\Response(response: 422, description: 'Error de validación'),
        ]
    )]

    public function store(StorePlanillaCcssRequest $request): JsonResponse
    {
        $this->authorize('create', PlanillaCcss::class);

        /** @var \App\Models\Usuario $user */
        $user = auth('sanctum')->user();
        $planilla = $this->service->crear($user->empresa_id, $request->validated());

        $this->flushCache();

        return response()->json([
            'message' => 'Planilla CCSS creada exitosamente',
            'data' => $planilla,
        ], 201);
    }

    /**
     * Display the specified resource.
     */
    #[OA\Get(
        path: '/api/planillas-ccss/{planillaCcss}',
        summary: 'Obtener planilla CCSS',
        security: [['sanctum' => []]],
        tags: ['Planillas CCSS'],
        parameters: [
        new OA\Parameter(name: 'planillaCcss', in: 'path', required: true, schema: new OA\Schema(type: 'integer')),
        ],
        responses: [
        new OA\Response(response: 200, description: 'planilla CCSS encontrado'),
        new OA\Response(response: 404, description: 'No encontrado'),
        ]
    )]

    public function show(PlanillaCcss $planillaCcss): \Illuminate\Http\JsonResponse
    {
        $this->authorize('view', $planillaCcss);

        $planillaCcss->load(['periodoNomina', 'empresa']);

        return response()->json($planillaCcss);
    }

    /**
     * Update the specified resource in storage.
     */
    #[OA\Put(
        path: '/api/planillas-ccss/{planillaCcss}',
        summary: 'Actualizar planilla CCSS',
        security: [['sanctum' => []]],
        tags: ['Planillas CCSS'],
        parameters: [
        new OA\Parameter(name: 'planillaCcss', in: 'path', required: true, schema: new OA\Schema(type: 'integer')),
        ],
        responses: [
        new OA\Response(response: 200, description: 'planilla CCSS actualizado'),
        new OA\Response(response: 404, description: 'No encontrado'),
        new OA\Response(response: 422, description: 'Error de validación'),
        ]
    )]

    public function update(UpdatePlanillaCcssRequest $request, PlanillaCcss $planillaCcss): JsonResponse
    {
        $this->authorize('update', $planillaCcss);

        $planillaCcss = $this->service->actualizar($planillaCcss, $request->validated());

        $this->flushCache();

        return response()->json([
            'message' => 'Planilla CCSS actualizada exitosamente',
            'data' => $planillaCcss,
        ]);
    }

    /**
     * Remove the specified resource from storage.
     */
    #[OA\Delete(
        path: '/api/planillas-ccss/{planillaCcss}',
        summary: 'Eliminar planilla CCSS',
        security: [['sanctum' => []]],
        tags: ['Planillas CCSS'],
        parameters: [
        new OA\Parameter(name: 'planillaCcss', in: 'path', required: true, schema: new OA\Schema(type: 'integer')),
        ],
        responses: [
        new OA\Response(response: 200, description: 'planilla CCSS eliminado'),
        new OA\Response(response: 404, description: 'No encontrado'),
        ]
    )]

    public function destroy(PlanillaCcss $planillaCcss): JsonResponse
    {
        $this->authorize('delete', $planillaCcss);

        $this->service->eliminar($planillaCcss);

        $this->flushCache();

        return response()->json([
            'message' => 'Planilla CCSS eliminada exitosamente',
        ]);
    }

    /**
     * Exportar archivo plano SICERE (CCSS Costa Rica) para una planilla CCSS.
     */
    #[OA\Get(
        path: '/api/planillas-ccss/{planillaCcss}/sicere',
        operationId: 'exportarPlanillaCcssSicere',
        summary: 'Exportar archivo plano SICERE (CCSS)',
        description: 'Genera y descarga el archivo plano oficial compatible con SICERE (CCSS Costa Rica) con encabezado patronal, detalle de trabajadores y control de totales.',
        security: [['sanctum' => []]],
        tags: ['Planillas CCSS'],
        parameters: [
            new OA\Parameter(name: 'planillaCcss', in: 'path', required: true, schema: new OA\Schema(type: 'integer')),
        ],
        responses: [
            new OA\Response(
                response: 200,
                description: 'Archivo plano SICERE generado exitosamente',
                content: new OA\MediaType(
                    mediaType: 'text/plain',
                    schema: new OA\Schema(type: 'string')
                )
            ),
            new OA\Response(response: 404, description: 'Planilla no encontrada'),
            new OA\Response(response: 422, description: 'Planilla sin período de nómina asociado'),
        ]
    )]
    public function exportarSicere(PlanillaCcss $planillaCcss): \Illuminate\Http\Response
    {
        $this->authorize('view', $planillaCcss);

        $export = $this->service->exportarSicere($planillaCcss);

        return response($export['content'], 200)
            ->header('Content-Type', 'text/plain; charset=UTF-8')
            ->header('Content-Disposition', 'attachment; filename="' . $export['filename'] . '"')
            ->header('X-SICERE-SHA256', $export['sha256']);
    }

    #[OA\Get(
        path: '/api/planillas-ccss/declaracion-d152',
        operationId: 'obtenerDeclaracionD152Planilla',
        summary: 'Generar Declaración Anual D-152 (Retenciones de Impuesto al Salario)',
        description: 'Consolida por empleado las remuneraciones devengadas, cuotas CCSS y retenciones de Impuesto Único sobre el Salario (Art. 33 LISR) del año fiscal.',
        security: [['sanctum' => []]],
        tags: ['Planillas CCSS'],
        parameters: [
            new OA\Parameter(name: 'anio', in: 'query', required: false, schema: new OA\Schema(type: 'integer', example: 2026)),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Resumen anual D-152 generado exitosamente'),
            new OA\Response(response: 401, description: 'No autenticado'),
            new OA\Response(response: 403, description: 'No autorizado'),
        ]
    )]
    public function declaracionD152(DeclaracionD152Request $request): JsonResponse
    {
        $this->authorize('viewAny', PlanillaCcss::class);

        $validated = $request->validated();
        $anio = isset($validated['anio']) ? (int) $validated['anio'] : (int) now('America/Costa_Rica')->year;

        return response()->json([
            'success' => true,
            'data' => $this->service->generarDeclaracionD152($this->resolveEmpresaOrFail(), $anio),
        ]);
    }
}
