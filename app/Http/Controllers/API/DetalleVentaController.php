<?php

declare(strict_types=1);

/**
 * API Controller para `DetalleVenta`.
 *
 * Gestiona las líneas de detalle de ventas: listado, creación y consultas
 * paginadas. Usa caching para mejorar rendimiento en endpoints frecuentes.
 */

namespace App\Http\Controllers\API;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreDetalleVentaRequest;
use App\Http\Requests\UpdateDetalleVentaRequest;
use App\Http\Resources\DetalleVentaResource;
use App\Models\DetalleVenta;
use App\Services\DetalleVentaService;
use App\Traits\HasCacheableQueries;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use OpenApi\Attributes as OA;

class DetalleVentaController extends Controller
{
    use HasCacheableQueries;

    /** @var array<int, string> */
    protected array $cacheTags = ['detalle_ventas', 'ventas', 'transacciones'];
    protected int $cacheTTL = 600; // 10 minutos (datos muy dinámicos)

    public function __construct(
        private readonly DetalleVentaService $detalleVentaService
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
        path: '/api/detalle-ventas',
        summary: 'Listar detalles de ventas',
        description: 'Obtiene un listado paginado de detalles de ventas con filtros',
        security: [['sanctum' => []]],
        tags: ['Detalle Ventas'],
        parameters: [
            new OA\Parameter(
                name: 'per_page',
                description: 'Cantidad de registros por página',
                in: 'query',
                required: false,
                schema: new OA\Schema(type: 'integer', default: 15)
            ),
            new OA\Parameter(
                name: 'venta_id',
                description: 'Filtrar por venta',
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
                description: 'Listado de detalles obtenido exitosamente',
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
        $this->authorize('viewAny', DetalleVenta::class);

        $cacheKey = $this->generateCacheKey('detalle_ventas.index', $request->only(['venta_id', 'producto_id', 'page', 'per_page']));

        return $this->getCached($cacheKey, function () use ($request) {
            $perPage = $request->input('per_page', 15);

            $query = DetalleVenta::whereHas('venta', function ($q) use ($request) {
                $q->where('empresa_id', $this->authenticatedUser($request)->empresa_id);
            })->with(['venta', 'producto', 'tipoImpuesto'])
                ->activos();

            if ($request->filled('venta_id')) {
                $query->where('venta_id', $request->venta_id);
            }

            if ($request->filled('producto_id')) {
                $query->where('producto_id', $request->producto_id);
            }

            $detalles = $query->orderBy('id', 'desc')->paginate($perPage);

            return DetalleVentaResource::collection($detalles);
        });
    }

    /**
     * Store a newly created resource in storage.
     */
    #[OA\Post(
        path: '/api/detalle-ventas',
        summary: 'Crear detalle de venta',
        description: 'Crea un nuevo detalle de venta',
        security: [['sanctum' => []]],
        tags: ['Detalle Ventas'],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['venta_id', 'producto_id', 'cantidad', 'precio_unitario'],
                properties: [
                    new OA\Property(property: 'venta_id', type: 'integer', example: 1),
                    new OA\Property(property: 'producto_id', type: 'integer', example: 5),
                    new OA\Property(property: 'numero_linea', type: 'integer', example: 1),
                    new OA\Property(property: 'cantidad', type: 'number', format: 'decimal', example: 10.00),
                    new OA\Property(property: 'precio_unitario', type: 'number', format: 'decimal', example: 150.00),
                    new OA\Property(property: 'porcentaje_descuento', type: 'number', format: 'decimal', example: 5.00),
                    new OA\Property(property: 'tipo_impuesto_id', type: 'integer', example: 1),
                    new OA\Property(property: 'tasa_impuesto', type: 'number', format: 'decimal', example: 13.00),
                    new OA\Property(property: 'detalle_adicional', type: 'string', example: 'Producto especial'),
                ]
            )
        ),
        responses: [
            new OA\Response(
                response: 201,
                description: 'Detalle creado exitosamente',
                content: new OA\JsonContent(
                    properties: [
                        new OA\Property(property: 'message', type: 'string', example: 'Detalle de venta creado exitosamente'),
                        new OA\Property(property: 'data', type: 'object')
                    ]
                )
            ),
            new OA\Response(response: 422, description: 'Error de validación')
        ]
    )]
    public function store(StoreDetalleVentaRequest $request): DetalleVentaResource|JsonResponse
    {
        $this->authorize('create', DetalleVenta::class);

        try {
            $detalle = $this->detalleVentaService->crear($request->validated());
            $this->clearCache();

            return (new DetalleVentaResource($detalle))
                ->additional(['message' => 'Detalle de venta creado exitosamente']);

        } catch (\Exception $e) {
            if ($e instanceof \App\Exceptions\DomainException || $e instanceof \Illuminate\Validation\ValidationException || $e instanceof \Illuminate\Auth\Access\AuthorizationException || $e instanceof \Illuminate\Auth\AuthenticationException || $e instanceof \Illuminate\Database\Eloquent\ModelNotFoundException || $e instanceof \Symfony\Component\HttpKernel\Exception\HttpExceptionInterface) {
                throw $e;
            }
            return response()->json([
                'message' => 'Error al crear detalle de venta',
                'error' => config('app.debug') ? $e->getMessage() : 'Error interno del servidor'
            ], 500);
        }
    }

    /**
     * Display the specified resource.
     */
    #[OA\Get(
        path: '/api/detalle-ventas/{detalleVenta}',
        summary: 'Obtener detalle de venta',
        description: 'Obtiene un detalle de venta específico',
        security: [['sanctum' => []]],
        tags: ['Detalle Ventas'],
        parameters: [
            new OA\Parameter(
                name: 'detalleVenta',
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
            ),
            new OA\Response(response: 404, description: 'Detalle no encontrado')
        ]
    )]
    public function show(string $id): DetalleVentaResource
    {
        $detalle = DetalleVenta::with(['venta', 'producto', 'tipoImpuesto'])->findOrFail($id);
        $this->authorize('view', $detalle);

        $cacheKey = $this->generateCacheKey("detalle_ventas.show.{$id}");

        return $this->getCached($cacheKey, function () use ($detalle) {
            return new DetalleVentaResource($detalle);
        });
    }

    /**
     * Update the specified resource in storage.
     */
    #[OA\Put(
        path: '/api/detalle-ventas/{detalleVenta}',
        summary: 'Actualizar detalle de venta',
        description: 'Actualiza un detalle de venta existente',
        security: [['sanctum' => []]],
        tags: ['Detalle Ventas'],
        parameters: [
            new OA\Parameter(
                name: 'detalleVenta',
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
                    new OA\Property(property: 'cantidad', type: 'number', format: 'decimal', example: 15.00),
                    new OA\Property(property: 'precio_unitario', type: 'number', format: 'decimal', example: 175.00),
                    new OA\Property(property: 'porcentaje_descuento', type: 'number', format: 'decimal', example: 10.00),
                    new OA\Property(property: 'detalle_adicional', type: 'string')
                ]
            )
        ),
        responses: [
            new OA\Response(
                response: 200,
                description: 'Detalle actualizado exitosamente',
                content: new OA\JsonContent(
                    properties: [
                        new OA\Property(property: 'message', type: 'string'),
                        new OA\Property(property: 'data', type: 'object')
                    ]
                )
            )
        ]
    )]
    public function update(UpdateDetalleVentaRequest $request, string $id): DetalleVentaResource|JsonResponse
    {
        $detalle = DetalleVenta::findOrFail($id);
        $this->authorize('update', $detalle);

        try {
            $detalleActualizado = $this->detalleVentaService->actualizar($detalle, $request->validated());
            $this->clearCache();

            return (new DetalleVentaResource($detalleActualizado))
                ->additional(['message' => 'Detalle de venta actualizado exitosamente']);

        } catch (\Exception $e) {
            if ($e instanceof \App\Exceptions\DomainException || $e instanceof \Illuminate\Validation\ValidationException || $e instanceof \Illuminate\Auth\Access\AuthorizationException || $e instanceof \Illuminate\Auth\AuthenticationException || $e instanceof \Illuminate\Database\Eloquent\ModelNotFoundException || $e instanceof \Symfony\Component\HttpKernel\Exception\HttpExceptionInterface) {
                throw $e;
            }
            return response()->json([
                'message' => 'Error al actualizar detalle de venta',
                'error' => config('app.debug') ? $e->getMessage() : 'Error interno del servidor'
            ], 500);
        }
    }

    /**
     * Remove the specified resource from storage.
     */
    #[OA\Delete(
        path: '/api/detalle-ventas/{detalleVenta}',
        summary: 'Eliminar detalle de venta',
        description: 'Elimina (soft delete) un detalle de venta',
        security: [['sanctum' => []]],
        tags: ['Detalle Ventas'],
        parameters: [
            new OA\Parameter(
                name: 'detalleVenta',
                description: 'ID del detalle',
                in: 'path',
                required: true,
                schema: new OA\Schema(type: 'integer')
            )
        ],
        responses: [
            new OA\Response(
                response: 200,
                description: 'Detalle eliminado exitosamente',
                content: new OA\JsonContent(
                    properties: [new OA\Property(property: 'message', type: 'string')]
                )
            )
        ]
    )]
    public function destroy(string $id): JsonResponse
    {
        $detalle = DetalleVenta::findOrFail($id);
        $this->authorize('delete', $detalle);

        try {
            $this->detalleVentaService->eliminar($detalle);
            $this->clearCache();

            return response()->json([
                'message' => 'Detalle de venta eliminado exitosamente'
            ]);

        } catch (\Exception $e) {
            if ($e instanceof \App\Exceptions\DomainException || $e instanceof \Illuminate\Validation\ValidationException || $e instanceof \Illuminate\Auth\Access\AuthorizationException || $e instanceof \Illuminate\Auth\AuthenticationException || $e instanceof \Illuminate\Database\Eloquent\ModelNotFoundException || $e instanceof \Symfony\Component\HttpKernel\Exception\HttpExceptionInterface) {
                throw $e;
            }
            return response()->json([
                'message' => 'Error al eliminar detalle de venta',
                'error' => config('app.debug') ? $e->getMessage() : 'Error interno del servidor'
            ], 500);
        }
    }
}
