<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\InventarioProducto;
use App\Http\Requests\StoreInventarioProductoRequest;
use App\Http\Requests\UpdateInventarioProductoRequest;
use App\Http\Resources\InventarioProductoResource;
use App\Services\InventarioProductoService;
use App\Traits\HasEmpresaContext;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use OpenApi\Attributes as OA;

#[OA\Tag(
    name: 'Inventario de Productos',
    description: 'Gestión de inventario y existencias de productos por sucursal'
)]
class InventarioProductoController extends Controller
{
    use HasEmpresaContext;

    public function __construct(
        private readonly InventarioProductoService $service
    ) {
    }
    #[OA\Get(
        path: '/api/inventario-productos',
        summary: 'Listar inventario de productos',
        security: [['sanctum' => []]],
        tags: ['Inventario de Productos'],
        responses: [
        new OA\Response(response: 200, description: 'Operación exitosa'),
        ]
    )]

    public function index(Request $request): JsonResponse
    {
        $inventarios = $this->service->listar(
            $this->resolveEmpresaOrFail(),
            $request->only(['almacen_id', 'producto_id']),
            (int) $request->get('per_page', 15)
        );

        return $this->paginatedResponse($inventarios, InventarioProductoResource::class);
    }

    #[OA\Post(
        path: '/api/inventario-productos',
        summary: 'Crear registro de inventario',
        security: [['sanctum' => []]],
        tags: ['Inventario de Productos'],
        responses: [
        new OA\Response(response: 201, description: 'Recurso creado'),
        new OA\Response(response: 422, description: 'Error de validación'),
        ]
    )]


    public function store(StoreInventarioProductoRequest $request): JsonResponse
    {
        $inventario = $this->service->crear($request->validated());

        return $this->createdResponse(
            new InventarioProductoResource($inventario),
            'Inventario de producto creado exitosamente'
        );
    }

    #[OA\Get(
        path: '/api/inventario-productos/{inventarioProducto}',
        summary: 'Obtener inventario de producto',
        security: [['sanctum' => []]],
        tags: ['Inventario de Productos'],
        parameters: [
        new OA\Parameter(name: 'inventarioProducto', in: 'path', required: true, schema: new OA\Schema(type: 'integer')),
        ],
        responses: [
        new OA\Response(response: 200, description: 'Operación exitosa'),
        new OA\Response(response: 404, description: 'No encontrado'),
        ]
    )]


    public function show(InventarioProducto $inventarioProducto): JsonResponse
    {
        return $this->successResponse(new InventarioProductoResource($inventarioProducto));
    }

    #[OA\Put(
        path: '/api/inventario-productos/{inventarioProducto}',
        summary: 'Actualizar inventario',
        security: [['sanctum' => []]],
        tags: ['Inventario de Productos'],
        parameters: [
        new OA\Parameter(name: 'inventarioProducto', in: 'path', required: true, schema: new OA\Schema(type: 'integer')),
        ],
        responses: [
        new OA\Response(response: 200, description: 'Operación exitosa'),
        new OA\Response(response: 404, description: 'No encontrado'),
        ]
    )]


    public function update(UpdateInventarioProductoRequest $request, InventarioProducto $inventarioProducto): JsonResponse
    {
        $inventarioProducto = $this->service->actualizar($inventarioProducto, $request->validated());

        return $this->successResponse(
            new InventarioProductoResource($inventarioProducto),
            'Inventario de producto actualizado exitosamente'
        );
    }

    #[OA\Delete(
        path: '/api/inventario-productos/{inventarioProducto}',
        summary: 'Eliminar inventario de producto',
        security: [['sanctum' => []]],
        tags: ['Inventario de Productos'],
        parameters: [
            new OA\Parameter(name: 'inventarioProducto', in: 'path', required: true, schema: new OA\Schema(type: 'integer')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Eliminado exitosamente'),
            new OA\Response(response: 404, description: 'No encontrado'),
        ]
    )]
    public function destroy(InventarioProducto $inventarioProducto): JsonResponse
    {
        $this->service->eliminar($inventarioProducto);

        return $this->deletedResponse('Inventario de producto eliminado exitosamente');
    }

    #[OA\Get(
        path: '/api/inventario-productos/almacen/{almacenId}',
        summary: 'Inventario por almacén',
        security: [['sanctum' => []]],
        tags: ['Inventario de Productos'],
        parameters: [
            new OA\Parameter(name: 'almacenId', in: 'path', required: true, schema: new OA\Schema(type: 'integer')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Operación exitosa'),
            new OA\Response(response: 404, description: 'Almacén no encontrado'),
        ]
    )]
    public function porAlmacen(int $almacenId): JsonResponse
    {
        $inventarios = $this->service->porAlmacen($this->resolveEmpresaOrFail(), $almacenId);

        return $this->successResponse(InventarioProductoResource::collection($inventarios));
    }

    #[OA\Get(
        path: '/api/inventario-productos/alertas/bajo-stock',
        summary: 'Productos bajo stock mínimo',
        security: [['sanctum' => []]],
        tags: ['Inventario de Productos'],
        responses: [
            new OA\Response(response: 200, description: 'Operación exitosa'),
        ]
    )]
    public function bajoStockMinimo(): JsonResponse
    {
        $inventarios = $this->service->bajoStockMinimo($this->resolveEmpresaOrFail());

        return $this->successResponse(InventarioProductoResource::collection($inventarios));
    }

    #[OA\Get(
        path: '/api/inventario-productos/alertas/sobre-stock',
        summary: 'Productos sobre stock máximo',
        security: [['sanctum' => []]],
        tags: ['Inventario de Productos'],
        responses: [
            new OA\Response(response: 200, description: 'Operación exitosa'),
        ]
    )]
    public function sobreStockMaximo(): JsonResponse
    {
        $inventarios = $this->service->sobreStockMaximo($this->resolveEmpresaOrFail());

        return $this->successResponse(InventarioProductoResource::collection($inventarios));
    }

    #[OA\Get(
        path: '/api/inventario-productos/resumen/por-almacen',
        summary: 'Resumen de inventario agrupado por almacén',
        security: [['sanctum' => []]],
        tags: ['Inventario de Productos'],
        responses: [
            new OA\Response(response: 200, description: 'Operación exitosa'),
        ]
    )]
    public function resumenPorAlmacen(): JsonResponse
    {
        $resumen = $this->service->resumenPorAlmacen($this->resolveEmpresaOrFail());

        return $this->successResponse($resumen);
    }
}
