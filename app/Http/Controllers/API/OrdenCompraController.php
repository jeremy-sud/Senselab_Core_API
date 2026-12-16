<?php

declare(strict_types=1);

namespace App\Http\Controllers\API;

use App\Http\Controllers\Controller;
use App\Http\Requests\CancelarOrdenCompraRequest;
use App\Http\Requests\RecibirOrdenCompraRequest;
use App\Http\Requests\StoreOrdenCompraRequest;
use App\Http\Requests\UpdateOrdenCompraRequest;
use App\Http\Resources\OrdenCompraResource;
use App\Models\OrdenCompra;
use App\Models\Usuario;
use App\Services\OrdenCompraService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use OpenApi\Attributes as OA;

/**
 * OrdenCompraController - Versión Refactorizada (FASE 8)
 *
 * Controlador simplificado usando Service Layer Pattern.
 * Delegación: Validación → Service → Response
 *
 * Reducción de líneas: 356 → ~185 (-48%)
 * Refactorización completada: FASE 8
 *
 * @package App\Http\Controllers\API
 * @author Senselab
 */
class OrdenCompraController extends Controller
{
    public function __construct(private OrdenCompraService $ordenCompraService)
    {
    }

    /**
     * GET /api/ordenes-compra
     * Listar órdenes de compra con filtros
     */
    #[OA\Get(
        path: '/api/ordenes-compra',
        summary: 'Listar órdenes de compra',
        description: 'Obtiene listado paginado de órdenes de compra con filtros',
        security: [['sanctum' => []]],
        tags: ['Órdenes de Compra'],
        parameters: [
            new OA\Parameter(name: 'per_page', in: 'query', required: false, schema: new OA\Schema(type: 'integer', default: 15)),
            new OA\Parameter(name: 'empresa_id', in: 'query', required: false, schema: new OA\Schema(type: 'integer')),
            new OA\Parameter(name: 'proveedor_id', in: 'query', required: false, schema: new OA\Schema(type: 'integer')),
            new OA\Parameter(name: 'estado', in: 'query', required: false, schema: new OA\Schema(type: 'string', enum: ['borrador', 'enviada', 'confirmada', 'recibida_parcial', 'recibida_completa', 'cancelada'])),
            new OA\Parameter(name: 'pendientes', in: 'query', required: false, schema: new OA\Schema(type: 'boolean')),
            new OA\Parameter(name: 'activas', in: 'query', required: false, schema: new OA\Schema(type: 'boolean'))
        ],
        responses: [
            new OA\Response(response: 200, description: 'Listado exitoso', content: new OA\JsonContent(properties: [new OA\Property(property: 'data', type: 'array', items: new OA\Items(ref: '#/components/schemas/OrdenCompra'))]))
        ]
    )]
    public function index(Request $request): AnonymousResourceCollection
    {
        $this->authorize('viewAny', OrdenCompra::class);

        $ordenes = $this->ordenCompraService->listar(
            filtros: $request->only(['empresa_id', 'proveedor_id', 'estado', 'pendientes', 'activas']),
            perPage: (int) $request->input('per_page', 15)
        );

        return OrdenCompraResource::collection($ordenes);
    }

    /**
     * POST /api/ordenes-compra
     * Crear una nueva orden de compra con detalles
     */
    #[OA\Post(
        path: '/api/ordenes-compra',
        summary: 'Crear orden de compra',
        description: 'Crea una nueva orden de compra con sus detalles. Genera número automáticamente',
        security: [['sanctum' => []]],
        tags: ['Órdenes de Compra'],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['empresa_id', 'proveedor_id', 'fecha_orden', 'detalles'],
                properties: [
                    new OA\Property(property: 'empresa_id', type: 'integer'),
                    new OA\Property(property: 'proveedor_id', type: 'integer'),
                    new OA\Property(property: 'fecha_orden', type: 'string', format: 'date'),
                    new OA\Property(property: 'fecha_entrega_esperada', type: 'string', format: 'date', nullable: true),
                    new OA\Property(property: 'moneda', type: 'string', enum: ['CRC', 'USD'], example: 'CRC'),
                    new OA\Property(property: 'observaciones', type: 'string', nullable: true),
                    new OA\Property(
                        property: 'detalles',
                        type: 'array',
                        items: new OA\Items(
                            properties: [
                                new OA\Property(property: 'producto_id', type: 'integer'),
                                new OA\Property(property: 'cantidad', type: 'number'),
                                new OA\Property(property: 'precio_unitario', type: 'number', format: 'decimal'),
                                new OA\Property(property: 'descuento', type: 'number', format: 'decimal', nullable: true),
                                new OA\Property(property: 'descripcion', type: 'string', nullable: true)
                            ],
                            type: 'object'
                        )
                    )
                ]
            )
        ),
        responses: [
            new OA\Response(response: 201, description: 'Orden creada', content: new OA\JsonContent(properties: [new OA\Property(property: 'data', ref: '#/components/schemas/OrdenCompra')]))
        ]
    )]
    public function store(StoreOrdenCompraRequest $request): JsonResponse
    {
        $this->authorize('create', OrdenCompra::class);

        try {
            $orden = $this->ordenCompraService->crear(
                data: $request->except('detalles'),
                detalles: $request->detalles
            );

            return (new OrdenCompraResource($orden->load(['proveedor', 'detalles.producto'])))
                ->additional(['message' => 'Orden de compra creada exitosamente'])
                ->response()
                ->setStatusCode(201);
        } catch (\Exception $e) {
            if ($e instanceof \App\Exceptions\DomainException || $e instanceof \Illuminate\Validation\ValidationException || $e instanceof \Illuminate\Auth\Access\AuthorizationException || $e instanceof \Illuminate\Auth\AuthenticationException || $e instanceof \Illuminate\Database\Eloquent\ModelNotFoundException || $e instanceof \Symfony\Component\HttpKernel\Exception\HttpExceptionInterface) {
                throw $e;
            }
            return response()->json([
                'message' => 'Error al crear orden de compra',
                'error' => config('app.debug') ? $e->getMessage() : 'Error interno del servidor',
            ], 500);
        }
    }

    /**
     * GET /api/ordenes-compra/{id}
     * Detalles completos de una orden
     */
    #[OA\Get(
        path: '/api/ordenes-compra/{ordenCompra}',
        summary: 'Obtener orden de compra',
        description: 'Detalles completos de una orden con líneas, pagos y entradas de inventario',
        security: [['sanctum' => []]],
        tags: ['Órdenes de Compra'],
        parameters: [new OA\Parameter(name: 'ordenCompra', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))],
        responses: [
            new OA\Response(response: 200, description: 'Orden encontrada'),
            new OA\Response(response: 404, description: 'No encontrada')
        ]
    )]
    public function show(int $id): OrdenCompraResource
    {
        $orden = $this->ordenCompraService->obtener($id);
        $this->authorize('view', $orden);

        return new OrdenCompraResource($orden);
    }

    /**
     * PUT /api/ordenes-compra/{id}
     * Actualizar una orden de compra
     */
    #[OA\Put(
        path: '/api/ordenes-compra/{ordenCompra}',
        summary: 'Actualizar orden de compra',
        security: [['sanctum' => []]],
        tags: ['Órdenes de Compra'],
        parameters: [new OA\Parameter(name: 'ordenCompra', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))],
        responses: [new OA\Response(response: 200, description: 'Actualizada')]
    )]
    public function update(UpdateOrdenCompraRequest $request, int $id): OrdenCompraResource
    {
        $orden = OrdenCompra::findOrFail($id);
        $this->authorize('update', $orden);

        $orden = $this->ordenCompraService->actualizar($orden, $request->validated());

        return (new OrdenCompraResource($orden))
            ->additional(['message' => 'Orden de compra actualizada exitosamente']);
    }

    /**
     * DELETE /api/ordenes-compra/{id}
     * Eliminar orden de compra (solo en borrador)
     */
    #[OA\Delete(
        path: '/api/ordenes-compra/{ordenCompra}',
        summary: 'Eliminar orden de compra',
        description: 'Soft delete. Solo permite eliminar en estado borrador',
        security: [['sanctum' => []]],
        tags: ['Órdenes de Compra'],
        parameters: [new OA\Parameter(name: 'ordenCompra', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))],
        responses: [
            new OA\Response(response: 200, description: 'Eliminada'),
            new OA\Response(response: 422, description: 'Solo se pueden eliminar en estado borrador')
        ]
    )]
    public function destroy(int $id): JsonResponse
    {
        $orden = OrdenCompra::with(['detalles'])->findOrFail($id);
        $this->authorize('delete', $orden);

        $this->ordenCompraService->eliminar($orden);

        return response()->json([
            'message' => 'Orden de compra eliminada exitosamente',
        ]);
    }

    /**
     * POST /api/ordenes-compra/{ordenCompra}/aprobar
     * Aprobar una orden de compra para habilitar recepción física.
     */
    #[OA\Post(
        path: '/api/ordenes-compra/{ordenCompra}/aprobar',
        operationId: 'aprobarOrdenCompra',
        summary: 'Aprobar orden de compra',
        description: 'Transiciona una orden en borrador/enviada/pendiente a confirmada.',
        security: [['sanctum' => []]],
        tags: ['Órdenes de Compra'],
        parameters: [new OA\Parameter(name: 'ordenCompra', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))],
        responses: [
            new OA\Response(response: 200, description: 'Orden de compra aprobada'),
            new OA\Response(response: 409, description: 'Estado inválido para aprobar'),
        ]
    )]
    public function aprobar(int $ordenCompra): OrdenCompraResource
    {
        $orden = OrdenCompra::findOrFail($ordenCompra);
        $this->authorize('update', $orden);

        $aprobada = $this->ordenCompraService->aprobar($orden);

        return (new OrdenCompraResource($aprobada))
            ->additional(['message' => 'Orden de compra aprobada exitosamente']);
    }

    /**
     * POST /api/ordenes-compra/{ordenCompra}/recibir
     * Recepción física (parcial o total) en almacén con actualización de Kardex,
     * costo promedio ponderado, Cuenta por Pagar y asiento contable en partida doble.
     */
    #[OA\Post(
        path: '/api/ordenes-compra/{ordenCompra}/recibir',
        operationId: 'recibirOrdenCompra',
        summary: 'Recibir físicamente una orden de compra (Kardex + CXP + Partida Doble)',
        security: [['sanctum' => []]],
        tags: ['Órdenes de Compra'],
        parameters: [new OA\Parameter(name: 'ordenCompra', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['almacen_id'],
                properties: [
                    new OA\Property(property: 'almacen_id', type: 'integer', example: 1),
                    new OA\Property(property: 'fecha_recepcion', type: 'string', format: 'date', nullable: true),
                    new OA\Property(property: 'documento_referencia', type: 'string', maxLength: 100, nullable: true),
                    new OA\Property(property: 'dias_credito', type: 'integer', default: 30),
                    new OA\Property(property: 'generar_cuenta_por_pagar', type: 'boolean', default: true),
                    new OA\Property(property: 'generar_asiento_contable', type: 'boolean', default: true),
                    new OA\Property(property: 'observaciones', type: 'string', nullable: true),
                ]
            )
        ),
        responses: [
            new OA\Response(response: 200, description: 'Recepción física procesada con actualización de Kardex y pasivo'),
            new OA\Response(response: 409, description: 'Estado de orden incompatible con recepción'),
            new OA\Response(response: 422, description: 'Datos o cantidades inválidas'),
        ]
    )]
    public function recibir(RecibirOrdenCompraRequest $request, int $ordenCompra): JsonResponse
    {
        $orden = OrdenCompra::findOrFail($ordenCompra);
        $this->authorize('update', $orden);

        $resultado = $this->ordenCompraService->recibir($orden, $request->validated());

        return response()->json([
            'success' => true,
            'message' => 'Recepción física de orden de compra procesada exitosamente',
            'data' => [
                'orden' => new OrdenCompraResource($resultado['orden']),
                'entrada_inventario' => $resultado['entrada_inventario'],
                'cuenta_por_pagar' => $resultado['cuenta_por_pagar'],
                'asiento_contable' => $resultado['asiento_contable'],
                'kardex_updates' => $resultado['kardex_updates'],
            ],
        ]);
    }

    /**
     * POST /api/ordenes-compra/{ordenCompra}/cancelar
     * Cancelar una orden de compra sin recepciones procesadas.
     */
    #[OA\Post(
        path: '/api/ordenes-compra/{ordenCompra}/cancelar',
        operationId: 'cancelarOrdenCompra',
        summary: 'Cancelar orden de compra',
        security: [['sanctum' => []]],
        tags: ['Órdenes de Compra'],
        parameters: [new OA\Parameter(name: 'ordenCompra', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))],
        responses: [
            new OA\Response(response: 200, description: 'Orden de compra cancelada'),
            new OA\Response(response: 409, description: 'No se puede cancelar en el estado actual'),
        ]
    )]
    public function cancelar(CancelarOrdenCompraRequest $request, int $ordenCompra): OrdenCompraResource
    {
        $orden = OrdenCompra::findOrFail($ordenCompra);
        $this->authorize('update', $orden);

        $validated = $request->validated();

        $cancelada = $this->ordenCompraService->cancelar(
            $orden,
            isset($validated['motivo']) ? (string) $validated['motivo'] : null
        );

        return (new OrdenCompraResource($cancelada))
            ->additional(['message' => 'Orden de compra cancelada exitosamente']);
    }

    /**
     * GET /api/ordenes-compra/proveedor/{proveedorId}
     */
    #[OA\Get(
        path: '/api/ordenes-compra/proveedor/{proveedorId}',
        operationId: 'ordenesCompraPorProveedor',
        summary: 'Listar órdenes de compra por proveedor',
        security: [['sanctum' => []]],
        tags: ['Órdenes de Compra'],
        parameters: [new OA\Parameter(name: 'proveedorId', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))],
        responses: [new OA\Response(response: 200, description: 'Órdenes del proveedor')]
    )]
    public function porProveedor(Request $request, int $proveedorId): AnonymousResourceCollection
    {
        $this->authorize('viewAny', OrdenCompra::class);

        $ordenes = $this->ordenCompraService->porProveedor(
            $proveedorId,
            (int) $request->input('per_page', 15)
        );

        return OrdenCompraResource::collection($ordenes);
    }

    /**
     * GET /api/ordenes-compra/pendientes/list
     */
    #[OA\Get(
        path: '/api/ordenes-compra/pendientes/list',
        operationId: 'ordenesCompraPendientes',
        summary: 'Listar órdenes de compra pendientes de recepción',
        security: [['sanctum' => []]],
        tags: ['Órdenes de Compra'],
        responses: [new OA\Response(response: 200, description: 'Órdenes pendientes')]
    )]
    public function pendientes(Request $request): AnonymousResourceCollection
    {
        $this->authorize('viewAny', OrdenCompra::class);

        $ordenes = $this->ordenCompraService->pendientes((int) $request->input('per_page', 15));

        return OrdenCompraResource::collection($ordenes);
    }

    /**
     * GET /api/inventario/kardex/{productoId}
     */
    #[OA\Get(
        path: '/api/inventario/kardex/{productoId}',
        operationId: 'obtenerKardexProducto',
        summary: 'Consultar Kardex valorizado de un producto',
        security: [['sanctum' => []]],
        tags: ['Inventario'],
        parameters: [
            new OA\Parameter(name: 'productoId', in: 'path', required: true, schema: new OA\Schema(type: 'integer')),
            new OA\Parameter(name: 'almacen_id', in: 'query', required: false, schema: new OA\Schema(type: 'integer')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Movimientos y saldo valorizado del Kardex'),
            new OA\Response(response: 404, description: 'Producto no encontrado'),
        ]
    )]
    public function kardexProducto(Request $request, int $productoId): JsonResponse
    {
        /** @var Usuario $user */
        $user = $request->user();
        $almacenId = $request->filled('almacen_id') ? (int) $request->query('almacen_id') : null;

        $kardex = $this->ordenCompraService->obtenerKardexProducto(
            (int) $user->empresa_id,
            $productoId,
            $almacenId
        );

        return response()->json([
            'success' => true,
            'data' => $kardex,
        ]);
    }
}
