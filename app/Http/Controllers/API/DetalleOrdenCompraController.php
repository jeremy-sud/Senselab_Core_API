<?php

declare(strict_types=1);

/**
 * API Controller para `DetalleOrdenCompra`.
 *
 * Administra las líneas de detalle asociadas a órdenes de compra. Incluye
 * endpoints paginados y operaciones de creación con validaciones.
 */

namespace App\Http\Controllers\API;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreDetalleOrdenCompraRequest;
use App\Http\Requests\UpdateDetalleOrdenCompraRequest;
use App\Http\Resources\DetalleOrdenCompraResource;
use App\Models\DetalleOrdenCompra;
use App\Services\DetalleOrdenCompraService;
use App\Traits\HasCacheableQueries;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use OpenApi\Attributes as OA;

class DetalleOrdenCompraController extends Controller
{
    use HasCacheableQueries;

    /** @var array<int, string> */
    protected array $cacheTags = ['detalle_ordenes_compra', 'ordenes_compra', 'compras'];
    protected int $cacheTTL = 1200; // 20 minutos

    public function __construct(
        private readonly DetalleOrdenCompraService $detalleOrdenCompraService
    ) {
        $this->middleware('auth:sanctum');
    }

    /**
     * Alias para getCacheKey (compatibilidad)
     */
    /**
     * @param array<string, mixed> $params
     */
    /**
     * @param array<string, mixed> $params
     */
    protected function generateCacheKey(string $method, array $params = []): string
    {
        return $this->getCacheKey($method, $params);
    }

