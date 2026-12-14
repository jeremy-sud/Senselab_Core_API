<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\Controller;
use App\Models\RetencionImpuesto;
use App\Http\Requests\StoreRetencionImpuestoRequest;
use App\Http\Requests\UpdateRetencionImpuestoRequest;
use App\Http\Resources\RetencionImpuestoResource;
use App\Services\RetencionImpuestoService;
use App\Traits\HasCacheableQueries;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Auth;
use OpenApi\Attributes as OA;

/**
 * Controller para gestionar retenciones de impuestos
 * Retenciones de renta e IVA aplicadas a proveedores
 *
 * @author GitHub Copilot
 * @copyright 2025 Senselab
 */

#[OA\Tag(
    name: 'Retenciones de Impuesto',
    description: 'Gestión de retenciones de impuesto sobre renta'
)]
class RetencionImpuestoController extends Controller
{
    use HasCacheableQueries;

    /** @var array<int, string> */
    protected array $cacheTags = ['retenciones-impuesto', 'contabilidad', 'proveedores'];
    protected int $cacheTTL = 2400; // 40min - tax withholdings, semi-stable

    public function __construct(
        private readonly RetencionImpuestoService $service
    ) {
    }
    /**
     * Display a listing of the resource.
     *
     * @param Request $request
     * @return AnonymousResourceCollection|JsonResponse
     */
        #[OA\Get(
        path: '/api/retenciones-impuesto',
        summary: 'Listar retenciones de impuesto',
        security: [['sanctum' => []]],
        tags: ['Retenciones de Impuesto'],
        responses: [
            new OA\Response(response: 200, description: 'Listado de retenciones de impuesto'),
        ]
    )]

    public function index(Request $request): AnonymousResourceCollection|JsonResponse
    {
        $this->authorize('viewAny', RetencionImpuesto::class);

        $cacheKey = $this->getCacheKey('index', [
            'search' => $request->input('search'),
            'proveedor_id' => $request->input('proveedor_id'),
            'tipo_retencion' => $request->input('tipo_retencion'),
            'declaradas' => $request->boolean('declaradas'),
            'pendientes_declaracion' => $request->boolean('pendientes_declaracion'),
            'periodo_declaracion' => $request->input('periodo_declaracion'),
            'fecha_desde' => $request->input('fecha_desde'),
            'fecha_hasta' => $request->input('fecha_hasta'),
            'monto_minimo' => $request->input('monto_minimo'),
            'per_page' => $request->input('per_page', 15)
        ]);

        return $this->cacheQueryIfEnabled($cacheKey, function () use ($request) {
            try {
                $retenciones = $this->service->listar(
                    (int) Auth::user()->empresa_id,
                    $request->only([
                        'search', 'proveedor_id', 'tipo_retencion', 'declaradas', 'pendientes_declaracion',
                        'periodo_declaracion', 'periodo', 'fecha_desde', 'fecha_hasta', 'monto_minimo',
                    ]),
                    (int) $request->input('per_page', 15)
                );

                return RetencionImpuestoResource::collection($retenciones);
            } catch (\Exception $e) {
            if ($e instanceof \App\Exceptions\DomainException || $e instanceof \Illuminate\Validation\ValidationException || $e instanceof \Illuminate\Auth\Access\AuthorizationException || $e instanceof \Illuminate\Auth\AuthenticationException || $e instanceof \Illuminate\Database\Eloquent\ModelNotFoundException || $e instanceof \Symfony\Component\HttpKernel\Exception\HttpExceptionInterface) {
                throw $e;
            }
                return response()->json([
                    'message' => 'Error al obtener retenciones de impuestos',
                    'error' => config('app.debug') ? $e->getMessage() : 'Error interno del servidor'
                ], 500);
            }
        });
    }

    /**
     * Store a newly created resource in storage.
     *
     * @param StoreRetencionImpuestoRequest $request
     * @return JsonResponse
     */
        #[OA\Post(
        path: '/api/retenciones-impuesto',
        summary: 'Crear retención de impuesto',
        security: [['sanctum' => []]],
        tags: ['Retenciones de Impuesto'],
        responses: [
            new OA\Response(response: 201, description: 'retención de impuesto creado'),
            new OA\Response(response: 422, description: 'Error de validación'),
        ]
    )]

    public function store(StoreRetencionImpuestoRequest $request): JsonResponse
    {
        $this->authorize('create', RetencionImpuesto::class);

        try {
            $retencion = $this->service->crear((int) Auth::user()->empresa_id, $request->validated());

            $this->flushCache();

            return (new RetencionImpuestoResource($retencion))
                ->additional(['message' => 'Retención de impuesto creada exitosamente'])
                ->response()
                ->setStatusCode(201);
        } catch (\Exception $e) {
            if ($e instanceof \App\Exceptions\DomainException || $e instanceof \Illuminate\Validation\ValidationException || $e instanceof \Illuminate\Auth\Access\AuthorizationException || $e instanceof \Illuminate\Auth\AuthenticationException || $e instanceof \Illuminate\Database\Eloquent\ModelNotFoundException || $e instanceof \Symfony\Component\HttpKernel\Exception\HttpExceptionInterface) {
                throw $e;
            }
            return response()->json([
                'message' => 'Error al crear retención de impuesto',
                'error' => config('app.debug') ? $e->getMessage() : 'Error interno del servidor'
            ], 500);
        }
    }

    /**
     * Display the specified resource.
     *
     * @param int $id
     * @return RetencionImpuestoResource|JsonResponse
     */
        #[OA\Get(
        path: '/api/retenciones-impuesto/{retencionImpuesto}',
        summary: 'Obtener retención de impuesto',
        security: [['sanctum' => []]],
        tags: ['Retenciones de Impuesto'],
        parameters: [
            new OA\Parameter(name: 'retencionImpuesto', in: 'path', required: true, schema: new OA\Schema(type: 'integer')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'retención de impuesto encontrado'),
            new OA\Response(response: 404, description: 'No encontrado'),
        ]
    )]

    public function show(int $id): RetencionImpuestoResource|JsonResponse
    {
        try {
            $retencion = $this->service->obtener($id);

            $this->authorize('view', $retencion);

            return new RetencionImpuestoResource($retencion);
        } catch (\Illuminate\Database\Eloquent\ModelNotFoundException $e) {
            return response()->json([
                'message' => 'Retención de impuesto no encontrada'
            ], 404);
        } catch (\Exception $e) {
            if ($e instanceof \App\Exceptions\DomainException || $e instanceof \Illuminate\Validation\ValidationException || $e instanceof \Illuminate\Auth\Access\AuthorizationException || $e instanceof \Illuminate\Auth\AuthenticationException || $e instanceof \Symfony\Component\HttpKernel\Exception\HttpExceptionInterface) {
                throw $e;
            }
            return response()->json([
                'message' => 'Error al obtener retención de impuesto',
                'error' => config('app.debug') ? $e->getMessage() : 'Error interno del servidor'
            ], 500);
        }
    }

    /**
     * Update the specified resource in storage.
     *
     * @param UpdateRetencionImpuestoRequest $request
     * @param int $id
     * @return JsonResponse
     */
        #[OA\Put(
        path: '/api/retenciones-impuesto/{retencionImpuesto}',
        summary: 'Actualizar retención de impuesto',
        security: [['sanctum' => []]],
        tags: ['Retenciones de Impuesto'],
        parameters: [
            new OA\Parameter(name: 'retencionImpuesto', in: 'path', required: true, schema: new OA\Schema(type: 'integer')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'retención de impuesto actualizado'),
            new OA\Response(response: 404, description: 'No encontrado'),
            new OA\Response(response: 422, description: 'Error de validación'),
        ]
    )]

    public function update(UpdateRetencionImpuestoRequest $request, int $id): JsonResponse
    {
        try {
            $retencion = $this->service->obtener($id);

            $this->authorize('update', $retencion);

            $retencion = $this->service->actualizar($retencion, $request->validated());

            $this->flushCache();

            return response()->json([
                'message' => 'Retención de impuesto actualizada exitosamente',
                'data' => new RetencionImpuestoResource($retencion)
            ]);
        } catch (\Illuminate\Database\Eloquent\ModelNotFoundException $e) {
            return response()->json([
                'message' => 'Retención de impuesto no encontrada'
            ], 404);
        } catch (\Exception $e) {
            if ($e instanceof \App\Exceptions\DomainException || $e instanceof \Illuminate\Validation\ValidationException || $e instanceof \Illuminate\Auth\Access\AuthorizationException || $e instanceof \Illuminate\Auth\AuthenticationException || $e instanceof \Symfony\Component\HttpKernel\Exception\HttpExceptionInterface) {
                throw $e;
            }
            return response()->json([
                'message' => 'Error al actualizar retención de impuesto',
                'error' => config('app.debug') ? $e->getMessage() : 'Error interno del servidor'
            ], 500);
        }
    }

    /**
     * Remove the specified resource from storage.
     *
     * @param int $id
     * @return JsonResponse
     */
        #[OA\Delete(
        path: '/api/retenciones-impuesto/{retencionImpuesto}',
        summary: 'Eliminar retención de impuesto',
        security: [['sanctum' => []]],
        tags: ['Retenciones de Impuesto'],
        parameters: [
            new OA\Parameter(name: 'retencionImpuesto', in: 'path', required: true, schema: new OA\Schema(type: 'integer')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'retención de impuesto eliminado'),
            new OA\Response(response: 404, description: 'No encontrado'),
        ]
    )]

    public function destroy(int $id): JsonResponse
    {
        try {
            $retencion = $this->service->obtener($id);

            $this->authorize('delete', $retencion);

            $this->service->eliminar($retencion);

            $this->flushCache();

            return response()->json([
                'message' => 'Retención de impuesto eliminada exitosamente'
            ]);
        } catch (\Illuminate\Database\Eloquent\ModelNotFoundException $e) {
            return response()->json([
                'message' => 'Retención de impuesto no encontrada'
            ], 404);
        } catch (\Exception $e) {
            if ($e instanceof \App\Exceptions\DomainException || $e instanceof \Illuminate\Validation\ValidationException || $e instanceof \Illuminate\Auth\Access\AuthorizationException || $e instanceof \Illuminate\Auth\AuthenticationException || $e instanceof \Symfony\Component\HttpKernel\Exception\HttpExceptionInterface) {
                throw $e;
            }
            return response()->json([
                'message' => 'Error al eliminar retención de impuesto',
                'error' => config('app.debug') ? $e->getMessage() : 'Error interno del servidor'
            ], 500);
        }
    }

    /**
     * Marcar retención como declarada
     *
     * @param int $id
     * @return JsonResponse
     */
    public function marcarComoDeclarada(int $id): JsonResponse
    {
        try {
            $retencion = $this->service->obtener($id);

            $this->authorize('update', $retencion);

            $retencion = $this->service->marcarComoDeclarada($retencion);

            return response()->json([
                'message' => 'Retención marcada como declarada exitosamente',
                'data' => new RetencionImpuestoResource($retencion)
            ]);
        } catch (\Illuminate\Database\Eloquent\ModelNotFoundException $e) {
            return response()->json([
                'message' => 'Retención de impuesto no encontrada'
            ], 404);
        } catch (\Exception $e) {
            if ($e instanceof \App\Exceptions\DomainException || $e instanceof \Illuminate\Validation\ValidationException || $e instanceof \Illuminate\Auth\Access\AuthorizationException || $e instanceof \Illuminate\Auth\AuthenticationException || $e instanceof \Symfony\Component\HttpKernel\Exception\HttpExceptionInterface) {
                throw $e;
            }
            return response()->json([
                'message' => 'Error al marcar retención como declarada',
                'error' => config('app.debug') ? $e->getMessage() : 'Error interno del servidor'
            ], 500);
        }
    }
}
