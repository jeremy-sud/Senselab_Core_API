<?php

declare(strict_types=1);

namespace App\Http\Controllers\API;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreEmpresaRequest;
use App\Http\Requests\UpdateEmpresaRequest;
use App\Http\Resources\EmpresaResource;
use App\Models\Empresa;
use App\Services\EmpresaService;
use App\Traits\HasCacheableQueries;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use OpenApi\Attributes as OA;

class EmpresaController extends Controller
{
    use HasCacheableQueries;

    /** @var array<int, string> */
    protected array $cacheTags = ['empresas', 'tenants'];
    protected int $cacheTTL = 3600; // 1 hora

    public function __construct(
        private readonly EmpresaService $empresaService
    ) {
    }
    /**
     * Display a listing of the resource.
     *
     * @param Request $request
     * @return AnonymousResourceCollection
     */
    #[OA\Get(
        path: '/api/empresas',
        summary: 'Listar empresas',
        description: 'Obtiene el listado paginado de empresas (tenants) con búsqueda opcional',
        security: [['sanctum' => []]],
        tags: ['Empresas'],
        parameters: [
            new OA\Parameter(
                name: 'per_page',
                description: 'Cantidad de registros por página',
                in: 'query',
                required: false,
                schema: new OA\Schema(type: 'integer', default: 15, example: 15)
            ),
            new OA\Parameter(
                name: 'search',
                description: 'Búsqueda por nombre, razón social, identificación o email',
                in: 'query',
                required: false,
                schema: new OA\Schema(type: 'string', example: 'Sistemas')
            ),
            new OA\Parameter(
                name: 'activos',
                description: 'Filtrar solo empresas activas',
                in: 'query',
                required: false,
                schema: new OA\Schema(type: 'boolean', example: true)
            )
        ],
        responses: [
            new OA\Response(
                response: 200,
                description: 'Listado de empresas obtenido exitosamente',
                content: new OA\JsonContent(
                    properties: [
                        new OA\Property(
                            property: 'data',
                            type: 'array',
                            items: new OA\Items(ref: '#/components/schemas/Empresa')
                        ),
                        new OA\Property(
                            property: 'meta',
                            properties: [
                                new OA\Property(property: 'current_page', type: 'integer'),
                                new OA\Property(property: 'total', type: 'integer')
                            ],
                            type: 'object'
                        )
                    ]
                )
            ),
            new OA\Response(response: 500, description: 'Error del servidor')
        ]
    )]
    public function index(Request $request): AnonymousResourceCollection
    {
        $this->authorize('viewAny', Empresa::class);

        $user = $request->user();
        $isSuperAdmin = $user !== null && $user->hasRole('Super Administrador');
        $userEmpresaId = $user !== null ? (int) $user->empresa_id : 0;

        $cacheParams = array_merge($request->only(['search', 'activos', 'page', 'per_page']), [
            '_scope' => $isSuperAdmin ? 'global' : ('tenant_' . $userEmpresaId),
        ]);
        $cacheKey = $this->generateCacheKey('empresas.index', $cacheParams);

        return $this->getCached($cacheKey, function () use ($request, $isSuperAdmin, $userEmpresaId) {
            $perPage = (int) $request->input('per_page', 15);

            $query = Empresa::query();

            // FASE 50 (SEC-10): aislar listado a la empresa del usuario salvo Super Administrador
            if (!$isSuperAdmin) {
                $query->where('id', $userEmpresaId);
            }

            if ($request->filled('search')) {
                $search = (string) $request->input('search');
                $query->where(function ($q) use ($search) {
                    $q->where('nombre', 'like', "%{$search}%")
                      ->orWhere('nombre_comercial', 'like', "%{$search}%")
                      ->orWhere('razon_social', 'like', "%{$search}%")
                      ->orWhere('num_identificacion_dgt', 'like', "%{$search}%");
                });
            }

            if ($request->filled('activos')) {
                $query->where('activo', filter_var($request->input('activos'), FILTER_VALIDATE_BOOL));
            }

            $empresas = $query->orderBy('nombre_comercial')->paginate($perPage);

            return EmpresaResource::collection($empresas);
        });
    }

    /**
     * Store a newly created resource in storage.
     *
     * @param StoreEmpresaRequest $request
     * @return \Illuminate\Http\JsonResponse
     */
    #[OA\Post(
        path: '/api/empresas',
        summary: 'Crear empresa',
        description: 'Registra una nueva empresa (tenant) en el sistema multi-tenant',
        security: [['sanctum' => []]],
        tags: ['Empresas'],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['nombre', 'num_identificacion_dgt', 'regimen_tributario_id'],
                properties: [
                    new OA\Property(property: 'nombre', type: 'string', example: 'Senselab'),
                    new OA\Property(property: 'razon_social', type: 'string', nullable: true, example: 'Senselab Sociedad Anónima'),
                    new OA\Property(property: 'num_identificacion_dgt', type: 'string', example: '3-101-123456'),
                    new OA\Property(property: 'regimen_tributario_id', type: 'integer', example: 1),
                    new OA\Property(property: 'telefono', type: 'string', nullable: true, example: '2222-3333'),
                    new OA\Property(property: 'email', type: 'string', format: 'email', nullable: true, example: 'info@senselab.com'),
                    new OA\Property(property: 'direccion', type: 'string', nullable: true, example: 'San José, Escazú'),
                    new OA\Property(property: 'activo', type: 'boolean', example: true)
                ]
            )
        ),
        responses: [
            new OA\Response(
                response: 201,
                description: 'Empresa creada exitosamente',
                content: new OA\JsonContent(
                    properties: [
                        new OA\Property(property: 'data', ref: '#/components/schemas/Empresa'),
                        new OA\Property(property: 'message', type: 'string', example: 'Empresa creada exitosamente')
                    ]
                )
            ),
            new OA\Response(response: 422, description: 'Errores de validación'),
            new OA\Response(response: 500, description: 'Error del servidor')
        ]
    )]
    public function store(StoreEmpresaRequest $request): JsonResponse
    {
        $this->authorize('create', Empresa::class);

        try {
            $empresa = $this->empresaService->crear($request->validated());
            $this->clearCache();

            return (new EmpresaResource($empresa))
                ->additional(['message' => 'Empresa creada exitosamente'])
                ->response()
                ->setStatusCode(201);

        } catch (\Exception $e) {
            if ($e instanceof \App\Exceptions\DomainException || $e instanceof \Illuminate\Validation\ValidationException || $e instanceof \Illuminate\Auth\Access\AuthorizationException || $e instanceof \Illuminate\Auth\AuthenticationException || $e instanceof \Illuminate\Database\Eloquent\ModelNotFoundException || $e instanceof \Symfony\Component\HttpKernel\Exception\HttpExceptionInterface) {
                throw $e;
            }
            return response()->json([
                'message' => 'Error al crear empresa',
                'error' => config('app.debug') ? $e->getMessage() : 'Error interno del servidor'
            ], 500);
        }
    }

    /**
     * Display the specified resource.
     *
     * @param string $id
     * @return EmpresaResource
     */
    #[OA\Get(
        path: '/api/empresas/{empresa}',
        summary: 'Obtener empresa',
        description: 'Obtiene los detalles de una empresa incluyendo sucursales, usuarios y configuraciones',
        security: [['sanctum' => []]],
        tags: ['Empresas'],
        parameters: [
            new OA\Parameter(
                name: 'empresa',
                description: 'ID de la empresa',
                in: 'path',
                required: true,
                schema: new OA\Schema(type: 'integer', example: 1)
            )
        ],
        responses: [
            new OA\Response(
                response: 200,
                description: 'Empresa obtenida exitosamente',
                content: new OA\JsonContent(
                    properties: [
                        new OA\Property(property: 'data', ref: '#/components/schemas/Empresa')
                    ]
                )
            ),
            new OA\Response(response: 404, description: 'Empresa no encontrada'),
            new OA\Response(response: 500, description: 'Error del servidor')
        ]
    )]
    public function show(string $id): EmpresaResource
    {
        $empresa = Empresa::findOrFail($id);
        $this->authorize('view', $empresa);

        $cacheKey = $this->generateCacheKey("empresas.show.{$id}");

        return $this->getCached($cacheKey, function () use ($empresa) {
            return new EmpresaResource($empresa);
        });
    }

    /**
     * Update the specified resource in storage.
     *
     * @param UpdateEmpresaRequest $request
     * @param string $id
     * @return EmpresaResource
     */
    #[OA\Put(
        path: '/api/empresas/{empresa}',
        summary: 'Actualizar empresa',
        description: 'Actualiza la información de una empresa existente',
        security: [['sanctum' => []]],
        tags: ['Empresas'],
        parameters: [
            new OA\Parameter(
                name: 'empresa',
                description: 'ID de la empresa',
                in: 'path',
                required: true,
                schema: new OA\Schema(type: 'integer', example: 1)
            )
        ],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                properties: [
                    new OA\Property(property: 'nombre', type: 'string', example: 'Senselab'),
                    new OA\Property(property: 'razon_social', type: 'string', nullable: true),
                    new OA\Property(property: 'telefono', type: 'string', nullable: true),
                    new OA\Property(property: 'email', type: 'string', format: 'email', nullable: true),
                    new OA\Property(property: 'activo', type: 'boolean')
                ]
            )
        ),
        responses: [
            new OA\Response(
                response: 200,
                description: 'Empresa actualizada exitosamente',
                content: new OA\JsonContent(
                    properties: [
                        new OA\Property(property: 'data', ref: '#/components/schemas/Empresa'),
                        new OA\Property(property: 'message', type: 'string', example: 'Empresa actualizada exitosamente')
                    ]
                )
            ),
            new OA\Response(response: 404, description: 'Empresa no encontrada'),
            new OA\Response(response: 422, description: 'Errores de validación'),
            new OA\Response(response: 500, description: 'Error del servidor')
        ]
    )]
    public function update(UpdateEmpresaRequest $request, string $id): EmpresaResource
    {
        $empresa = Empresa::findOrFail($id);
        $this->authorize('update', $empresa);

        $empresaActualizada = $this->empresaService->actualizar($empresa, $request->validated());
        $this->clearCache();

        return (new EmpresaResource($empresaActualizada))
            ->additional(['message' => 'Empresa actualizada exitosamente']);
    }

    /**
     * Remove the specified resource from storage.
     *
     * @param string $id
     * @return \Illuminate\Http\JsonResponse
     */
    #[OA\Delete(
        path: '/api/empresas/{empresa}',
        summary: 'Eliminar empresa',
        description: 'Realiza soft delete de una empresa (marca como inactiva y eliminada)',
        security: [['sanctum' => []]],
        tags: ['Empresas'],
        parameters: [
            new OA\Parameter(
                name: 'empresa',
                description: 'ID de la empresa',
                in: 'path',
                required: true,
                schema: new OA\Schema(type: 'integer', example: 1)
            )
        ],
        responses: [
            new OA\Response(
                response: 200,
                description: 'Empresa eliminada exitosamente',
                content: new OA\JsonContent(
                    properties: [
                        new OA\Property(property: 'message', type: 'string', example: 'Empresa eliminada exitosamente')
                    ]
                )
            ),
            new OA\Response(response: 404, description: 'Empresa no encontrada'),
            new OA\Response(response: 500, description: 'Error del servidor')
        ]
    )]
    public function destroy(string $id): \Illuminate\Http\JsonResponse
    {
        $empresa = Empresa::findOrFail($id);
        $this->authorize('delete', $empresa);

        try {
            $this->empresaService->eliminar($empresa);

            $this->clearCache();

            return response()->json([
                'message' => 'Empresa eliminada exitosamente'
            ], 200);
        } catch (\Exception $e) {
            if ($e instanceof \App\Exceptions\DomainException || $e instanceof \Illuminate\Validation\ValidationException || $e instanceof \Illuminate\Auth\Access\AuthorizationException || $e instanceof \Illuminate\Auth\AuthenticationException || $e instanceof \Illuminate\Database\Eloquent\ModelNotFoundException || $e instanceof \Symfony\Component\HttpKernel\Exception\HttpExceptionInterface) {
                throw $e;
            }
            return response()->json([
                'message' => 'Error al eliminar empresa',
                'error' => config('app.debug') ? $e->getMessage() : 'Error interno del servidor'
            ], 500);
        }
    }
}
