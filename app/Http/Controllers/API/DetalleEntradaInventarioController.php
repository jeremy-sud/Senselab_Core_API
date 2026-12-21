<?php

declare(strict_types=1);

namespace App\Http\Controllers\API;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreDetalleEntradaInventarioRequest;
use App\Http\Requests\UpdateDetalleEntradaInventarioRequest;
use App\Http\Resources\DetalleEntradaInventarioResource;
use App\Models\DetalleEntradaInventario;
use App\Models\EntradaInventario;
use App\Services\DetalleEntradaInventarioService;
use App\Traits\HasCacheableQueries;
use App\Traits\HasEmpresaContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use OpenApi\Attributes as OA;

/**
 * Controlador para Detalle de Entradas de Inventario
 *
 * Gestiona los productos específicos incluidos en cada entrada de inventario.
 *
 * @package App\Http\Controllers\API
 * @author Senselab - Jeremy Arias Solano
 */
class DetalleEntradaInventarioController extends Controller
{
    use HasCacheableQueries;
    use HasEmpresaContext;

    /** @var array<int, string> */
    protected array $cacheTags = ['detalles-entradas-inventario', 'inventario', 'entradas'];
    protected int $cacheTTL = 1800; // 30min - inventory detail semi-dynamic

    public function __construct(
        private readonly DetalleEntradaInventarioService $detalleEntradaService
    ) {
    }
    /**
     * Listar detalles de una entrada específica
     */
    #[OA\Get(
        path: '/api/entradas-inventario/{entradaId}/detalles',
        summary: 'Listar detalles de una entrada',
        description: 'Obtiene todos los productos incluidos en una entrada de inventario específica',
        security: [['sanctum' => []]],
        tags: ['Inventario - Entradas'],
        parameters: [
            new OA\Parameter(name: 'entradaId', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))
        ],
        responses: [
            new OA\Response(
                response: 200,
                description: 'Detalles de la entrada',
                content: new OA\JsonContent(
                    properties: [
                        new OA\Property(property: 'success', type: 'boolean', example: true),
                        new OA\Property(property: 'data', type: 'array', items: new OA\Items(ref: '#/components/schemas/DetalleEntradaInventario'))
                    ]
                )
            ),
            new OA\Response(response: 401, description: 'No autenticado'),
            new OA\Response(response: 404, description: 'Entrada no encontrada')
        ]
    )]
    public function index(Request $request, int $entradaId): AnonymousResourceCollection
    {
        $this->authorize('viewAny', DetalleEntradaInventario::class);

        $empresaId = $this->getEmpresaId();

        $cacheKey = $this->getCacheKey('index', ['empresa_id' => $empresaId, 'entrada_id' => $entradaId]);

        return $this->cacheQueryIfEnabled($cacheKey, function () use ($empresaId, $entradaId) {
            $entrada = EntradaInventario::where('empresa_id', $empresaId)->findOrFail($entradaId);

            $detalles = DetalleEntradaInventario::where('entrada_inventario_id', $entradaId)
                ->with(['producto.unidadMedida', 'producto.categoria'])
                ->get();

            return DetalleEntradaInventarioResource::collection($detalles);
        });
    }

    /**
     * Agregar producto a entrada de inventario
     */
    #[OA\Post(
        path: '/api/detalles-entradas-inventario',
        summary: 'Agregar producto a entrada',
        description: 'Agrega un producto a una entrada de inventario. Solo se permite si el estado de la entrada es Pendiente. Actualiza automáticamente el monto_total',
        security: [['sanctum' => []]],
        tags: ['Inventario - Entradas'],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['entrada_inventario_id', 'producto_id', 'cantidad', 'costo_unitario'],
                properties: [
                    new OA\Property(property: 'entrada_inventario_id', type: 'integer', example: 1),
                    new OA\Property(property: 'producto_id', type: 'integer', example: 15),
                    new OA\Property(property: 'cantidad', type: 'number', format: 'decimal', example: 50.00),
                    new OA\Property(property: 'costo_unitario', type: 'number', format: 'decimal', example: 25.50),
                    new OA\Property(property: 'lote', type: 'string', example: 'LOTE-2025-A123'),
                    new OA\Property(property: 'fecha_vencimiento', type: 'string', format: 'date', example: '2026-12-31')
                ]
            )
        ),
        responses: [
            new OA\Response(
                response: 201,
                description: 'Producto agregado',
                content: new OA\JsonContent(
                    properties: [
                        new OA\Property(property: 'success', type: 'boolean', example: true),
                        new OA\Property(property: 'message', type: 'string', example: 'Producto agregado a la entrada exitosamente'),
                        new OA\Property(property: 'data', ref: '#/components/schemas/DetalleEntradaInventario')
                    ]
                )
            ),
            new OA\Response(response: 401, description: 'No autenticado'),
            new OA\Response(response: 422, description: 'No se pueden agregar productos a una entrada ya procesada'),
            new OA\Response(response: 500, description: 'Error al agregar el producto')
        ]
    )]
    public function store(StoreDetalleEntradaInventarioRequest $request): DetalleEntradaInventarioResource|JsonResponse
    {
        $this->authorize('create', DetalleEntradaInventario::class);

        $empresaId = $this->getEmpresaId();

        $entrada = EntradaInventario::where('empresa_id', $empresaId)
            ->findOrFail((int) $request->entrada_inventario_id);

        if ($entrada->estado === 'Procesada') {
            return response()->json([
                'success' => false,
                'message' => 'No se pueden agregar productos a una entrada ya procesada'
            ], 422);
        }

        try {
            $detalle = $this->detalleEntradaService->crear($entrada, $request->validated());

            $this->flushCache();

            return (new DetalleEntradaInventarioResource($detalle))
                ->additional(['message' => 'Producto agregado a la entrada exitosamente']);

        } catch (\Exception $e) {
            if ($e instanceof \App\Exceptions\DomainException || $e instanceof \Illuminate\Validation\ValidationException || $e instanceof \Illuminate\Auth\Access\AuthorizationException || $e instanceof \Illuminate\Auth\AuthenticationException || $e instanceof \Illuminate\Database\Eloquent\ModelNotFoundException || $e instanceof \Symfony\Component\HttpKernel\Exception\HttpExceptionInterface) {
                throw $e;
            }
            return response()->json([
                'success' => false,
                'message' => 'Error al agregar el producto',
                'error' => config('app.debug') ? $e->getMessage() : 'Error interno del servidor'
            ], 500);
        }
    }

    /**
     * Mostrar detalle específico
     */
    #[OA\Get(
        path: '/api/detalles-entradas-inventario/{detalles_entradas_inventario}',
        summary: 'Obtener detalle de entrada',
        description: 'Retorna la información de un detalle específico de entrada de inventario',
        security: [['sanctum' => []]],
        tags: ['Inventario - Entradas'],
        parameters: [
            new OA\Parameter(name: 'detalles_entradas_inventario', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))
        ],
        responses: [
            new OA\Response(
                response: 200,
                description: 'Detalle encontrado',
                content: new OA\JsonContent(
                    properties: [
                        new OA\Property(property: 'success', type: 'boolean', example: true),
                        new OA\Property(property: 'data', ref: '#/components/schemas/DetalleEntradaInventario')
                    ]
                )
            ),
            new OA\Response(response: 401, description: 'No autenticado'),
            new OA\Response(response: 403, description: 'No autorizado'),
            new OA\Response(response: 404, description: 'Detalle no encontrado')
        ]
    )]
    public function show(Request $request, int $id): DetalleEntradaInventarioResource|JsonResponse
    {
        $detalle = DetalleEntradaInventario::with(['producto', 'entradaInventario'])
            ->findOrFail($id);

        $empresaId = $this->getEmpresaId();
        if ($detalle->entradaInventario === null || $detalle->entradaInventario->empresa_id !== $empresaId) {
            return response()->json([
                'success' => false,
                'message' => 'No autorizado'
            ], 403);
        }

        $this->authorize('view', $detalle);

        return new DetalleEntradaInventarioResource($detalle);
    }

    /**
     * Actualizar detalle de entrada
     */
    #[OA\Put(
        path: '/api/detalles-entradas-inventario/{detalles_entradas_inventario}',
        summary: 'Actualizar detalle de entrada',
        description: 'Modifica un detalle de entrada. Solo se permite si el estado de la entrada es Pendiente. Ajusta automáticamente el monto_total',
        security: [['sanctum' => []]],
        tags: ['Inventario - Entradas'],
        parameters: [
            new OA\Parameter(name: 'detalles_entradas_inventario', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))
        ],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['cantidad', 'costo_unitario'],
                properties: [
                    new OA\Property(property: 'cantidad', type: 'number', format: 'decimal', example: 60.00),
                    new OA\Property(property: 'costo_unitario', type: 'number', format: 'decimal', example: 26.00),
                    new OA\Property(property: 'lote', type: 'string', example: 'LOTE-2025-B456'),
                    new OA\Property(property: 'fecha_vencimiento', type: 'string', format: 'date', example: '2026-12-31')
                ]
            )
        ),
        responses: [
            new OA\Response(
                response: 200,
                description: 'Detalle actualizado',
                content: new OA\JsonContent(
                    properties: [
                        new OA\Property(property: 'success', type: 'boolean', example: true),
                        new OA\Property(property: 'message', type: 'string', example: 'Detalle actualizado exitosamente'),
                        new OA\Property(property: 'data', ref: '#/components/schemas/DetalleEntradaInventario')
                    ]
                )
            ),
            new OA\Response(response: 401, description: 'No autenticado'),
            new OA\Response(response: 403, description: 'No autorizado'),
            new OA\Response(response: 404, description: 'Detalle no encontrado'),
            new OA\Response(response: 422, description: 'No se puede modificar una entrada ya procesada'),
            new OA\Response(response: 500, description: 'Error al actualizar')
        ]
    )]
    public function update(UpdateDetalleEntradaInventarioRequest $request, int $id): DetalleEntradaInventarioResource|JsonResponse
    {
        $empresaId = $this->getEmpresaId();

        $detalle = DetalleEntradaInventario::with('entradaInventario')
            ->findOrFail($id);

        if ($detalle->entradaInventario === null || $detalle->entradaInventario->empresa_id !== $empresaId) {
            return response()->json([
                'success' => false,
                'message' => 'No autorizado'
            ], 403);
        }

        $this->authorize('update', $detalle);

        if ($detalle->entradaInventario->estado === 'Procesada') {
            return response()->json([
                'success' => false,
                'message' => 'No se puede modificar una entrada ya procesada'
            ], 422);
        }

        try {
            $detalleActualizado = $this->detalleEntradaService->actualizar($detalle, $request->validated());

            $this->flushCache();

            return (new DetalleEntradaInventarioResource($detalleActualizado))
                ->additional(['message' => 'Detalle actualizado exitosamente']);

        } catch (\Exception $e) {
            if ($e instanceof \App\Exceptions\DomainException || $e instanceof \Illuminate\Validation\ValidationException || $e instanceof \Illuminate\Auth\Access\AuthorizationException || $e instanceof \Illuminate\Auth\AuthenticationException || $e instanceof \Illuminate\Database\Eloquent\ModelNotFoundException || $e instanceof \Symfony\Component\HttpKernel\Exception\HttpExceptionInterface) {
                throw $e;
            }
            return response()->json([
                'success' => false,
                'message' => 'Error al actualizar el detalle',
                'error' => config('app.debug') ? $e->getMessage() : 'Error interno del servidor'
            ], 500);
        }
    }

    /**
     * Eliminar producto de la entrada
     */
    #[OA\Delete(
        path: '/api/detalles-entradas-inventario/{detalles_entradas_inventario}',
        summary: 'Eliminar detalle de entrada',
        description: 'Elimina un producto de la entrada. Solo se permite si el estado de la entrada es Pendiente. Ajusta automáticamente el monto_total',
        security: [['sanctum' => []]],
        tags: ['Inventario - Entradas'],
        parameters: [
            new OA\Parameter(name: 'detalles_entradas_inventario', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))
        ],
        responses: [
            new OA\Response(
                response: 200,
                description: 'Detalle eliminado',
                content: new OA\JsonContent(
                    properties: [
                        new OA\Property(property: 'success', type: 'boolean', example: true),
                        new OA\Property(property: 'message', type: 'string', example: 'Producto eliminado de la entrada exitosamente')
                    ]
                )
            ),
            new OA\Response(response: 401, description: 'No autenticado'),
            new OA\Response(response: 403, description: 'No autorizado'),
            new OA\Response(response: 404, description: 'Detalle no encontrado'),
            new OA\Response(response: 422, description: 'No se puede eliminar un producto de una entrada ya procesada'),
            new OA\Response(response: 500, description: 'Error al eliminar')
        ]
    )]
    public function destroy(Request $request, int $id): JsonResponse
    {
        $empresaId = $this->getEmpresaId();

        $detalle = DetalleEntradaInventario::with('entradaInventario')
            ->findOrFail($id);

        if ($detalle->entradaInventario === null || $detalle->entradaInventario->empresa_id !== $empresaId) {
            return response()->json([
                'success' => false,
                'message' => 'No autorizado'
            ], 403);
        }

        $this->authorize('delete', $detalle);

        if ($detalle->entradaInventario->estado === 'Procesada') {
            return response()->json([
                'success' => false,
                'message' => 'No se puede eliminar un producto de una entrada ya procesada'
            ], 422);
        }

        try {
            $this->detalleEntradaService->eliminar($detalle);

            $this->flushCache();

            return response()->json([
                'success' => true,
                'message' => 'Producto eliminado de la entrada exitosamente'
            ]);

        } catch (\Exception $e) {
            if ($e instanceof \App\Exceptions\DomainException || $e instanceof \Illuminate\Validation\ValidationException || $e instanceof \Illuminate\Auth\Access\AuthorizationException || $e instanceof \Illuminate\Auth\AuthenticationException || $e instanceof \Illuminate\Database\Eloquent\ModelNotFoundException || $e instanceof \Symfony\Component\HttpKernel\Exception\HttpExceptionInterface) {
                throw $e;
            }
            return response()->json([
                'success' => false,
                'message' => 'Error al eliminar el producto',
                'error' => config('app.debug') ? $e->getMessage() : 'Error interno del servidor'
            ], 500);
        }
    }
}
