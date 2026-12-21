<?php

declare(strict_types=1);

namespace App\Http\Controllers\API;

use App\DTOs\API\RutaCreateDTO;
use App\DTOs\API\RutaUpdateDTO;
use App\Http\Controllers\Controller;
use App\Http\Requests\AuditarTarifaRutaAresepRequest;
use App\Http\Requests\EstimarCombustibleRutaRequest;
use App\Http\Requests\StoreRutaRequest;
use App\Http\Requests\UpdateRutaRequest;
use App\Http\Resources\RutaResource;
use App\Models\Ruta;
use App\Services\AresepTransportService;
use App\Services\RutaService;
use App\Traits\HasCacheableQueries;
use App\Traits\HasEmpresaContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use OpenApi\Attributes as OA;

/**
 * Controlador API para Rutas de Transporte
 *
 * Gestiona las rutas de transporte definiendo trayectos (origen-destino).
 * Incluye distancia, duración estimada y tarifa base.
 *
 * @package App\Http\Controllers\API
 * @author Senselab - Jeremy Arias Solano
 */
class RutaController extends Controller
{
    use HasCacheableQueries;
    use HasEmpresaContext;
    /** @var array<string> */
    /** @var array<int, string> */
    protected array $cacheTags = ['rutas', 'transporte'];
    protected int $cacheTTL = 1800; // 30 min - rutas cambian ocasionalmente

