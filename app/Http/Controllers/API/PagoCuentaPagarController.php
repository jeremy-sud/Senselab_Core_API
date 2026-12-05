<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\Controller;
use App\Models\PagoCuentaPagar;
use App\Services\PagoCuentaPagarService;
use Illuminate\Http\Request;
use App\Traits\HasCacheableQueries;
use OpenApi\Attributes as OA;

class PagoCuentaPagarController extends Controller
{
    use HasCacheableQueries;

    /** @var array<int, string> */
    protected array $cacheTags = ['pagos_cuentas_pagar', 'cuentas_pagar', 'transacciones'];
    protected int $cacheTTL = 600;

    public function __construct(private readonly PagoCuentaPagarService $service)
    {
        $this->middleware('auth:sanctum');
    }

    /**
     * Display a listing of the resource.
     */
    #[OA\Get(
        path: '/api/pagos-cuentas-pagar',
        summary: 'Listar pagos de cuentas por pagar',
        description: 'Obtiene un listado paginado de pagos a proveedores',
        security: [['sanctum' => []]],
        tags: ['Pagos Cuentas Pagar'],
        parameters: [
            new OA\Parameter(
                name: 'per_page',
                description: 'Cantidad de registros por página',
                in: 'query',
                required: false,
                schema: new OA\Schema(type: 'integer', default: 15)
            ),
            new OA\Parameter(
                name: 'cuenta_por_pagar_id',
                description: 'Filtrar por cuenta por pagar',
                in: 'query',
                required: false,
                schema: new OA\Schema(type: 'integer')
            ),
            new OA\Parameter(
                name: 'forma_pago_id',
                description: 'Filtrar por forma de pago',
                in: 'query',
                required: false,
                schema: new OA\Schema(type: 'integer')
            ),
            new OA\Parameter(
                name: 'fecha_desde',
                description: 'Filtrar desde fecha',
                in: 'query',
                required: false,
                schema: new OA\Schema(type: 'string', format: 'date')
            ),
            new OA\Parameter(
                name: 'fecha_hasta',
                description: 'Filtrar hasta fecha',
                in: 'query',
                required: false,
                schema: new OA\Schema(type: 'string', format: 'date')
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
        $this->authorize('viewAny', PagoCuentaPagar::class);

        $cacheKey = $this->generateCacheKey('pagos_cuentas_pagar.index', $request->all());

        return $this->getCached($cacheKey, function () use ($request) {
            $filtros = $request->only(['cuenta_por_pagar_id', 'forma_pago_id', 'fecha_desde', 'fecha_hasta']);
            $pagos = $this->service->listar($filtros, (int) $request->input('per_page', 15));

            return response()->json($pagos);
        });
    }

    /**
     * Store a newly created resource in storage.
     */
    #[OA\Post(
        path: '/api/pagos-cuentas-pagar',
        summary: 'Registrar pago a proveedor',
        description: 'Registra un nuevo pago y actualiza el saldo de la cuenta',
        security: [['sanctum' => []]],
        tags: ['Pagos Cuentas Pagar'],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['cuenta_por_pagar_id', 'forma_pago_id', 'fecha_pago', 'monto_pago'],
                properties: [
                    new OA\Property(property: 'cuenta_por_pagar_id', type: 'integer', example: 1),
                    new OA\Property(property: 'forma_pago_id', type: 'integer', example: 2),
                    new OA\Property(property: 'fecha_pago', type: 'string', format: 'date', example: '2024-01-15'),
                    new OA\Property(property: 'monto_pago', type: 'number', format: 'decimal', example: 25000.00),
                    new OA\Property(property: 'numero_referencia', type: 'string', example: 'SINPE-123456'),
                    new OA\Property(property: 'moneda', type: 'string', example: 'CRC'),
                    new OA\Property(property: 'observaciones', type: 'string'),
                ]
            )
        ),
        responses: [
            new OA\Response(
                response: 201,
                description: 'Pago registrado exitosamente',
                content: new OA\JsonContent(
                    properties: [
                        new OA\Property(property: 'message', type: 'string'),
                        new OA\Property(property: 'data', type: 'object')
                    ]
                )
            )
        ]
    )]
    public function store(Request $request): \Illuminate\Http\JsonResponse
    {
        $this->authorize('create', PagoCuentaPagar::class);

        $validated = $request->validate([
            'cuenta_por_pagar_id' => 'required|exists:cuentas_por_pagar,id',
            'forma_pago_id' => 'required|exists:formas_pago,id',
            'fecha_pago' => 'required|date',
            'monto_pago' => 'required|numeric|min:0.01',
            'numero_referencia' => 'nullable|string|max:100',
            'moneda' => 'nullable|string|size:3',
            'observaciones' => 'nullable|string',
        ]);

        $pago = $this->service->crear($validated);
        $this->clearCache();

        return response()->json([
            'message' => 'Pago registrado exitosamente',
            'data' => $pago
        ], 201);
    }

    /**
     * Display the specified resource.
     */
    #[OA\Get(
        path: '/api/pagos-cuentas-pagar/{id}',
        summary: 'Obtener pago específico',
        description: 'Obtiene los detalles de un pago',
        security: [['sanctum' => []]],
        tags: ['Pagos Cuentas Pagar'],
        parameters: [
            new OA\Parameter(
                name: 'id',
                description: 'ID del pago',
                in: 'path',
                required: true,
                schema: new OA\Schema(type: 'integer')
            )
        ],
        responses: [
            new OA\Response(
                response: 200,
                description: 'Pago obtenido exitosamente'
            )
        ]
    )]
    public function show(string $id): \Illuminate\Http\JsonResponse
    {
        $pago = $this->service->obtener((int) $id);
        $this->authorize('view', $pago);

        $cacheKey = $this->generateCacheKey("pagos_cuentas_pagar.show.{$id}");

        return $this->getCached($cacheKey, function () use ($pago) {
            return response()->json(['data' => $pago]);
        });
    }

    /**
     * Update the specified resource in storage.
     */
    #[OA\Put(
        path: '/api/pagos-cuentas-pagar/{id}',
        summary: 'Actualizar pago',
        description: 'Actualiza información de un pago existente',
        security: [['sanctum' => []]],
        tags: ['Pagos Cuentas Pagar'],
        parameters: [
            new OA\Parameter(
                name: 'id',
                description: 'ID del pago',
                in: 'path',
                required: true,
                schema: new OA\Schema(type: 'integer')
            )
        ],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                properties: [
                    new OA\Property(property: 'numero_referencia', type: 'string'),
                    new OA\Property(property: 'observaciones', type: 'string')
                ]
            )
        ),
        responses: [
            new OA\Response(
                response: 200,
                description: 'Pago actualizado exitosamente'
            )
        ]
    )]
    public function update(Request $request, string $id): \Illuminate\Http\JsonResponse
    {
        $pago = $this->service->obtener((int) $id);
        $this->authorize('update', $pago);

        $validated = $request->validate([
            'numero_referencia' => 'sometimes|string|max:100',
            'observaciones' => 'nullable|string',
        ]);

        $pago = $this->service->actualizar($pago, $validated);
        $this->clearCache();

        return response()->json([
            'message' => 'Pago actualizado exitosamente',
            'data' => $pago
        ]);
    }

    /**
     * Remove the specified resource from storage.
     */
    #[OA\Delete(
        path: '/api/pagos-cuentas-pagar/{id}',
        summary: 'Anular pago',
        description: 'Anula un pago y revierte el monto',
        security: [['sanctum' => []]],
        tags: ['Pagos Cuentas Pagar'],
        parameters: [
            new OA\Parameter(
                name: 'id',
                description: 'ID del pago',
                in: 'path',
                required: true,
                schema: new OA\Schema(type: 'integer')
            )
        ],
        responses: [
            new OA\Response(
                response: 200,
                description: 'Pago anulado exitosamente'
            )
        ]
    )]
    public function destroy(string $id): \Illuminate\Http\JsonResponse
    {
        $pago = $this->service->obtener((int) $id);
        $this->authorize('delete', $pago);

        $this->service->eliminar($pago);
        $this->clearCache();

        return response()->json([
            'message' => 'Pago anulado exitosamente'
        ]);
    }

    #[OA\Get(
        path: '/api/pagos-cuentas-pagar/cuenta/{cuentaId}',
        operationId: 'pagosCuentaPagarPorCuenta',
        summary: 'Listar pagos de una cuenta por pagar',
        security: [['sanctum' => []]],
        tags: ['Pagos Cuentas por Pagar'],
        parameters: [new OA\Parameter(name: 'cuentaId', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))],
        responses: [new OA\Response(response: 200, description: 'Pagos de la cuenta por pagar')]
    )]
    public function porCuenta(Request $request, int $cuentaId): \Illuminate\Http\JsonResponse
    {
        $this->authorize('viewAny', PagoCuentaPagar::class);
        $perPage = (int) $request->input('per_page', 15);

        return response()->json($this->service->porCuenta($cuentaId, $perPage));
    }

    #[OA\Get(
        path: '/api/pagos-cuentas-pagar/forma-pago/{formaPagoId}',
        operationId: 'pagosCuentaPagarPorFormaPago',
        summary: 'Listar pagos a cuentas por pagar por forma de pago',
        security: [['sanctum' => []]],
        tags: ['Pagos Cuentas por Pagar'],
        parameters: [new OA\Parameter(name: 'formaPagoId', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))],
        responses: [new OA\Response(response: 200, description: 'Pagos filtrados por forma de pago')]
    )]
    public function porFormaPago(Request $request, int $formaPagoId): \Illuminate\Http\JsonResponse
    {
        $this->authorize('viewAny', PagoCuentaPagar::class);
        $perPage = (int) $request->input('per_page', 15);

        return response()->json($this->service->porFormaPago($formaPagoId, $perPage));
    }

    #[OA\Get(
        path: '/api/pagos-cuentas-pagar/resumen/por-fecha',
        operationId: 'pagosCuentaPagarResumenPorFecha',
        summary: 'Resumen de pagos a proveedores agrupados por fecha',
        security: [['sanctum' => []]],
        tags: ['Pagos Cuentas por Pagar'],
        parameters: [
            new OA\Parameter(name: 'fecha_inicio', in: 'query', required: false, schema: new OA\Schema(type: 'string', format: 'date')),
            new OA\Parameter(name: 'fecha_fin', in: 'query', required: false, schema: new OA\Schema(type: 'string', format: 'date')),
        ],
        responses: [new OA\Response(response: 200, description: 'Resumen agrupado por fecha')]
    )]
    public function resumenPorFecha(Request $request): \Illuminate\Http\JsonResponse
    {
        $this->authorize('viewAny', PagoCuentaPagar::class);

        return response()->json([
            'data' => $this->service->resumenPorFecha(
                $request->filled('fecha_inicio') ? (string) $request->query('fecha_inicio') : null,
                $request->filled('fecha_fin') ? (string) $request->query('fecha_fin') : null
            ),
        ]);
    }
}
