<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreMensajeHaciendaRequest;
use App\Http\Requests\UpdateMensajeHaciendaRequest;
use App\Http\Resources\MensajeHaciendaResource;
use App\Models\MensajeHacienda;
use App\Services\MensajeHaciendaService;
use App\Traits\HasCacheableQueries;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use OpenApi\Attributes as OA;


#[OA\Tag(
    name: 'Mensajes Hacienda',
    description: 'Gestión de mensajes de respuesta de Hacienda (aceptación/rechazo de comprobantes)'
)]
class MensajeHaciendaController extends Controller
{
    use HasCacheableQueries;

    /** @var array<int, string> */
    protected array $cacheTags = ['mensajes-hacienda', 'hacienda', 'facturacion-electronica'];
    protected int $cacheTTL = 900;

    public function __construct(
        private readonly MensajeHaciendaService $service
    ) {}

    /**
     * Display a listing of the resource.
     */
        #[OA\Get(
        path: '/api/mensajes-hacienda',
        summary: 'Listar mensajes de hacienda',
        security: [['sanctum' => []]],
        tags: ['Mensajes Hacienda'],
        responses: [
            new OA\Response(response: 200, description: 'Listado de mensajes de hacienda'),
        ]
    )]

    public function index(Request $request): AnonymousResourceCollection
    {
        $this->authorize('viewAny', MensajeHacienda::class);

        $perPage = (int) $request->get('per_page', 20);

        $filtros = [
            'empresa_id' => auth('sanctum')->user()->empresa_id,
            ...$request->only(['estado', 'tipo_mensaje', 'comprobante_id', 'fecha_desde', 'fecha_hasta']),
        ];

        $cacheKey = $this->getCacheKey('index', [...$filtros, 'per_page' => $perPage]);

        $mensajes = $this->cacheQueryIfEnabled($cacheKey, function () use ($filtros, $perPage) {
            return $this->service->listar($filtros, $perPage);
        });

        return MensajeHaciendaResource::collection($mensajes);
    }

    /**
     * Store a newly created resource in storage.
     */
        #[OA\Post(
        path: '/api/mensajes-hacienda',
        summary: 'Crear mensaje de hacienda',
        security: [['sanctum' => []]],
        tags: ['Mensajes Hacienda'],
        responses: [
            new OA\Response(response: 201, description: 'mensaje de hacienda creado'),
            new OA\Response(response: 422, description: 'Error de validación'),
        ]
    )]

    public function store(StoreMensajeHaciendaRequest $request): JsonResponse
    {
        $this->authorize('create', MensajeHacienda::class);

        /** @var \App\Models\Usuario $user */
        $user = auth('sanctum')->user();
        $data = array_merge($request->validated(), [
            'empresa_id' => $user->empresa_id,
            'estado' => $request->validated()['estado'] ?? 'pendiente',
        ]);

        $mensaje = $this->service->crear($data);

        $this->flushCache();

        return (new MensajeHaciendaResource($mensaje))
            ->additional(['message' => 'Mensaje de Hacienda creado exitosamente'])
            ->response()
            ->setStatusCode(201);
    }

    /**
     * Display the specified resource.
     */
        #[OA\Get(
        path: '/api/mensajes-hacienda/{mensajeHacienda}',
        summary: 'Obtener mensaje de hacienda',
        security: [['sanctum' => []]],
        tags: ['Mensajes Hacienda'],
        parameters: [
            new OA\Parameter(name: 'mensajeHacienda', in: 'path', required: true, schema: new OA\Schema(type: 'integer')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'mensaje de hacienda encontrado'),
            new OA\Response(response: 404, description: 'No encontrado'),
        ]
    )]

    public function show(MensajeHacienda $mensajeHacienda): MensajeHaciendaResource
    {
        $this->authorize('view', $mensajeHacienda);

        $mensajeHacienda->load(['comprobante', 'empresa']);

        return new MensajeHaciendaResource($mensajeHacienda);
    }

    /**
     * Update the specified resource in storage.
     */
        #[OA\Put(
        path: '/api/mensajes-hacienda/{mensajeHacienda}',
        summary: 'Actualizar mensaje de hacienda',
        security: [['sanctum' => []]],
        tags: ['Mensajes Hacienda'],
        parameters: [
            new OA\Parameter(name: 'mensajeHacienda', in: 'path', required: true, schema: new OA\Schema(type: 'integer')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'mensaje de hacienda actualizado'),
            new OA\Response(response: 404, description: 'No encontrado'),
            new OA\Response(response: 422, description: 'Error de validación'),
        ]
    )]

    public function update(UpdateMensajeHaciendaRequest $request, MensajeHacienda $mensajeHacienda): MensajeHaciendaResource
    {
        $this->authorize('update', $mensajeHacienda);

        $this->service->actualizar($mensajeHacienda, $request->validated());

        $this->flushCache();

        return (new MensajeHaciendaResource($mensajeHacienda))
            ->additional(['message' => 'Mensaje de Hacienda actualizado exitosamente']);
    }

    /**
     * Remove the specified resource from storage.
     */
        #[OA\Delete(
        path: '/api/mensajes-hacienda/{mensajeHacienda}',
        summary: 'Eliminar mensaje de hacienda',
        security: [['sanctum' => []]],
        tags: ['Mensajes Hacienda'],
        parameters: [
            new OA\Parameter(name: 'mensajeHacienda', in: 'path', required: true, schema: new OA\Schema(type: 'integer')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'mensaje de hacienda eliminado'),
            new OA\Response(response: 404, description: 'No encontrado'),
        ]
    )]

    public function destroy(MensajeHacienda $mensajeHacienda): JsonResponse
    {
        $this->authorize('delete', $mensajeHacienda);

        $this->service->eliminar($mensajeHacienda);

        $this->flushCache();

        return response()->json([
            'message' => 'Mensaje de Hacienda eliminado exitosamente'
        ]);
    }}