    public function __construct(
        private readonly RutaService $service,
        private readonly ?AresepTransportService $aresepService = null
    ) {
    }
    /**
     * Listar todas las rutas de la empresa autenticada
     *
     * @param Request $request
     * @return AnonymousResourceCollection
     */
    #[OA\Get(
        path: "/api/rutas",
        summary: "Listar rutas",
        description: "Obtiene la lista paginada de rutas de transporte. Permite filtrar por origen, destino y estado activo.",
        security: [["sanctum" => []]],
        tags: ["Transporte"],
        parameters: [
            new OA\Parameter(
                name: "origen",
                in: "query",
                description: "Filtrar por ciudad de origen",
                required: false,
                schema: new OA\Schema(type: "string", example: "San José")
            ),
            new OA\Parameter(
                name: "destino",
                in: "query",
                description: "Filtrar por ciudad de destino",
                required: false,
                schema: new OA\Schema(type: "string", example: "Limón")
            ),
            new OA\Parameter(
                name: "activo",
                in: "query",
                description: "Filtrar por estado activo",
                required: false,
                schema: new OA\Schema(type: "integer", enum: [0, 1], example: 1)
            )
        ],
        responses: [
            new OA\Response(
                response: 200,
                description: "Lista de rutas obtenida exitosamente",
                content: new OA\JsonContent(
                    properties: [
                        new OA\Property(property: "data", type: "array", items: new OA\Items(type: "object"))
                    ]
                )
            ),
            new OA\Response(response: 401, description: "No autenticado")
        ]
    )]
    public function index(Request $request): AnonymousResourceCollection
    {
        $this->authorize('viewAny', Ruta::class);

        $filtros = array_filter([
            'empresa_id' => $this->resolveEmpresaOrFail(),
            'origen' => $request->get('origen'),
            'destino' => $request->get('destino'),
            'activo' => $request->get('activo'),
        ], fn ($v) => $v !== null);

        $cacheKey = $this->getCacheKey('index', $filtros);

        $rutas = $this->cacheQueryIfEnabled($cacheKey, fn () => $this->service->listar($filtros));

        return RutaResource::collection($rutas);
    }

    /**
     * Crear una nueva ruta
     *
     * @param StoreRutaRequest $request
     * @return JsonResponse
     */
    #[OA\Post(
        path: "/api/rutas",
        summary: "Crear ruta",
        description: "Registra una nueva ruta de transporte con origen, destino, distancia, duración y tarifa base.",
        security: [["sanctum" => []]],
        tags: ["Transporte"],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ["nombre", "origen", "destino", "distancia_km", "duracion_estimada", "tarifa_base"],
                properties: [
                    new OA\Property(property: "nombre", type: "string", maxLength: 150, example: "San José - Limón"),
                    new OA\Property(property: "origen", type: "string", maxLength: 100, example: "San José"),
                    new OA\Property(property: "destino", type: "string", maxLength: 100, example: "Limón"),
                    new OA\Property(property: "distancia_km", type: "number", format: "decimal", example: 165.50),
                    new OA\Property(property: "duracion_estimada", type: "integer", example: 180, description: "Duración en minutos"),
                    new OA\Property(property: "tarifa_base", type: "number", format: "decimal", example: 5500.00),
                    new OA\Property(property: "observaciones", type: "string", nullable: true, example: "Ruta turística principal"),
                    new OA\Property(property: "activo", type: "integer", enum: [0, 1], example: 1, description: "Opcional, por defecto 1")
                ]
            )
        ),
        responses: [
            new OA\Response(response: 201, description: "Ruta creada exitosamente"),
            new OA\Response(response: 422, description: "Datos de validación incorrectos"),
            new OA\Response(response: 401, description: "No autenticado")
        ]
    )]
    public function store(StoreRutaRequest $request): JsonResponse
    {
        $this->authorize('create', Ruta::class);

        $dto = RutaCreateDTO::fromRequest($request);
        $data = array_merge($dto->toArray(), [
            'empresa_id' => $this->resolveEmpresaOrFail(),
        ]);

        $ruta = $this->service->crear($data);

        $this->flushCache();

        return (new RutaResource($ruta))
            ->response()
            ->setStatusCode(201);
    }

    /**
     * Mostrar una ruta específica
     *
     * @param int $id
     * @param Request $request
     * @return RutaResource
     */
    #[OA\Get(
        path: '/api/rutas/{ruta}',
        summary: "Obtener ruta",
        description: "Obtiene el detalle de una ruta con sus horarios asociados.",
        security: [["sanctum" => []]],
        tags: ["Transporte"],
        parameters: [
            new OA\Parameter(
                name: 'ruta',
                in: "path",
                description: "ID de la ruta",
                required: true,
                schema: new OA\Schema(type: "integer", example: 1)
            )
        ],
        responses: [
            new OA\Response(response: 200, description: "Ruta obtenida exitosamente"),
            new OA\Response(response: 404, description: "Ruta no encontrada"),
            new OA\Response(response: 401, description: "No autenticado")
        ]
    )]
    public function show(int $id, Request $request): RutaResource
    {
        $ruta = $this->service->obtenerPorEmpresa($id, $this->resolveEmpresaOrFail());

        $this->authorize('view', $ruta);

        return new RutaResource($ruta);
    }

    /**
     * Actualizar una ruta
     *
     * @param UpdateRutaRequest $request
     * @param int $id
     * @return RutaResource
     */
    #[OA\Put(
        path: '/api/rutas/{ruta}',
        summary: "Actualizar ruta",
        description: "Actualiza una ruta de transporte existente.",
        security: [["sanctum" => []]],
        tags: ["Transporte"],
        parameters: [
            new OA\Parameter(
                name: 'ruta',
                in: "path",
                description: "ID de la ruta",
                required: true,
                schema: new OA\Schema(type: "integer", example: 1)
            )
        ],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                properties: [
                    new OA\Property(property: "nombre", type: "string", maxLength: 150, example: "San José - Limón"),
                    new OA\Property(property: "origen", type: "string", maxLength: 100, example: "San José"),
                    new OA\Property(property: "destino", type: "string", maxLength: 100, example: "Limón"),
                    new OA\Property(property: "distancia_km", type: "number", format: "decimal", example: 165.50),
                    new OA\Property(property: "duracion_estimada", type: "integer", example: 180),
                    new OA\Property(property: "tarifa_base", type: "number", format: "decimal", example: 5500.00),
                    new OA\Property(property: "observaciones", type: "string", nullable: true, example: "Ruta turística principal"),
                    new OA\Property(property: "activo", type: "integer", enum: [0, 1], example: 1)
                ]
            )
        ),
        responses: [
            new OA\Response(response: 200, description: "Ruta actualizada exitosamente"),
            new OA\Response(response: 404, description: "Ruta no encontrada"),
            new OA\Response(response: 422, description: "Datos de validación incorrectos"),
            new OA\Response(response: 401, description: "No autenticado")
        ]
    )]
    public function update(UpdateRutaRequest $request, int $id): RutaResource
    {
        $ruta = $this->service->obtenerPorEmpresa($id, $this->resolveEmpresaOrFail());

        $this->authorize('update', $ruta);

        $ruta = $this->service->actualizar($ruta, RutaUpdateDTO::fromRequest($request)->toArray());

        $this->flushCache();

        return new RutaResource($ruta);
    }

    /**
     * Eliminar (soft delete) una ruta
     *
     * @param int $id
     * @param Request $request
     * @return JsonResponse
     */
    #[OA\Delete(
        path: '/api/rutas/{ruta}',
        summary: "Eliminar ruta",
        description: "Elimina lógicamente una ruta. No permite eliminar rutas con horarios activos (no finalizados).",
        security: [["sanctum" => []]],
        tags: ["Transporte"],
        parameters: [
            new OA\Parameter(
                name: 'ruta',
                in: "path",
                description: "ID de la ruta",
                required: true,
                schema: new OA\Schema(type: "integer", example: 1)
            )
        ],
        responses: [
            new OA\Response(
                response: 200,
                description: "Ruta eliminada exitosamente",
                content: new OA\JsonContent(
                    properties: [
                        new OA\Property(property: "message", type: "string", example: "Ruta eliminada exitosamente")
                    ]
                )
            ),
            new OA\Response(response: 404, description: "Ruta no encontrada"),
            new OA\Response(response: 422, description: "No se puede eliminar una ruta con horarios activos"),
            new OA\Response(response: 401, description: "No autenticado")
        ]
    )]
    public function destroy(int $id, Request $request): JsonResponse
    {
        $ruta = $this->service->obtenerPorEmpresa($id, $this->resolveEmpresaOrFail());

        $this->authorize('delete', $ruta);

        $this->service->eliminar($ruta);

        $this->flushCache();

        return $this->deletedResponse('Ruta eliminada exitosamente');
    }

    /**
     * Listar rutas activas para selección
     *
     * @param Request $request
     * @return JsonResponse
     */
    #[OA\Get(
        path: '/api/rutas/activas/list',
        summary: "Listar rutas activas",
        description: "Obtiene lista simplificada de rutas activas para uso en selectores.",
        security: [["sanctum" => []]],
        tags: ["Transporte"],
        responses: [
            new OA\Response(
                response: 200,
                description: "Lista de rutas activas obtenida exitosamente",
                content: new OA\JsonContent(
                    type: "array",
                    items: new OA\Items(
                        properties: [
                            new OA\Property(property: "id", type: "integer", example: 1),
                            new OA\Property(property: "nombre", type: "string", example: "San José - Limón"),
                            new OA\Property(property: "origen", type: "string", example: "San José"),
                            new OA\Property(property: "destino", type: "string", example: "Limón"),
                            new OA\Property(property: "tarifa_base", type: "number", format: "decimal", example: 5500.00),
                            new OA\Property(property: "duracion_estimada", type: "integer", example: 180)
                        ],
                        type: "object"
                    )
                )
            ),
            new OA\Response(response: 401, description: "No autenticado")
        ]
    )]
    public function activas(Request $request): JsonResponse
    {
        $empresaId = $this->resolveEmpresaOrFail();

        $cacheKey = $this->getCacheKey('activas', ['empresa_id' => $empresaId]);

        return $this->cacheQueryIfEnabled($cacheKey, function () use ($empresaId) {
            return response()->json($this->service->activas($empresaId));
        });
    }

    /**
     * Calcular tarifa estimada con parámetros adicionales
     *
     * @param int $id
     * @param Request $request
     * @return JsonResponse
     */
    #[OA\Post(
        path: '/api/rutas/calcular-tarifa',
        summary: "Calcular tarifa",
        description: "Calcula la tarifa total para una ruta considerando cantidad de pasajeros y descuentos opcionales.",
        security: [["sanctum" => []]],
        tags: ["Transporte"],
        parameters: [
            new OA\Parameter(
                name: "id",
                in: "path",
                description: "ID de la ruta",
                required: true,
                schema: new OA\Schema(type: "integer", example: 1)
            )
        ],
        requestBody: new OA\RequestBody(
            required: false,
            content: new OA\JsonContent(
                properties: [
                    new OA\Property(property: "cantidad_pasajeros", type: "integer", example: 2, description: "Opcional, por defecto 1"),
                    new OA\Property(property: "descuento_porcentaje", type: "number", format: "decimal", example: 10.00, description: "Opcional, por defecto 0")
                ]
            )
        ),
        responses: [
            new OA\Response(
                response: 200,
                description: "Tarifa calculada exitosamente",
                content: new OA\JsonContent(
                    properties: [
                        new OA\Property(
                            property: "ruta",
                            properties: [
                                new OA\Property(property: "id", type: "integer", example: 1),
                                new OA\Property(property: "nombre", type: "string", example: "San José - Limón"),
                                new OA\Property(property: "origen", type: "string", example: "San José"),
                                new OA\Property(property: "destino", type: "string", example: "Limón")
                            ],
                            type: "object"
                        ),
                        new OA\Property(
                            property: "calculo",
                            properties: [
                                new OA\Property(property: "tarifa_base_unitaria", type: "string", example: "5500.00"),
                                new OA\Property(property: "cantidad_pasajeros", type: "integer", example: 2),
                                new OA\Property(property: "subtotal", type: "string", example: "11000.00"),
                                new OA\Property(property: "descuento_porcentaje", type: "number", example: 10),
                                new OA\Property(property: "monto_descuento", type: "string", example: "1100.00"),
                                new OA\Property(property: "tarifa_final", type: "string", example: "9900.00")
                            ],
                            type: "object"
                        )
                    ]
                )
            ),
            new OA\Response(response: 404, description: "Ruta no encontrada"),
            new OA\Response(response: 401, description: "No autenticado")
        ]
    )]
    public function calcularTarifa(int $id, Request $request): JsonResponse
    {
        $ruta = $this->service->obtenerPorEmpresa($id, $this->resolveEmpresaOrFail());

        $calculo = $this->service->calcularTarifa(
            $ruta,
            (int) $request->input('cantidad_pasajeros', 1),
            (float) $request->input('descuento_porcentaje', 0)
        );

        return response()->json([
            'ruta' => [
                'id' => $ruta->id,
                'nombre' => $ruta->nombre,
                'origen' => $ruta->origen,
                'destino' => $ruta->destino,
            ],
            'calculo' => $calculo,
        ]);
    }

    /**
     * Obtener estadísticas de una ruta
     *
     * @param int $id
     * @param Request $request
     * @return JsonResponse
     */
    #[OA\Get(
        path: "/api/rutas/{id}/estadisticas",
        summary: "Estadísticas de ruta",
        description: "Obtiene estadísticas de viajes de una ruta: total, finalizados, en curso y programados.",
        security: [["sanctum" => []]],
        tags: ["Transporte"],
        parameters: [
            new OA\Parameter(
                name: "id",
                in: "path",
                description: "ID de la ruta",
                required: true,
                schema: new OA\Schema(type: "integer", example: 1)
            )
        ],
        responses: [
            new OA\Response(
                response: 200,
                description: "Estadísticas obtenidas exitosamente",
                content: new OA\JsonContent(
                    properties: [
                        new OA\Property(
                            property: "ruta",
                            properties: [
                                new OA\Property(property: "id", type: "integer", example: 1),
                                new OA\Property(property: "nombre", type: "string", example: "San José - Limón"),
                                new OA\Property(property: "origen", type: "string", example: "San José"),
                                new OA\Property(property: "destino", type: "string", example: "Limón"),
                                new OA\Property(property: "distancia_km", type: "number", format: "decimal", example: 165.50)
                            ],
                            type: "object"
                        ),
                        new OA\Property(
                            property: "estadisticas",
                            properties: [
                                new OA\Property(property: "total_viajes", type: "integer", example: 156),
                                new OA\Property(property: "finalizados", type: "integer", example: 142),
                                new OA\Property(property: "en_curso", type: "integer", example: 2),
                                new OA\Property(property: "programados", type: "integer", example: 12)
                            ],
                            type: "object"
                        )
                    ]
                )
            ),
            new OA\Response(response: 404, description: "Ruta no encontrada"),
            new OA\Response(response: 401, description: "No autenticado")
        ]
    )]
    public function estadisticas(int $id, Request $request): JsonResponse
    {
        $ruta = $this->service->obtenerPorEmpresa($id, $this->resolveEmpresaOrFail());

        return response()->json([
            'ruta' => [
                'id' => $ruta->id,
                'nombre' => $ruta->nombre,
                'origen' => $ruta->origen,
                'destino' => $ruta->destino,
                'distancia_km' => $ruta->distancia_km,
            ],
            'estadisticas' => $this->service->estadisticas($ruta),
        ]);
    }

    #[OA\Get(
        path: '/api/rutas/{id}/estimar-combustible',
        summary: 'Estimar costo de combustible de la ruta usando RECOPE',
        description: 'Calcula litros y costo estimado en CRC (ida e ida/vuelta) con base en distancia_km de la ruta, rendimiento km/L y el precio oficial vigente de RECOPE.',
        security: [['sanctum' => []]],
        tags: ['Transporte'],
        parameters: [
            new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer', example: 1)),
            new OA\Parameter(name: 'rendimiento_km_litro', in: 'query', required: false, schema: new OA\Schema(type: 'number', format: 'float', default: 3.5, example: 3.5)),
            new OA\Parameter(name: 'tipo_combustible', in: 'query', required: false, schema: new OA\Schema(type: 'string', enum: ['diesel', 'super', 'regular'], default: 'diesel')),
            new OA\Parameter(name: 'refresh', in: 'query', required: false, schema: new OA\Schema(type: 'boolean', example: false)),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Estimación de combustible calculada'),
            new OA\Response(response: 404, description: 'Ruta o combustible no encontrado'),
            new OA\Response(response: 422, description: 'Ruta sin distancia_km o parámetros inválidos'),
        ]
    )]
    public function estimarCombustible(EstimarCombustibleRutaRequest $request, int $id): JsonResponse
    {
        $ruta = $this->service->obtenerPorEmpresa($id, $this->resolveEmpresaOrFail());
        $this->authorize('view', $ruta);

        $validated = $request->validated();
        $result = $this->service->estimarCostoCombustible(
            $ruta,
            (float) ($validated['rendimiento_km_litro'] ?? 3.5),
            (string) ($validated['tipo_combustible'] ?? 'diesel'),
            $request->boolean('refresh')
        );

        return response()->json([
            'success' => (bool) ($result['found'] ?? false),
            ...$result,
        ], (int) ($result['status'] ?? 200));
    }

    #[OA\Get(
        path: '/api/rutas/{id}/auditar-tarifa-aresep',
        summary: 'Auditar tarifa de ruta contra pliego oficial ARESEP',
        description: 'Compara la tarifa_base configurada en la ruta del ERP frente a la tarifa máxima oficial autorizada por ARESEP (PliegoTarifario.svc) con precisión bcmath.',
        security: [['sanctum' => []]],
        tags: ['Transporte'],
        parameters: [
            new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer', example: 1)),
            new OA\Parameter(name: 'codigo_ruta_aresep', in: 'query', required: false, description: 'Código o nombre exacto de ruta ARESEP para acotar la búsqueda', schema: new OA\Schema(type: 'string', example: '400')),
            new OA\Parameter(name: 'refresh', in: 'query', required: false, schema: new OA\Schema(type: 'boolean', example: false)),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Auditoría regulatoria completada'),
            new OA\Response(response: 404, description: 'Ruta o tarifa oficial ARESEP no encontrada'),
            new OA\Response(response: 503, description: 'Servicio ARESEP no disponible'),
        ]
    )]
    public function auditarTarifaAresep(AuditarTarifaRutaAresepRequest $request, int $id): JsonResponse
    {
        $ruta = $this->service->obtenerPorEmpresa($id, $this->resolveEmpresaOrFail());
        $this->authorize('view', $ruta);

        $validated = $request->validated();
        $aresep = $this->aresepService ?? app(AresepTransportService::class);
        $result = $aresep->auditarTarifaRuta(
            $ruta,
            isset($validated['codigo_ruta_aresep']) ? (string) $validated['codigo_ruta_aresep'] : null,
            $request->boolean('refresh')
        );

        return response()->json([
            'success' => (bool) ($result['found'] ?? false),
            ...$result,
        ], (int) ($result['status'] ?? 200));
    }
}
