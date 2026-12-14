<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\Controller;
use App\Models\DeclaracionTributaria;
use App\Http\Requests\StoreDeclaracionTributariaRequest;
use App\Http\Requests\UpdateDeclaracionTributariaRequest;
use App\Http\Resources\DeclaracionTributariaResource;
use App\Services\DeclaracionTributariaService;
use App\Traits\HasCacheableQueries;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\JsonResponse;
use OpenApi\Attributes as OA;

/**
 * Controller para gestionar declaraciones tributarias
 * D104 (IVA), D101 (Renta), D103, D150, D151 ante Hacienda
 *
 * @author GitHub Copilot
 * @copyright 2025 Senselab
 */

#[OA\Tag(
    name: 'Declaraciones Tributarias',
    description: 'Gestión de declaraciones tributarias (D104, D101, etc)'
)]
class DeclaracionTributariaController extends Controller
{
    use HasCacheableQueries;

    /** @var array<int, string> */
    protected array $cacheTags = ['declaraciones-tributarias', 'contabilidad', 'hacienda'];
    protected int $cacheTTL = 2700; // 45min - tax filing queries, semi-stable

    public function __construct(
        private readonly DeclaracionTributariaService $service
    ) {
    }
    /**
     * Display a listing of the resource.
     *
     * @param Request $request
     * @return AnonymousResourceCollection
     */
        #[OA\Get(
        path: '/api/declaraciones-tributarias',
        summary: 'Listar declaraciones tributarias',
        security: [['sanctum' => []]],
        tags: ['Declaraciones Tributarias'],
        responses: [
            new OA\Response(response: 200, description: 'Listado de declaraciones tributarias'),
        ]
    )]

    public function index(Request $request): AnonymousResourceCollection
    {
        $this->authorize('viewAny', DeclaracionTributaria::class);

        $cacheKey = $this->getCacheKey('index', [
            'search' => $request->input('search'),
            'tipo_declaracion' => $request->input('tipo_declaracion'),
            'solo_iva' => $request->boolean('solo_iva'),
            'solo_renta' => $request->boolean('solo_renta'),
            'estado' => $request->input('estado'),
            'periodo_fiscal' => $request->input('periodo_fiscal'),
            'anio_fiscal' => $request->input('anio_fiscal'),
            'fecha_desde' => $request->input('fecha_desde'),
            'fecha_hasta' => $request->input('fecha_hasta'),
            'con_saldo_pagar' => $request->boolean('con_saldo_pagar'),
            'con_saldo_favor' => $request->boolean('con_saldo_favor'),
            'per_page' => $request->input('per_page', 15)
        ]);

        return $this->cacheQueryIfEnabled($cacheKey, function () use ($request) {
            $declaraciones = $this->service->listar(
                (int) Auth::user()->empresa_id,
                $request->only([
                    'search', 'tipo_declaracion', 'solo_iva', 'solo_renta', 'estado',
                    'periodo_fiscal', 'periodo', 'anio_fiscal', 'fecha_desde', 'fecha_hasta',
                    'con_saldo_pagar', 'con_saldo_favor',
                ]),
                (int) $request->input('per_page', 15)
            );

            return DeclaracionTributariaResource::collection($declaraciones);
        });
    }

    /**
     * Store a newly created resource in storage.
     *
     * @param StoreDeclaracionTributariaRequest $request
     * @return DeclaracionTributariaResource|\Illuminate\Http\JsonResponse
     */
        #[OA\Post(
        path: '/api/declaraciones-tributarias',
        summary: 'Crear declaración tributaria',
        security: [['sanctum' => []]],
        tags: ['Declaraciones Tributarias'],
        responses: [
            new OA\Response(response: 201, description: 'declaración tributaria creado'),
            new OA\Response(response: 422, description: 'Error de validación'),
        ]
    )]

    public function store(StoreDeclaracionTributariaRequest $request): DeclaracionTributariaResource|JsonResponse
    {
        $this->authorize('create', DeclaracionTributaria::class);

        try {
            $declaracion = $this->service->crear((int) Auth::user()->empresa_id, $request->validated());

            $this->flushCache();

            return (new DeclaracionTributariaResource($declaracion))
                ->additional(['message' => 'Declaración tributaria creada exitosamente']);
        } catch (\Exception $e) {
            if ($e instanceof \App\Exceptions\DomainException || $e instanceof \Illuminate\Validation\ValidationException || $e instanceof \Illuminate\Auth\Access\AuthorizationException || $e instanceof \Illuminate\Auth\AuthenticationException || $e instanceof \Illuminate\Database\Eloquent\ModelNotFoundException || $e instanceof \Symfony\Component\HttpKernel\Exception\HttpExceptionInterface) {
                throw $e;
            }
            return response()->json([
                'message' => 'Error al crear declaración tributaria',
                'error' => config('app.debug') ? $e->getMessage() : 'Error interno del servidor'
            ], 500);
        }
    }

    /**
     * Display the specified resource.
     *
     * @param int $id
     * @return DeclaracionTributariaResource|\Illuminate\Http\JsonResponse
     */
        #[OA\Get(
        path: '/api/declaraciones-tributarias/{declaracionTributaria}',
        summary: 'Obtener declaración tributaria',
        security: [['sanctum' => []]],
        tags: ['Declaraciones Tributarias'],
        parameters: [
            new OA\Parameter(name: 'declaracionTributaria', in: 'path', required: true, schema: new OA\Schema(type: 'integer')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'declaración tributaria encontrado'),
            new OA\Response(response: 404, description: 'No encontrado'),
        ]
    )]

    public function show(int $id): DeclaracionTributariaResource|JsonResponse
    {
        try {
            $declaracion = $this->service->obtener($id);

            $this->authorize('view', $declaracion);

            return new DeclaracionTributariaResource($declaracion);
        } catch (\Illuminate\Database\Eloquent\ModelNotFoundException $e) {
            return response()->json([
                'message' => 'Declaración tributaria no encontrada'
            ], 404);
        } catch (\Exception $e) {
            if ($e instanceof \App\Exceptions\DomainException || $e instanceof \Illuminate\Validation\ValidationException || $e instanceof \Illuminate\Auth\Access\AuthorizationException || $e instanceof \Illuminate\Auth\AuthenticationException || $e instanceof \Symfony\Component\HttpKernel\Exception\HttpExceptionInterface) {
                throw $e;
            }
            return response()->json([
                'message' => 'Error al obtener declaración tributaria',
                'error' => config('app.debug') ? $e->getMessage() : 'Error interno del servidor'
            ], 500);
        }
    }

    /**
     * Update the specified resource in storage.
     *
     * @param UpdateDeclaracionTributariaRequest $request
     * @param int $id
     * @return DeclaracionTributariaResource|\Illuminate\Http\JsonResponse
     */
        #[OA\Put(
        path: '/api/declaraciones-tributarias/{declaracionTributaria}',
        summary: 'Actualizar declaración tributaria',
        security: [['sanctum' => []]],
        tags: ['Declaraciones Tributarias'],
        parameters: [
            new OA\Parameter(name: 'declaracionTributaria', in: 'path', required: true, schema: new OA\Schema(type: 'integer')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'declaración tributaria actualizado'),
            new OA\Response(response: 404, description: 'No encontrado'),
            new OA\Response(response: 422, description: 'Error de validación'),
        ]
    )]

    public function update(UpdateDeclaracionTributariaRequest $request, int $id): DeclaracionTributariaResource|JsonResponse
    {
        try {
            $declaracion = $this->service->obtener($id);

            $this->authorize('update', $declaracion);

            $declaracion = $this->service->actualizar($declaracion, $request->validated());

            $this->flushCache();

            return (new DeclaracionTributariaResource($declaracion))
                ->additional(['message' => 'Declaración tributaria actualizada exitosamente']);
        } catch (\Illuminate\Database\Eloquent\ModelNotFoundException $e) {
            return response()->json([
                'message' => 'Declaración tributaria no encontrada'
            ], 404);
        } catch (\Exception $e) {
            if ($e instanceof \App\Exceptions\DomainException || $e instanceof \Illuminate\Validation\ValidationException || $e instanceof \Illuminate\Auth\Access\AuthorizationException || $e instanceof \Illuminate\Auth\AuthenticationException || $e instanceof \Symfony\Component\HttpKernel\Exception\HttpExceptionInterface) {
                throw $e;
            }
            return response()->json([
                'message' => 'Error al actualizar declaración tributaria',
                'error' => config('app.debug') ? $e->getMessage() : 'Error interno del servidor'
            ], 500);
        }
    }

    /**
     * Remove the specified resource from storage.
     *
     * @param int $id
     * @return \Illuminate\Http\JsonResponse
     */
        #[OA\Delete(
        path: '/api/declaraciones-tributarias/{declaracionTributaria}',
        summary: 'Eliminar declaración tributaria',
        security: [['sanctum' => []]],
        tags: ['Declaraciones Tributarias'],
        parameters: [
            new OA\Parameter(name: 'declaracionTributaria', in: 'path', required: true, schema: new OA\Schema(type: 'integer')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'declaración tributaria eliminado'),
            new OA\Response(response: 404, description: 'No encontrado'),
        ]
    )]

    public function destroy(int $id): JsonResponse
    {
        try {
            $declaracion = $this->service->obtener($id);

            $this->authorize('delete', $declaracion);

            $this->service->eliminar($declaracion);

            $this->flushCache();

            return response()->json([
                'message' => 'Declaración tributaria eliminada exitosamente'
            ]);
        } catch (\Illuminate\Database\Eloquent\ModelNotFoundException $e) {
            return response()->json([
                'message' => 'Declaración tributaria no encontrada'
            ], 404);
        } catch (\Exception $e) {
            if ($e instanceof \App\Exceptions\DomainException || $e instanceof \Illuminate\Validation\ValidationException || $e instanceof \Illuminate\Auth\Access\AuthorizationException || $e instanceof \Illuminate\Auth\AuthenticationException || $e instanceof \Symfony\Component\HttpKernel\Exception\HttpExceptionInterface) {
                throw $e;
            }
            return response()->json([
                'message' => 'Error al eliminar declaración tributaria',
                'error' => config('app.debug') ? $e->getMessage() : 'Error interno del servidor'
            ], 500);
        }
    }
}
