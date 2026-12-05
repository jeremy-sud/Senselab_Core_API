<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\Controller;
use App\Models\Caja;
use App\Services\CajaService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use App\Traits\HasCacheableQueries;
use OpenApi\Attributes as OA;
use App\Http\Resources\CajaResource;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\JsonResponse;

class CajaController extends Controller
{
    use HasCacheableQueries;

    /** @var array<int, string> */
    protected array $cacheTags = ['cajas', 'sucursales', 'configuracion'];
    protected int $cacheTTL = 3600; // 1 hora

    public function __construct(private readonly CajaService $service)
    {
        $this->middleware('auth:sanctum');
    }

    /**
     * Display a listing of the resource.
     */
    #[OA\Get(
        path: '/api/cajas',
        summary: 'Listar cajas registradoras',
        description: 'Obtiene un listado paginado de cajas',
        security: [['sanctum' => []]],
        tags: ['Cajas'],
        parameters: [
            new OA\Parameter(
                name: 'per_page',
                description: 'Cantidad de registros por página',
                in: 'query',
                required: false,
                schema: new OA\Schema(type: 'integer', default: 15)
            ),
            new OA\Parameter(
                name: 'sucursal_id',
                description: 'Filtrar por sucursal',
                in: 'query',
                required: false,
                schema: new OA\Schema(type: 'integer')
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
        $this->authorize('viewAny', Caja::class);

        $cacheKey = $this->generateCacheKey('caja.index', $request->all());

        return $this->getCached($cacheKey, function () use ($request) {
            $perPage = $request->input('per_page', 15);

            $query = Caja::with(['sucursal', 'usuario']);

            if ($request->filled('sucursal_id')) {
                $query->where('sucursal_id', $request->sucursal_id);
            }

            if ($request->filled('estado')) {
                $query->where('estado', $request->estado);
            }

            $cajas = $query->orderBy('id', 'desc')->paginate($perPage);

            return CajaResource::collection($cajas);
        });
    }

    /**
     * Store a newly created resource in storage.
     */
    #[OA\Post(
        path: '/api/cajas',
        summary: 'Crear caja registradora',
        description: 'Crea una nueva caja para una sucursal',
        security: [['sanctum' => []]],
        tags: ['Cajas'],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['sucursal_id', 'nombre'],
                properties: [
                    new OA\Property(property: 'sucursal_id', type: 'integer', example: 1),
                    new OA\Property(property: 'nombre', type: 'string', example: 'Caja 1'),
                    new OA\Property(property: 'descripcion', type: 'string', example: 'Caja principal mostrador'),
                ]
            )
        ),
        responses: [
            new OA\Response(
                response: 201,
                description: 'Caja creada exitosamente',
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
        $this->authorize('create', Caja::class);

        $validated = $request->validate([
            'sucursal_id' => 'required|exists:sucursales,id',
            'nombre' => 'required|string|max:100',
            'descripcion' => 'nullable|string',
        ]);

        DB::beginTransaction();
        try {
            $caja = Caja::create($validated);

            DB::commit();
            $this->clearCache();

            return (new CajaResource($caja->load('sucursal')))
                ->additional(['message' => 'Caja creada exitosamente'])
                ->response()
                ->setStatusCode(201);

        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json([
                'message' => 'Error al crear caja',
                'error' => config('app.debug') ? $e->getMessage() : 'Error interno del servidor'
            ], 500);
        }
    }

    /**
     * Display the specified resource.
     */
    #[OA\Get(
        path: '/api/cajas/{id}',
        summary: 'Obtener caja específica',
        description: 'Obtiene los detalles de una caja',
        security: [['sanctum' => []]],
        tags: ['Cajas'],
        parameters: [
            new OA\Parameter(
                name: 'id',
                description: 'ID de la caja',
                in: 'path',
                required: true,
                schema: new OA\Schema(type: 'integer')
            )
        ],
        responses: [
            new OA\Response(
                response: 200,
                description: 'Caja obtenida exitosamente'
            )
        ]
    )]
    public function show(string $id): CajaResource
    {
        $caja = Caja::with(['sucursal', 'usuario', 'movimientos'])->findOrFail($id);
        $this->authorize('view', $caja);

        $cacheKey = $this->generateCacheKey("caja.show.{$id}");

        return $this->getCached($cacheKey, function () use ($caja) {
            return new CajaResource($caja);
        });
    }

    /**
     * Update the specified resource in storage.
     */
    #[OA\Put(
        path: '/api/cajas/{id}',
        summary: 'Actualizar caja',
        description: 'Actualiza información de una caja',
        security: [['sanctum' => []]],
        tags: ['Cajas'],
        parameters: [
            new OA\Parameter(
                name: 'id',
                description: 'ID de la caja',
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
                    new OA\Property(property: 'descripcion', type: 'string'),
                    new OA\Property(property: 'activo', type: 'boolean')
                ]
            )
        ),
        responses: [
            new OA\Response(
                response: 200,
                description: 'Caja actualizada exitosamente'
            )
        ]
    )]
    public function update(Request $request, string $id): CajaResource
    {
        $caja = Caja::findOrFail($id);
        $this->authorize('update', $caja);

        $validated = $request->validate([
            'nombre' => 'sometimes|string|max:100',
            'descripcion' => 'nullable|string',
            'activo' => 'sometimes|boolean',
        ]);

        DB::beginTransaction();
        try {
            $caja->update($validated);

            DB::commit();
            $this->clearCache();

            return (new CajaResource($caja->fresh('sucursal')))
                ->additional(['message' => 'Caja actualizada exitosamente']);

        } catch (\Exception $e) {
            DB::rollBack();
            throw $e;
        }
    }

    /**
     * Remove the specified resource from storage.
     */
    #[OA\Delete(
        path: '/api/cajas/{id}',
        summary: 'Eliminar caja',
        description: 'Elimina (soft delete) una caja',
        security: [['sanctum' => []]],
        tags: ['Cajas'],
        parameters: [
            new OA\Parameter(
                name: 'id',
                description: 'ID de la caja',
                in: 'path',
                required: true,
                schema: new OA\Schema(type: 'integer')
            )
        ],
        responses: [
            new OA\Response(
                response: 200,
                description: 'Caja eliminada exitosamente'
            )
        ]
    )]
    public function destroy(string $id): JsonResponse
    {
        $caja = Caja::findOrFail($id);
        $this->authorize('delete', $caja);

        DB::beginTransaction();
        try {
            $caja->update([
                'eliminado' => true,
                'activo' => false
            ]);

            DB::commit();
            $this->clearCache();

            return response()->json([
                'message' => 'Caja eliminada exitosamente'
            ]);

        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json([
                'message' => 'Error al eliminar caja',
                'error' => config('app.debug') ? $e->getMessage() : 'Error interno del servidor'
            ], 500);
        }
    }

    #[OA\Get(
        path: '/api/cajas/sucursal/{sucursalId}',
        operationId: 'cajasPorSucursal',
        summary: 'Listar cajas por sucursal',
        security: [['sanctum' => []]],
        tags: ['Cajas'],
        parameters: [new OA\Parameter(name: 'sucursalId', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))],
        responses: [new OA\Response(response: 200, description: 'Cajas de la sucursal')]
    )]
    public function porSucursal(int $sucursalId): AnonymousResourceCollection
    {
        $this->authorize('viewAny', Caja::class);

        return CajaResource::collection($this->service->porSucursal($sucursalId));
    }

    #[OA\Get(
        path: '/api/cajas/activas/list',
        operationId: 'cajasActivas',
        summary: 'Listar cajas activas del tenant',
        security: [['sanctum' => []]],
        tags: ['Cajas'],
        responses: [new OA\Response(response: 200, description: 'Cajas activas')]
    )]
    public function activas(): AnonymousResourceCollection
    {
        $this->authorize('viewAny', Caja::class);

        return CajaResource::collection($this->service->activas());
    }

    #[OA\Post(
        path: '/api/cajas/{caja}/toggle-activo',
        operationId: 'toggleCajaActivo',
        summary: 'Activar o desactivar una caja registradora',
        security: [['sanctum' => []]],
        tags: ['Cajas'],
        parameters: [new OA\Parameter(name: 'caja', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))],
        responses: [
            new OA\Response(response: 200, description: 'Estado de caja actualizado'),
            new OA\Response(response: 404, description: 'Caja no encontrada'),
        ]
    )]
    public function toggleActivo(int $caja): JsonResponse
    {
        $modelo = Caja::findOrFail($caja);
        $this->authorize('update', $modelo);

        $actualizada = $this->service->toggleActivo($modelo);
        $this->clearCache();

        return response()->json([
            'message' => $actualizada->activo ? 'Caja activada exitosamente' : 'Caja desactivada exitosamente',
            'data' => new CajaResource($actualizada),
        ]);
    }
}
