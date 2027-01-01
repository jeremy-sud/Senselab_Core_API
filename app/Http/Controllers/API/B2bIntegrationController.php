<?php

declare(strict_types=1);

namespace App\Http\Controllers\API;

use App\Http\Controllers\Controller;
use App\Http\Requests\B2bStoreVentaRequest;
use App\Http\Requests\StoreClienteRequest;
use App\Http\Requests\StoreComprobanteElectronicoRequest;
use App\Http\Requests\StorePagoRequest;
use App\Http\Resources\ClienteResource;
use App\Http\Resources\PagoResource;
use App\Http\Resources\ProductoResource;
use App\Http\Resources\VentaResource;
use App\Models\ApiKey;
use App\Services\B2bIntegrationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use OpenApi\Attributes as OA;

/**
 * Gateway B2B máquina-a-máquina autenticado con `X-API-Key` + `apikey.scope:*` (FASE 69.1).
 */
#[OA\Tag(
    name: 'Integración B2B',
    description: 'Endpoints máquina-a-máquina autenticados con X-API-Key, scopes granulares e Idempotency-Key'
)]
class B2bIntegrationController extends Controller
{
    public function __construct(
        private readonly B2bIntegrationService $service
    ) {
    }

    #[OA\Get(
        path: '/api/v5/b2b/clientes',
        operationId: 'b2bListClientes',
        summary: 'Listar clientes vía API Key B2B (scope: clients:read)',
        security: [['apiKey' => []]],
        tags: ['Integración B2B'],
        parameters: [
            new OA\Parameter(name: 'search', in: 'query', required: false, schema: new OA\Schema(type: 'string')),
            new OA\Parameter(name: 'per_page', in: 'query', required: false, schema: new OA\Schema(type: 'integer', default: 15)),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Listado paginado de clientes'),
            new OA\Response(response: 401, description: 'API Key inválida o expirada'),
            new OA\Response(response: 403, description: 'Scope insuficiente o IP no permitida'),
        ]
    )]
    public function listClientes(Request $request): JsonResponse
    {
        $apiKey = $this->resolveApiKey($request);
        $clientes = $this->service->listarClientes(
            (int) $apiKey->empresa_id,
            $request->only(['search', 'tipo_identificacion', 'activos']),
            (int) $request->input('per_page', 15)
        );

        return $this->paginatedResponse($clientes, ClienteResource::class);
    }

    #[OA\Post(
        path: '/api/v5/b2b/clientes',
        operationId: 'b2bStoreCliente',
        summary: 'Crear cliente vía API Key B2B (scope: clients:write)',
        security: [['apiKey' => []]],
        tags: ['Integración B2B'],
        parameters: [
            new OA\Parameter(name: 'Idempotency-Key', in: 'header', required: false, schema: new OA\Schema(type: 'string')),
        ],
        responses: [
            new OA\Response(response: 201, description: 'Cliente creado'),
            new OA\Response(response: 403, description: 'Scope insuficiente'),
            new OA\Response(response: 409, description: 'Conflicto de Idempotency-Key'),
            new OA\Response(response: 422, description: 'Error de validación'),
        ]
    )]
    public function storeCliente(StoreClienteRequest $request): JsonResponse
    {
        $apiKey = $this->resolveApiKey($request);
        $cliente = $this->service->crearCliente((int) $apiKey->empresa_id, $request->validated());

        return $this->createdResponse(new ClienteResource($cliente), 'Cliente creado exitosamente.');
    }

    #[OA\Get(
        path: '/api/v5/b2b/productos',
        operationId: 'b2bListProductos',
        summary: 'Listar productos vía API Key B2B (scope: products:read)',
        security: [['apiKey' => []]],
        tags: ['Integración B2B'],
        parameters: [
            new OA\Parameter(name: 'search', in: 'query', required: false, schema: new OA\Schema(type: 'string')),
            new OA\Parameter(name: 'per_page', in: 'query', required: false, schema: new OA\Schema(type: 'integer', default: 15)),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Listado paginado de productos'),
            new OA\Response(response: 401, description: 'API Key inválida'),
            new OA\Response(response: 403, description: 'Scope insuficiente'),
        ]
    )]
    public function listProductos(Request $request): JsonResponse
    {
        $apiKey = $this->resolveApiKey($request);
        $productos = $this->service->listarProductos(
            (int) $apiKey->empresa_id,
            $request->only(['search', 'categoria_id', 'marca_id', 'activos']),
            (int) $request->input('per_page', 15)
        );

        return $this->paginatedResponse($productos, ProductoResource::class);
    }

    #[OA\Get(
        path: '/api/v5/b2b/ventas',
        operationId: 'b2bListVentas',
        summary: 'Listar ventas vía API Key B2B (scope: sales:read)',
        security: [['apiKey' => []]],
        tags: ['Integración B2B'],
        parameters: [
            new OA\Parameter(name: 'per_page', in: 'query', required: false, schema: new OA\Schema(type: 'integer', default: 15)),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Listado paginado de ventas'),
            new OA\Response(response: 403, description: 'Scope insuficiente'),
        ]
    )]
    public function listVentas(Request $request): JsonResponse
    {
        $ventas = $this->service->listarVentas((int) $request->input('per_page', 15));

        return $this->paginatedResponse($ventas, VentaResource::class);
    }

    #[OA\Post(
        path: '/api/v5/b2b/ventas',
        operationId: 'b2bStoreVenta',
        summary: 'Crear venta vía API Key B2B (scope: sales:write)',
        security: [['apiKey' => []]],
        tags: ['Integración B2B'],
        parameters: [
            new OA\Parameter(name: 'Idempotency-Key', in: 'header', required: false, schema: new OA\Schema(type: 'string')),
        ],
        responses: [
            new OA\Response(response: 201, description: 'Venta creada'),
            new OA\Response(response: 403, description: 'Scope insuficiente'),
            new OA\Response(response: 409, description: 'Conflicto de Idempotency-Key'),
            new OA\Response(response: 422, description: 'Error de validación'),
        ]
    )]
    public function storeVenta(B2bStoreVentaRequest $request): JsonResponse
    {
        $apiKey = $this->resolveApiKey($request);
        $venta = $this->service->crearVenta($apiKey, $request->validated());

        return $this->createdResponse(VentaResource::make($venta)->resolve(), 'Venta registrada exitosamente.');
    }

    #[OA\Get(
        path: '/api/v5/b2b/comprobantes',
        operationId: 'b2bListComprobantes',
        summary: 'Listar comprobantes electrónicos FE vía API Key B2B (scope: invoices:read)',
        security: [['apiKey' => []]],
        tags: ['Integración B2B'],
        parameters: [
            new OA\Parameter(name: 'tipo_documento', in: 'query', required: false, schema: new OA\Schema(type: 'string')),
            new OA\Parameter(name: 'estado', in: 'query', required: false, schema: new OA\Schema(type: 'string')),
            new OA\Parameter(name: 'per_page', in: 'query', required: false, schema: new OA\Schema(type: 'integer', default: 15)),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Listado paginado de comprobantes FE'),
            new OA\Response(response: 403, description: 'Scope insuficiente'),
        ]
    )]
    public function listComprobantes(Request $request): JsonResponse
    {
        $apiKey = $this->resolveApiKey($request);
        $comprobantes = $this->service->listarComprobantes(
            (int) $apiKey->empresa_id,
            $request->only(['tipo_documento', 'estado', 'fecha_desde', 'fecha_hasta', 'clave', 'consecutivo']),
            (int) $request->input('per_page', 15)
        );

        return $this->paginatedResponse($comprobantes);
    }

    #[OA\Post(
        path: '/api/v5/b2b/comprobantes',
        operationId: 'b2bStoreComprobante',
        summary: 'Emitir comprobante electrónico FE vía API Key B2B (scope: invoices:write)',
        security: [['apiKey' => []]],
        tags: ['Integración B2B'],
        parameters: [
            new OA\Parameter(name: 'Idempotency-Key', in: 'header', required: false, schema: new OA\Schema(type: 'string')),
        ],
        responses: [
            new OA\Response(response: 201, description: 'Comprobante electrónico encolado'),
            new OA\Response(response: 403, description: 'Scope insuficiente'),
            new OA\Response(response: 409, description: 'Conflicto de Idempotency-Key'),
            new OA\Response(response: 422, description: 'Error de validación'),
        ]
    )]
    public function storeComprobante(StoreComprobanteElectronicoRequest $request): JsonResponse
    {
        $apiKey = $this->resolveApiKey($request);
        $comprobante = $this->service->crearComprobante($apiKey, $request->validated());

        return $this->createdResponse($comprobante, 'Comprobante electrónico creado y enviado a cola de procesamiento.');
    }

    #[OA\Get(
        path: '/api/v5/b2b/comprobantes/{id}/estado',
        operationId: 'b2bGetComprobanteEstado',
        summary: 'Consultar estado de comprobante electrónico FE vía API Key B2B (scope: invoices:read)',
        security: [['apiKey' => []]],
        tags: ['Integración B2B'],
        parameters: [
            new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Estado actual del comprobante'),
            new OA\Response(response: 404, description: 'Comprobante no encontrado'),
        ]
    )]
    public function getComprobanteEstado(Request $request, int $id): JsonResponse
    {
        $apiKey = $this->resolveApiKey($request);
        $estado = $this->service->obtenerEstadoComprobante((int) $apiKey->empresa_id, $id);

        if ($estado === null) {
            return $this->errorResponse('Comprobante electrónico no encontrado.', 404);
        }

        return $this->successResponse($estado);
    }

    #[OA\Post(
        path: '/api/v5/b2b/pagos',
        operationId: 'b2bStorePago',
        summary: 'Registrar pago vía API Key B2B (scope: payments:write)',
        security: [['apiKey' => []]],
        tags: ['Integración B2B'],
        parameters: [
            new OA\Parameter(name: 'Idempotency-Key', in: 'header', required: false, schema: new OA\Schema(type: 'string')),
        ],
        responses: [
            new OA\Response(response: 201, description: 'Pago registrado'),
            new OA\Response(response: 403, description: 'Scope insuficiente'),
            new OA\Response(response: 409, description: 'Conflicto de Idempotency-Key'),
            new OA\Response(response: 422, description: 'Error de validación'),
        ]
    )]
    public function storePago(StorePagoRequest $request): JsonResponse
    {
        $apiKey = $this->resolveApiKey($request);
        $pago = $this->service->crearPago((int) $apiKey->empresa_id, $request->validated());

        return $this->createdResponse(new PagoResource($pago), 'Pago registrado exitosamente.');
    }

    private function resolveApiKey(Request $request): ApiKey
    {
        /** @var ApiKey $apiKey */
        $apiKey = $request->attributes->get('api_key');

        return $apiKey;
    }
}
