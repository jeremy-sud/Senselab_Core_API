<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\Controller;
use App\Http\Resources\EtiquetaResource;
use App\Models\Etiqueta;
use App\Services\EtiquetaService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;
use App\Traits\HasCacheableQueries;
use OpenApi\Attributes as OA;

class EtiquetaController extends Controller
{
    use HasCacheableQueries;

    /** @var array<int, string> */
    protected array $cacheTags = ['etiquetas', 'catalogos'];
    protected int $cacheTTL = 7200; // 2 horas

    public function __construct(private readonly EtiquetaService $service)
    {
        $this->middleware('auth:sanctum');
    }

    /**
     * Display a listing of the resource.
     */
    #[OA\Get(
        path: '/api/etiquetas',
        summary: 'Listar etiquetas',
        description: 'Obtiene un listado de etiquetas para clasificación',
        security: [['sanctum' => []]],
        tags: ['Etiquetas'],
        parameters: [
            new OA\Parameter(
                name: 'per_page',
                description: 'Cantidad de registros por página',
                in: 'query',
                required: false,
                schema: new OA\Schema(type: 'integer', default: 15)
            ),
            new OA\Parameter(
                name: 'nombre',
                description: 'Buscar por nombre',
                in: 'query',
                required: false,
                schema: new OA\Schema(type: 'string')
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
    public function index(Request $request): AnonymousResourceCollection
    {
        $this->authorize('viewAny', Etiqueta::class);

        $cacheKey = $this->generateCacheKey('etiquetas.index', $request->all());

        return $this->getCached($cacheKey, function () use ($request) {
            $perPage = $request->input('per_page', 15);

            $query = Etiqueta::with('empresa')->activas();

            if ($request->filled('nombre')) {
                $query->porNombre($request->nombre);
            }

            $etiquetas = $query->orderBy('id')->paginate($perPage);

            return EtiquetaResource::collection($etiquetas);
        });
    }

    /**
     * Store a newly created resource in storage.
     */
    #[OA\Post(
        path: '/api/etiquetas',
        summary: 'Crear etiqueta',
        description: 'Crea una nueva etiqueta para clasificación',
        security: [['sanctum' => []]],
        tags: ['Etiquetas'],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['nombre'],
                properties: [
                    new OA\Property(property: 'nombre', type: 'string', example: 'Urgente'),
                    new OA\Property(property: 'color_hex', type: 'string', pattern: '^#[0-9A-Fa-f]{6}$', example: '#FF0000'),
                ]
            )
        ),
        responses: [
            new OA\Response(
                response: 201,
                description: 'Etiqueta creada exitosamente',
                content: new OA\JsonContent(
                    properties: [
                        new OA\Property(property: 'message', type: 'string'),
                        new OA\Property(property: 'data', type: 'object')
                    ]
                )
            )
        ]
    )]
    public function store(Request $request): JsonResponse
    {
        $this->authorize('create', Etiqueta::class);

        $validated = $request->validate([
            'nombre' => 'required|string|max:100',
            'color_hex' => ['nullable', 'regex:/^#[0-9A-Fa-f]{6}$/'],
        ]);

        DB::beginTransaction();
        try {
            $validated['empresa_id'] = auth('sanctum')->user()->empresa_id;

            $etiqueta = Etiqueta::create($validated);

            DB::commit();
            $this->clearCache();

            return (new EtiquetaResource($etiqueta->load('empresa')))
                ->additional(['message' => 'Etiqueta creada exitosamente'])
                ->response()
                ->setStatusCode(201);

        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json([
                'message' => 'Error al crear etiqueta',
                'error' => config('app.debug') ? $e->getMessage() : 'Error interno del servidor'
            ], 500);
        }
    }

    /**
     * Display the specified resource.
     */
    #[OA\Get(
        path: '/api/etiquetas/{id}',
        summary: 'Obtener etiqueta específica',
        description: 'Obtiene los detalles de una etiqueta',
        security: [['sanctum' => []]],
        tags: ['Etiquetas'],
        parameters: [
            new OA\Parameter(
                name: 'id',
                description: 'ID de la etiqueta',
                in: 'path',
                required: true,
                schema: new OA\Schema(type: 'integer')
            )
        ],
        responses: [
            new OA\Response(
                response: 200,
                description: 'Etiqueta obtenida exitosamente'
            )
        ]
    )]
    public function show(string $id): EtiquetaResource
    {
        $etiqueta = Etiqueta::with('empresa')->findOrFail($id);
        $this->authorize('view', $etiqueta);

        $cacheKey = $this->generateCacheKey("etiquetas.show.{$id}");

        return $this->getCached($cacheKey, function () use ($etiqueta) {
            return new EtiquetaResource($etiqueta);
        });
    }

    /**
     * Update the specified resource in storage.
     */
    #[OA\Put(
        path: '/api/etiquetas/{id}',
        summary: 'Actualizar etiqueta',
        description: 'Actualiza información de una etiqueta',
        security: [['sanctum' => []]],
        tags: ['Etiquetas'],
        parameters: [
            new OA\Parameter(
                name: 'id',
                description: 'ID de la etiqueta',
                in: 'path',
                required: true,
                schema: new OA\Schema(type: 'integer')
            )
        ],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                properties: [
                    new OA\Property(property: 'nombre', type: 'string'),
                    new OA\Property(property: 'color_hex', type: 'string', pattern: '^#[0-9A-Fa-f]{6}$'),
                    new OA\Property(property: 'activo', type: 'boolean')
                ]
            )
        ),
        responses: [
            new OA\Response(
                response: 200,
                description: 'Etiqueta actualizada exitosamente'
            )
        ]
    )]
    public function update(Request $request, string $id): EtiquetaResource|JsonResponse
    {
        $etiqueta = Etiqueta::findOrFail($id);
        $this->authorize('update', $etiqueta);

        $validated = $request->validate([
            'nombre' => 'sometimes|string|max:100',
            'color_hex' => ['nullable', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'activo' => 'sometimes|boolean',
        ]);

        DB::beginTransaction();
        try {
            $etiqueta->update($validated);

            DB::commit();
            $this->clearCache();

            return (new EtiquetaResource($etiqueta->fresh('empresa')))
                ->additional(['message' => 'Etiqueta actualizada exitosamente']);

        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json([
                'message' => 'Error al actualizar etiqueta',
                'error' => config('app.debug') ? $e->getMessage() : 'Error interno del servidor'
            ], 500);
        }
    }

    /**
     * Remove the specified resource from storage.
     */
    #[OA\Delete(
        path: '/api/etiquetas/{id}',
        summary: 'Eliminar etiqueta',
        description: 'Elimina (soft delete) una etiqueta',
        security: [['sanctum' => []]],
        tags: ['Etiquetas'],
        parameters: [
            new OA\Parameter(
                name: 'id',
                description: 'ID de la etiqueta',
                in: 'path',
                required: true,
                schema: new OA\Schema(type: 'integer')
            )
        ],
        responses: [
            new OA\Response(
                response: 200,
                description: 'Etiqueta eliminada exitosamente'
            )
        ]
    )]
    public function destroy(string $id): JsonResponse
    {
        $etiqueta = Etiqueta::findOrFail($id);
        $this->authorize('delete', $etiqueta);

        DB::beginTransaction();
        try {
            $etiqueta->update([
                'eliminado' => true,
                'activo' => false
            ]);

            DB::commit();
            $this->clearCache();

            return response()->json([
                'message' => 'Etiqueta eliminada exitosamente'
            ]);

        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json([
                'message' => 'Error al eliminar etiqueta',
                'error' => config('app.debug') ? $e->getMessage() : 'Error interno del servidor'
            ], 500);
        }
    }

    #[OA\Get(
        path: '/api/etiquetas/todas/list',
        operationId: 'etiquetasTodas',
        summary: 'Listar todas las etiquetas activas sin paginar',
        security: [['sanctum' => []]],
        tags: ['Etiquetas'],
        responses: [new OA\Response(response: 200, description: 'Listado completo de etiquetas activas')]
    )]
    public function todas(): AnonymousResourceCollection
    {
        $this->authorize('viewAny', Etiqueta::class);

        return EtiquetaResource::collection($this->service->todas());
    }

    #[OA\Get(
        path: '/api/etiquetas/estadisticas/uso',
        operationId: 'etiquetasEstadisticasUso',
        summary: 'Estadísticas de uso de etiquetas por entidad',
        security: [['sanctum' => []]],
        tags: ['Etiquetas'],
        responses: [new OA\Response(response: 200, description: 'Conteo de asignaciones por etiqueta')]
    )]
    public function estadisticas(): JsonResponse
    {
        $this->authorize('viewAny', Etiqueta::class);

        return response()->json([
            'data' => $this->service->estadisticas(),
        ]);
    }

    #[OA\Get(
        path: '/api/etiquetas/buscar',
        operationId: 'buscarEtiquetas',
        summary: 'Buscar etiquetas por nombre',
        security: [['sanctum' => []]],
        tags: ['Etiquetas'],
        parameters: [new OA\Parameter(name: 'q', in: 'query', required: false, schema: new OA\Schema(type: 'string', example: 'VIP'))],
        responses: [new OA\Response(response: 200, description: 'Etiquetas encontradas')]
    )]
    public function buscar(Request $request): AnonymousResourceCollection
    {
        $this->authorize('viewAny', Etiqueta::class);
        $termino = (string) ($request->query('q') ?? $request->query('buscar') ?? $request->query('nombre') ?? '');

        return EtiquetaResource::collection($this->service->buscar($termino));
    }
}
