<?php

declare(strict_types=1);

namespace App\Http\Controllers\API;

use App\Http\Controllers\Controller;
use App\Http\Requests\StorePermisoRequest;
use App\Http\Requests\UpdatePermisoRequest;
use App\Http\Resources\PermisoResource;
use App\Models\Permiso;
use App\Services\PermisoService;
use App\Traits\HasCacheableQueries;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use OpenApi\Attributes as OA;

/**
 * Controlador API para gestión de permisos (RBAC)
 *
 * Los permisos definen acciones específicas en el sistema.
 * Nota: Tabla global sin empresa_id según api_db.sql
 *
 * @package App\Http\Controllers\API
 * @author Senselab
 */
class PermisoController extends Controller
{
    use HasCacheableQueries;

    /** @var array<int, string> */
    protected array $cacheTags = ['permisos', 'rbac'];
    protected int $cacheTTL = 3600; // 1 hora - permisos cambian raramente

    public function __construct(
        private readonly PermisoService $service
    ) {
    }

    /**
     * Listar todos los permisos
     *
     * GET /api/permisos
     */
    #[OA\Get(
        path: '/api/permisos',
        summary: 'Listar permisos',
        description: 'Obtiene todos los permisos del sistema con filtros',
        security: [['sanctum' => []]],
        tags: ['Roles y Permisos'],
        parameters: [
            new OA\Parameter(name: 'activo', in: 'query', required: false, schema: new OA\Schema(type: 'boolean')),
            new OA\Parameter(name: 'modulo', in: 'query', required: false, schema: new OA\Schema(type: 'string', example: 'ventas'))
        ],
        responses: [
            new OA\Response(response: 200, description: 'Listado exitoso', content: new OA\JsonContent(properties: [new OA\Property(property: 'data', type: 'array', items: new OA\Items(ref: '#/components/schemas/Permiso'))]))
        ]
    )]
    public function index(Request $request): AnonymousResourceCollection
    {
        $this->authorize('viewAny', Permiso::class);

        $cacheKey = $this->getCacheKey('index', [
            'activo' => $request->input('activo'),
            'modulo' => $request->input('modulo')
        ]);

        $permisos = $this->cacheQueryIfEnabled($cacheKey, fn () => $this->service->listar(
            $request->has('activo') ? $request->boolean('activo') : null,
            $request->filled('modulo') ? (string) $request->modulo : null
        ));

        return PermisoResource::collection($permisos);
    }

    /**
     * Obtener permisos agrupados por módulo
     *
     * GET /api/permisos/grouped
     */
    #[OA\Get(
        path: '/api/permisos/grouped',
        summary: 'Listar permisos agrupados por módulo',
        security: [['sanctum' => []]],
        tags: ['Roles y Permisos'],
        responses: [
            new OA\Response(response: 200, description: 'Permisos agrupados por módulo'),
            new OA\Response(response: 401, description: 'No autenticado'),
            new OA\Response(response: 403, description: 'No autorizado'),
        ]
    )]
    public function grouped(): JsonResponse
    {
        $this->authorize('viewAny', Permiso::class);

        $cacheKey = $this->getCacheKey('grouped', []);

        $permisos = $this->cacheQueryIfEnabled($cacheKey, fn () => $this->service->grouped());

        return response()->json([
            'data' => $permisos
        ]);
    }

    /**
     * Crear un nuevo permiso
     *
     * POST /api/permisos
     */
    #[OA\Post(
        path: '/api/permisos',
        summary: 'Crear permiso',
        description: 'Crea nuevo permiso en el sistema',
        security: [['sanctum' => []]],
        tags: ['Roles y Permisos'],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['nombre', 'accion'],
                properties: [
                    new OA\Property(property: 'nombre', type: 'string', example: 'Ver Ventas'),
                    new OA\Property(property: 'accion', type: 'string', example: 'ventas.view'),
                    new OA\Property(property: 'modulo', type: 'string', nullable: true, example: 'ventas'),
                    new OA\Property(property: 'descripcion', type: 'string', nullable: true),
                    new OA\Property(property: 'activo', type: 'boolean', example: true)
                ]
            )
        ),
        responses: [
            new OA\Response(response: 201, description: 'Permiso creado', content: new OA\JsonContent(properties: [new OA\Property(property: 'data', ref: '#/components/schemas/Permiso')]))
        ]
    )]
    public function store(StorePermisoRequest $request): JsonResponse
    {
        $this->authorize('create', Permiso::class);

        $permiso = $this->service->crear($request->validated());

        $this->flushCache();

        return (new PermisoResource($permiso))
            ->response()
            ->setStatusCode(201);
    }

    /**
     * Mostrar un permiso específico
     *
     * GET /api/permisos/{id}
     */
    #[OA\Get(
        path: '/api/permisos/{permiso}',
        summary: 'Obtener permiso',
        description: 'Detalles del permiso con roles asignados',
        security: [['sanctum' => []]],
        tags: ['Roles y Permisos'],
        parameters: [new OA\Parameter(name: 'permiso', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))],
        responses: [
            new OA\Response(response: 200, description: 'Permiso encontrado'),
            new OA\Response(response: 404, description: 'No encontrado')
        ]
    )]
    public function show(int $id): PermisoResource
    {
        $permiso = $this->service->obtener($id);

        $this->authorize('view', $permiso);

        return new PermisoResource($permiso);
    }

    /**
     * Actualizar un permiso existente
     *
     * PUT/PATCH /api/permisos/{id}
     */
    #[OA\Put(
        path: '/api/permisos/{permiso}',
        summary: 'Actualizar permiso',
        security: [['sanctum' => []]],
        tags: ['Roles y Permisos'],
        parameters: [new OA\Parameter(name: 'permiso', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))],
        responses: [new OA\Response(response: 200, description: 'Actualizado')]
    )]
    public function update(UpdatePermisoRequest $request, int $id): PermisoResource
    {
        $permiso = $this->service->obtenerPorId($id);

        $this->authorize('update', $permiso);

        $permiso = $this->service->actualizar($permiso, $request->validated());

        $this->flushCache();

        return new PermisoResource($permiso);
    }

    /**
     * Eliminar un permiso (soft delete)
     *
     * DELETE /api/permisos/{id}
     */
    #[OA\Delete(
        path: '/api/permisos/{permiso}',
        summary: 'Eliminar permiso',
        description: 'Soft delete. Valida que no esté asignado a roles',
        security: [['sanctum' => []]],
        tags: ['Roles y Permisos'],
        parameters: [new OA\Parameter(name: 'permiso', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))],
        responses: [
            new OA\Response(response: 200, description: 'Eliminado'),
            new OA\Response(response: 422, description: 'No se puede eliminar con roles asignados')
        ]
    )]
    public function destroy(int $id): JsonResponse
    {
        $permiso = $this->service->obtenerPorId($id);

        $this->authorize('delete', $permiso);

        $permiso = $this->service->eliminar($permiso);

        $this->flushCache();

        return response()->json([
            'message' => 'Permiso eliminado exitosamente',
            'data' => new PermisoResource($permiso)
        ], 200);
    }

    /**
     * Obtener todos los módulos disponibles
     *
     * GET /api/permisos/modulos
     */
    public function modulos(): JsonResponse
    {
        return response()->json([
            'data' => $this->service->modulos()
        ], 200);
    }
}
