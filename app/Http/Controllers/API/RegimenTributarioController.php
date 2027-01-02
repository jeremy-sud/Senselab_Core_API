<?php

declare(strict_types=1);

namespace App\Http\Controllers\API;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreRegimenTributarioRequest;
use App\Http\Requests\UpdateRegimenTributarioRequest;
use App\Models\RegimenTributario;
use App\Services\RegimenTributarioService;
use App\Traits\HasCacheableQueries;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use OpenApi\Attributes as OA;

class RegimenTributarioController extends Controller
{
    use HasCacheableQueries;

    /** @var array<int, string> */
    protected array $cacheTags = ['regimenes_tributarios', 'configuracion'];
    protected int $cacheTTL = 86400; // 24 horas (datos muy estables)

    public function __construct(
        private readonly RegimenTributarioService $regimenTributarioService
    ) {
        $this->middleware('auth:sanctum');
    }

    /**
     * Display a listing of the resource.
     */
    #[OA\Get(
        path: '/api/regimenes-tributarios',
        summary: 'Listar regímenes tributarios',
        description: 'Obtiene un listado de regímenes tributarios disponibles',
        security: [['sanctum' => []]],
        tags: ['Regímenes Tributarios'],
        parameters: [
            new OA\Parameter(
                name: 'per_page',
                description: 'Cantidad de registros por página',
                in: 'query',
                required: false,
                schema: new OA\Schema(type: 'integer', default: 15)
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
    public function index(Request $request): JsonResponse
    {
        $this->authorize('viewAny', RegimenTributario::class);

        $cacheKey = $this->generateCacheKey('regimenes_tributarios.index', $request->only(['page', 'per_page']));

        return $this->getCached($cacheKey, function () use ($request) {
            $perPage = $request->input('per_page', 15);

            $regimenes = RegimenTributario::activos()
                ->noEliminados()
                ->orderBy('nombre')
                ->paginate($perPage);

            return response()->json($regimenes);
        });
    }

    /**
     * Store a newly created resource in storage.
     */
    #[OA\Post(
        path: '/api/regimenes-tributarios',
        summary: 'Crear régimen tributario',
        description: 'Crea un nuevo régimen tributario',
        security: [['sanctum' => []]],
        tags: ['Regímenes Tributarios'],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['codigo', 'nombre'],
                properties: [
                    new OA\Property(property: 'codigo', type: 'string', example: 'ST', description: 'Código del régimen'),
                    new OA\Property(property: 'nombre', type: 'string', example: 'Simplified Tax'),
                    new OA\Property(property: 'descripcion', type: 'string', example: 'Régimen simplificado tributario'),
                ]
            )
        ),
        responses: [
            new OA\Response(
                response: 201,
                description: 'Régimen creado exitosamente',
                content: new OA\JsonContent(
                    properties: [
                        new OA\Property(property: 'message', type: 'string'),
                        new OA\Property(property: 'data', type: 'object')
                    ]
                )
            )
        ]
    )]
    public function store(StoreRegimenTributarioRequest $request): JsonResponse
    {
        $this->authorize('create', RegimenTributario::class);

        try {
            $regimen = $this->regimenTributarioService->crear($request->validated());
            $this->clearCache();

            return response()->json([
                'message' => 'Régimen tributario creado exitosamente',
                'data' => $regimen
            ], 201);

        } catch (\Exception $e) {
            if ($e instanceof \App\Exceptions\DomainException || $e instanceof \Illuminate\Validation\ValidationException || $e instanceof \Illuminate\Auth\Access\AuthorizationException || $e instanceof \Illuminate\Auth\AuthenticationException || $e instanceof \Illuminate\Database\Eloquent\ModelNotFoundException || $e instanceof \Symfony\Component\HttpKernel\Exception\HttpExceptionInterface) {
                throw $e;
            }
            return response()->json([
                'message' => 'Error al crear régimen tributario',
                'error' => config('app.debug') ? $e->getMessage() : 'Error interno del servidor'
            ], 500);
        }
    }

    /**
     * Display the specified resource.
     */
    #[OA\Get(
        path: '/api/regimenes-tributarios/{regimenTributario}',
        summary: 'Obtener régimen tributario específico',
        description: 'Obtiene los detalles de un régimen tributario',
        security: [['sanctum' => []]],
        tags: ['Regímenes Tributarios'],
        parameters: [
            new OA\Parameter(
                name: 'regimenTributario',
                description: 'ID del régimen',
                in: 'path',
                required: true,
                schema: new OA\Schema(type: 'integer')
            )
        ],
        responses: [
            new OA\Response(
                response: 200,
                description: 'Régimen obtenido exitosamente'
            )
        ]
    )]
    public function show(string $id): JsonResponse
    {
        $regimen = RegimenTributario::findOrFail($id);
        $this->authorize('view', $regimen);

        $cacheKey = $this->generateCacheKey("regimenes_tributarios.show.{$id}");

        return $this->getCached($cacheKey, function () use ($regimen) {
            return response()->json(['data' => $regimen]);
        });
    }

    /**
     * Update the specified resource in storage.
     */
    #[OA\Put(
        path: '/api/regimenes-tributarios/{regimenTributario}',
        summary: 'Actualizar régimen tributario',
        description: 'Actualiza información de un régimen tributario',
        security: [['sanctum' => []]],
        tags: ['Regímenes Tributarios'],
        parameters: [
            new OA\Parameter(
                name: 'regimenTributario',
                description: 'ID del régimen',
                in: 'path',
                required: true,
                schema: new OA\Schema(type: 'integer')
            )
        ],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                properties: [
                    new OA\Property(property: 'nombre', type: 'string'),
                    new OA\Property(property: 'descripcion', type: 'string'),
                    new OA\Property(property: 'activo', type: 'boolean')
                ]
            )
        ),
        responses: [
            new OA\Response(
                response: 200,
                description: 'Régimen actualizado exitosamente'
            )
        ]
    )]
    public function update(UpdateRegimenTributarioRequest $request, string $id): JsonResponse
    {
        $regimen = RegimenTributario::findOrFail($id);
        $this->authorize('update', $regimen);

        try {
            $regimenActualizado = $this->regimenTributarioService->actualizar($regimen, $request->validated());
            $this->clearCache();

            return response()->json([
                'message' => 'Régimen tributario actualizado exitosamente',
                'data' => $regimenActualizado
            ]);

        } catch (\Exception $e) {
            if ($e instanceof \App\Exceptions\DomainException || $e instanceof \Illuminate\Validation\ValidationException || $e instanceof \Illuminate\Auth\Access\AuthorizationException || $e instanceof \Illuminate\Auth\AuthenticationException || $e instanceof \Illuminate\Database\Eloquent\ModelNotFoundException || $e instanceof \Symfony\Component\HttpKernel\Exception\HttpExceptionInterface) {
                throw $e;
            }
            return response()->json([
                'message' => 'Error al actualizar régimen tributario',
                'error' => config('app.debug') ? $e->getMessage() : 'Error interno del servidor'
            ], 500);
        }
    }

    /**
     * Remove the specified resource from storage.
     */
    #[OA\Delete(
        path: '/api/regimenes-tributarios/{regimenTributario}',
        summary: 'Eliminar régimen tributario',
        description: 'Elimina (soft delete) un régimen tributario',
        security: [['sanctum' => []]],
        tags: ['Regímenes Tributarios'],
        parameters: [
            new OA\Parameter(
                name: 'regimenTributario',
                description: 'ID del régimen',
                in: 'path',
                required: true,
                schema: new OA\Schema(type: 'integer')
            )
        ],
        responses: [
            new OA\Response(
                response: 200,
                description: 'Régimen eliminado exitosamente'
            )
        ]
    )]
    public function destroy(string $id): JsonResponse
    {
        $regimen = RegimenTributario::findOrFail($id);
        $this->authorize('delete', $regimen);

        try {
            $this->regimenTributarioService->eliminar($regimen);
            $this->clearCache();

            return response()->json([
                'message' => 'Régimen tributario eliminado exitosamente'
            ]);

        } catch (\Exception $e) {
            if ($e instanceof \App\Exceptions\DomainException || $e instanceof \Illuminate\Validation\ValidationException || $e instanceof \Illuminate\Auth\Access\AuthorizationException || $e instanceof \Illuminate\Auth\AuthenticationException || $e instanceof \Illuminate\Database\Eloquent\ModelNotFoundException || $e instanceof \Symfony\Component\HttpKernel\Exception\HttpExceptionInterface) {
                throw $e;
            }
            return response()->json([
                'message' => 'Error al eliminar régimen tributario',
                'error' => config('app.debug') ? $e->getMessage() : 'Error interno del servidor'
            ], 500);
        }
    }
}