    /**
     * Display a listing of the resource.
     */
    #[OA\Get(
        path: '/api/ordenes-compra/{ordenCompraId}/detalles',
        summary: 'Listar detalles de órdenes de compra',
        description: 'Obtiene un listado paginado de detalles de órdenes de compra',
        security: [['sanctum' => []]],
        tags: ['Detalle Órdenes Compra'],
        parameters: [
            new OA\Parameter(
                name: 'per_page',
                description: 'Cantidad de registros por página',
                in: 'query',
                required: false,
                schema: new OA\Schema(type: 'integer', default: 15)
            ),
            new OA\Parameter(
                name: 'orden_compra_id',
                description: 'Filtrar por orden de compra',
                in: 'query',
                required: false,
                schema: new OA\Schema(type: 'integer')
            ),
            new OA\Parameter(
                name: 'producto_id',
                description: 'Filtrar por producto',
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
    public function index(Request $request, ?int $ordenCompraId = null): AnonymousResourceCollection
    {
        $this->authorize('viewAny', DetalleOrdenCompra::class);

        $ordenId = $ordenCompraId ?? $request->input('orden_compra_id');
        $cacheKey = $this->generateCacheKey('detalle_ordenes_compra.index', array_merge($request->only(['producto_id', 'page', 'per_page']), [
            'orden_compra_id' => $ordenId,
        ]));

        return $this->getCached($cacheKey, function () use ($request, $ordenId) {
            $perPage = $request->input('per_page', 15);

            $query = DetalleOrdenCompra::with(['ordenCompra', 'producto'])
                ->activos();

            if ($ordenId !== null && $ordenId !== '') {
                $query->where('orden_compra_id', $ordenId);
            }

            if ($request->filled('producto_id')) {
                $query->where('producto_id', $request->producto_id);
            }

            $detalles = $query->orderBy('id', 'desc')->paginate($perPage);

            return DetalleOrdenCompraResource::collection($detalles);
        });
    }

    /**
     * Store a newly created resource in storage.
     */
    #[OA\Post(
        path: '/api/detalles-orden-compra',
        summary: 'Crear detalle de orden de compra',
        description: 'Crea un nuevo detalle de orden de compra',
        security: [['sanctum' => []]],
        tags: ['Detalle Órdenes Compra'],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['orden_compra_id', 'producto_id', 'cantidad', 'precio_unitario'],
                properties: [
                    new OA\Property(property: 'orden_compra_id', type: 'integer', example: 1),
                    new OA\Property(property: 'producto_id', type: 'integer', example: 5),
                    new OA\Property(property: 'numero_linea', type: 'integer', example: 1),
                    new OA\Property(property: 'cantidad', type: 'number', format: 'decimal', example: 50.00),
                    new OA\Property(property: 'precio_unitario', type: 'number', format: 'decimal', example: 125.00),
                    new OA\Property(property: 'porcentaje_impuesto', type: 'number', format: 'decimal', example: 13.00),
                    new OA\Property(property: 'detalle_adicional', type: 'string', example: 'Producto importado'),
                ]
            )
        ),
        responses: [
            new OA\Response(
                response: 201,
                description: 'Detalle creado exitosamente',
                content: new OA\JsonContent(
                    properties: [
                        new OA\Property(property: 'message', type: 'string'),
                        new OA\Property(property: 'data', type: 'object')
                    ]
                )
            )
        ]
    )]
    public function store(StoreDetalleOrdenCompraRequest $request): DetalleOrdenCompraResource|JsonResponse
    {
        $this->authorize('create', DetalleOrdenCompra::class);

        try {
            $detalle = $this->detalleOrdenCompraService->crear($request->validated());
            $this->clearCache();

            return (new DetalleOrdenCompraResource($detalle))
                ->additional(['message' => 'Detalle de orden de compra creado exitosamente']);

        } catch (\Exception $e) {
            if ($e instanceof \App\Exceptions\DomainException || $e instanceof \Illuminate\Validation\ValidationException || $e instanceof \Illuminate\Auth\Access\AuthorizationException || $e instanceof \Illuminate\Auth\AuthenticationException || $e instanceof \Illuminate\Database\Eloquent\ModelNotFoundException || $e instanceof \Symfony\Component\HttpKernel\Exception\HttpExceptionInterface) {
                throw $e;
            }
            return response()->json([
                'message' => 'Error al crear detalle',
                'error' => config('app.debug') ? $e->getMessage() : 'Error interno del servidor'
            ], 500);
        }
    }

    /**
     * Display the specified resource.
     */
    #[OA\Get(
        path: '/api/detalles-orden-compra/{id}',
        summary: 'Obtener detalle de orden de compra',
        description: 'Obtiene un detalle específico',
        security: [['sanctum' => []]],
        tags: ['Detalle Órdenes Compra'],
        parameters: [
            new OA\Parameter(
                name: 'id',
                description: 'ID del detalle',
                in: 'path',
                required: true,
                schema: new OA\Schema(type: 'integer')
            )
        ],
        responses: [
            new OA\Response(
                response: 200,
                description: 'Detalle obtenido exitosamente',
                content: new OA\JsonContent(properties: [new OA\Property(property: 'data', type: 'object')])
            )
        ]
    )]
    public function show(string $id): DetalleOrdenCompraResource
    {
        $detalle = DetalleOrdenCompra::with(['ordenCompra', 'producto'])->findOrFail($id);
        $this->authorize('view', $detalle);

        $cacheKey = $this->generateCacheKey("detalle_ordenes_compra.show.{$id}");

        return $this->getCached($cacheKey, function () use ($detalle) {
            return new DetalleOrdenCompraResource($detalle);
        });
    }

    /**
     * Update the specified resource in storage.
     */
    #[OA\Put(
        path: '/api/detalles-orden-compra/{id}',
        summary: 'Actualizar detalle de orden de compra',
        description: 'Actualiza un detalle existente',
        security: [['sanctum' => []]],
        tags: ['Detalle Órdenes Compra'],
        parameters: [
            new OA\Parameter(
                name: 'id',
                description: 'ID del detalle',
                in: 'path',
                required: true,
                schema: new OA\Schema(type: 'integer')
            )
        ],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                properties: [
                    new OA\Property(property: 'cantidad', type: 'number', format: 'decimal', example: 75.00),
                    new OA\Property(property: 'precio_unitario', type: 'number', format: 'decimal', example: 130.00),
                    new OA\Property(property: 'detalle_adicional', type: 'string')
                ]
            )
        ),
        responses: [
            new OA\Response(
                response: 200,
                description: 'Detalle actualizado exitosamente'
            )
        ]
    )]
    public function update(UpdateDetalleOrdenCompraRequest $request, string $id): DetalleOrdenCompraResource|JsonResponse
    {
        $detalle = DetalleOrdenCompra::findOrFail($id);
        $this->authorize('update', $detalle);

        try {
            $detalleActualizado = $this->detalleOrdenCompraService->actualizar($detalle, $request->validated());
            $this->clearCache();

            return (new DetalleOrdenCompraResource($detalleActualizado))
                ->additional(['message' => 'Detalle actualizado exitosamente']);

        } catch (\Exception $e) {
            if ($e instanceof \App\Exceptions\DomainException || $e instanceof \Illuminate\Validation\ValidationException || $e instanceof \Illuminate\Auth\Access\AuthorizationException || $e instanceof \Illuminate\Auth\AuthenticationException || $e instanceof \Illuminate\Database\Eloquent\ModelNotFoundException || $e instanceof \Symfony\Component\HttpKernel\Exception\HttpExceptionInterface) {
                throw $e;
            }
            return response()->json([
                'message' => 'Error al actualizar detalle',
                'error' => config('app.debug') ? $e->getMessage() : 'Error interno del servidor'
            ], 500);
        }
    }

    /**
     * Remove the specified resource from storage.
     */
    #[OA\Delete(
        path: '/api/detalles-orden-compra/{id}',
        summary: 'Eliminar detalle de orden de compra',
        description: 'Elimina (soft delete) un detalle',
        security: [['sanctum' => []]],
        tags: ['Detalle Órdenes Compra'],
        parameters: [
            new OA\Parameter(
                name: 'id',
                description: 'ID del detalle',
                in: 'path',
                required: true,
                schema: new OA\Schema(type: 'integer')
            )
        ],
        responses: [
            new OA\Response(
                response: 200,
                description: 'Detalle eliminado exitosamente'
            )
        ]
    )]
    public function destroy(string $id): JsonResponse
    {
        $detalle = DetalleOrdenCompra::findOrFail($id);
        $this->authorize('delete', $detalle);

        try {
            $this->detalleOrdenCompraService->eliminar($detalle);
            $this->clearCache();

            return response()->json([
                'message' => 'Detalle eliminado exitosamente'
            ]);

        } catch (\Exception $e) {
            if ($e instanceof \App\Exceptions\DomainException || $e instanceof \Illuminate\Validation\ValidationException || $e instanceof \Illuminate\Auth\Access\AuthorizationException || $e instanceof \Illuminate\Auth\AuthenticationException || $e instanceof \Illuminate\Database\Eloquent\ModelNotFoundException || $e instanceof \Symfony\Component\HttpKernel\Exception\HttpExceptionInterface) {
                throw $e;
            }
            return response()->json([
                'message' => 'Error al eliminar detalle',
                'error' => config('app.debug') ? $e->getMessage() : 'Error interno del servidor'
            ], 500);
        }
    }
}
