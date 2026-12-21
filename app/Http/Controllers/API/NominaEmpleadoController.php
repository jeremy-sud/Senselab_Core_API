<?php

declare(strict_types=1);

/**
 * API Controller para `NominaEmpleado`.
 *
 * Provee endpoints para gestionar nóminas por empleado: listados,
 * creación y consultas por periodo. Operaciones sensibles a permisos.
 */

namespace App\Http\Controllers\API;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreNominaEmpleadoRequest;
use App\Http\Requests\UpdateNominaEmpleadoRequest;
use App\Models\NominaEmpleado;
use App\Services\NominaEmpleadoService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use App\Traits\HasCacheableQueries;
use OpenApi\Attributes as OA;

class NominaEmpleadoController extends Controller
{
    use HasCacheableQueries;

    /** @var array<int, string> */
    protected array $cacheTags = ['nomina_empleados', 'nomina', 'rrhh'];
    protected int $cacheTTL = 900; // 15 minutos

    public function __construct(private readonly NominaEmpleadoService $service)
    {
        $this->middleware('auth:sanctum');
    }

    /**
     * Display a listing of the resource.
     */
    #[OA\Get(
        path: '/api/nomina-empleados',
        summary: 'Listar nóminas de empleados',
        description: 'Obtiene un listado paginado de nóminas',
        security: [['sanctum' => []]],
        tags: ['Nómina Empleados'],
        parameters: [
            new OA\Parameter(
                name: 'per_page',
                description: 'Cantidad de registros por página',
                in: 'query',
                required: false,
                schema: new OA\Schema(type: 'integer', default: 15)
            ),
            new OA\Parameter(
                name: 'periodo_nomina_id',
                description: 'Filtrar por periodo de nómina',
                in: 'query',
                required: false,
                schema: new OA\Schema(type: 'integer')
            ),
            new OA\Parameter(
                name: 'empleado_id',
                description: 'Filtrar por empleado',
                in: 'query',
                required: false,
                schema: new OA\Schema(type: 'integer')
            )
        ],
        responses: [
            new OA\Response(
                response: 200,
                description: 'Listado obtenido exitosamente',
                content: new OA\JsonContent(
                    properties: [
                        new OA\Property(property: 'data', type: 'array', items: new OA\Items(type: 'object')),
                        new OA\Property(property: 'meta', type: 'object')
                    ]
                )
            )
        ]
    )]
    public function index(Request $request): \Illuminate\Http\JsonResponse
    {
        $this->authorize('viewAny', NominaEmpleado::class);

        $cacheKey = $this->generateCacheKey('nomina_empleados.index', $request->all());

        return $this->getCached($cacheKey, function () use ($request) {
            $perPage = $request->input('per_page', 15);

            $query = NominaEmpleado::whereHas('empleado', function ($q) use ($request) {
                $q->where('empresa_id', $this->authenticatedUser($request)->empresa_id);
            })->with(['periodoNomina', 'empleado'])
                ->activos();

            if ($request->filled('periodo_nomina_id')) {
                $query->porPeriodo($request->periodo_nomina_id);
            }

            if ($request->filled('empleado_id')) {
                $query->porEmpleado($request->empleado_id);
            }

            $nominas = $query->orderBy('id', 'desc')->paginate($perPage);

            return response()->json($nominas);
        });
    }

    /**
     * Store a newly created resource in storage.
     */
    #[OA\Post(
        path: '/api/nomina-empleados',
        summary: 'Crear nómina de empleado',
        description: 'Crea un nuevo registro de nómina para un empleado',
        security: [['sanctum' => []]],
        tags: ['Nómina Empleados'],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['periodo_nomina_id', 'empleado_id', 'salario_bruto'],
                properties: [
                    new OA\Property(property: 'periodo_nomina_id', type: 'integer', example: 1),
                    new OA\Property(property: 'empleado_id', type: 'integer', example: 5),
                    new OA\Property(property: 'salario_bruto', type: 'number', format: 'decimal', example: 450000.00),
                    new OA\Property(property: 'horas_extras', type: 'number', format: 'decimal', example: 10.00),
                    new OA\Property(property: 'monto_horas_extras', type: 'number', format: 'decimal', example: 15000.00),
                    new OA\Property(property: 'bonificaciones', type: 'number', format: 'decimal', example: 25000.00),
                    new OA\Property(property: 'deducciones_ccss', type: 'number', format: 'decimal', example: 45000.00),
                    new OA\Property(property: 'deducciones_impuesto_renta', type: 'number', format: 'decimal', example: 20000.00),
                    new OA\Property(property: 'otras_deducciones', type: 'number', format: 'decimal', example: 5000.00),
                    new OA\Property(property: 'observaciones', type: 'string'),
                ]
            )
        ),
        responses: [
            new OA\Response(
                response: 201,
                description: 'Nómina creada exitosamente',
                content: new OA\JsonContent(
                    properties: [
                        new OA\Property(property: 'message', type: 'string'),
                        new OA\Property(property: 'data', type: 'object')
                    ]
                )
            )
        ]
    )]
    public function store(StoreNominaEmpleadoRequest $request): \Illuminate\Http\JsonResponse
    {
        $this->authorize('create', NominaEmpleado::class);

        $nomina = $this->service->crear($request->validated());
        $this->clearCache();

        return response()->json([
            'message' => 'Nómina creada exitosamente',
            'data' => $nomina
        ], 201);
    }

    /**
     * Display the specified resource.
     */
    #[OA\Get(
        path: '/api/nomina-empleados/{nominaEmpleado}',
        summary: 'Obtener nómina específica',
        description: 'Obtiene los detalles de una nómina',
        security: [['sanctum' => []]],
        tags: ['Nómina Empleados'],
        parameters: [
            new OA\Parameter(
                name: 'nominaEmpleado',
                description: 'ID de la nómina',
                in: 'path',
                required: true,
                schema: new OA\Schema(type: 'integer')
            )
        ],
        responses: [
            new OA\Response(
                response: 200,
                description: 'Nómina obtenida exitosamente'
            )
        ]
    )]
    public function show(string $id): \Illuminate\Http\JsonResponse
    {
        $nomina = NominaEmpleado::with(['periodoNomina', 'empleado'])->findOrFail($id);
        $this->authorize('view', $nomina);

        $cacheKey = $this->generateCacheKey("nomina_empleados.show.{$id}");

        return $this->getCached($cacheKey, function () use ($nomina) {
            return response()->json(['data' => $nomina]);
        });
    }

    /**
     * Update the specified resource in storage.
     */
    #[OA\Put(
        path: '/api/nomina-empleados/{nominaEmpleado}',
        summary: 'Actualizar nómina',
        description: 'Actualiza una nómina existente',
        security: [['sanctum' => []]],
        tags: ['Nómina Empleados'],
        parameters: [
            new OA\Parameter(
                name: 'nominaEmpleado',
                description: 'ID de la nómina',
                in: 'path',
                required: true,
                schema: new OA\Schema(type: 'integer')
            )
        ],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                properties: [
                    new OA\Property(property: 'horas_extras', type: 'number', format: 'decimal'),
                    new OA\Property(property: 'monto_horas_extras', type: 'number', format: 'decimal'),
                    new OA\Property(property: 'bonificaciones', type: 'number', format: 'decimal'),
                    new OA\Property(property: 'observaciones', type: 'string')
                ]
            )
        ),
        responses: [
            new OA\Response(
                response: 200,
                description: 'Nómina actualizada exitosamente'
            )
        ]
    )]
    public function update(UpdateNominaEmpleadoRequest $request, string $id): \Illuminate\Http\JsonResponse
    {
        $nomina = NominaEmpleado::findOrFail($id);
        $this->authorize('update', $nomina);

        $actualizada = $this->service->actualizar($nomina, $request->validated());
        $this->clearCache();

        return response()->json([
            'message' => 'Nómina actualizada exitosamente',
            'data' => $actualizada
        ]);
    }

    /**
     * Remove the specified resource from storage.
     */
    #[OA\Delete(
        path: '/api/nomina-empleados/{nominaEmpleado}',
        summary: 'Eliminar nómina',
        description: 'Elimina (soft delete) una nómina',
        security: [['sanctum' => []]],
        tags: ['Nómina Empleados'],
        parameters: [
            new OA\Parameter(
                name: 'nominaEmpleado',
                description: 'ID de la nómina',
                in: 'path',
                required: true,
                schema: new OA\Schema(type: 'integer')
            )
        ],
        responses: [
            new OA\Response(
                response: 200,
                description: 'Nómina eliminada exitosamente'
            )
        ]
    )]
    public function destroy(string $id): \Illuminate\Http\JsonResponse
    {
        $nomina = NominaEmpleado::findOrFail($id);
        $this->authorize('delete', $nomina);

        $this->service->eliminar($nomina);
        $this->clearCache();

        return response()->json([
            'message' => 'Nómina eliminada exitosamente'
        ]);
    }

    #[OA\Get(
        path: '/api/nomina-empleados/periodo/{periodoId}',
        operationId: 'nominaEmpleadosPorPeriodo',
        summary: 'Listar nóminas de empleados por período',
        security: [['sanctum' => []]],
        tags: ['Nómina Empleados'],
        parameters: [new OA\Parameter(name: 'periodoId', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))],
        responses: [new OA\Response(response: 200, description: 'Nóminas del período')]
    )]
    public function porPeriodo(Request $request, int $periodoId): JsonResponse
    {
        $this->authorize('viewAny', NominaEmpleado::class);
        $perPage = (int) $request->input('per_page', 15);

        return response()->json($this->service->porPeriodo($periodoId, $perPage));
    }

    #[OA\Get(
        path: '/api/nomina-empleados/empleado/{empleadoId}',
        operationId: 'nominaEmpleadosPorEmpleado',
        summary: 'Listar histórico de nóminas de un empleado',
        security: [['sanctum' => []]],
        tags: ['Nómina Empleados'],
        parameters: [new OA\Parameter(name: 'empleadoId', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))],
        responses: [new OA\Response(response: 200, description: 'Nóminas del empleado')]
    )]
    public function porEmpleado(Request $request, int $empleadoId): JsonResponse
    {
        $this->authorize('viewAny', NominaEmpleado::class);
        $perPage = (int) $request->input('per_page', 15);

        return response()->json($this->service->porEmpleado($empleadoId, $perPage));
    }

    #[OA\Get(
        path: '/api/nomina-empleados/resumen/periodo/{periodoId}',
        operationId: 'nominaEmpleadosResumenPorPeriodo',
        summary: 'Resumen consolidado de nómina por período',
        security: [['sanctum' => []]],
        tags: ['Nómina Empleados'],
        parameters: [new OA\Parameter(name: 'periodoId', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))],
        responses: [new OA\Response(response: 200, description: 'Totales consolidados del período')]
    )]
    public function resumenPorPeriodo(int $periodoId): JsonResponse
    {
        $this->authorize('viewAny', NominaEmpleado::class);

        return response()->json([
            'data' => $this->service->resumenPorPeriodo($periodoId),
        ]);
    }
}
