<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\EntidadEtiqueta;
use App\Http\Requests\StoreEntidadEtiquetaRequest;
use App\Http\Requests\UpdateEntidadEtiquetaRequest;
use App\Http\Resources\EntidadEtiquetaResource;
use App\Services\EntidadEtiquetaService;
use App\Traits\HasEmpresaContext;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use App\Http\Requests\AsignarEtiquetasMultiplesRequest;
use App\Http\Requests\RemoverEtiquetasMultiplesRequest;
use App\Http\Requests\BuscarEntidadPorTipoRequest;
use App\Http\Requests\SincronizarEtiquetasRequest;
use App\Http\Requests\PorEtiquetaRequest;
use OpenApi\Attributes as OA;

#[OA\Tag(
    name: 'Entidad-Etiqueta',
    description: 'Gestión de relaciones muchos-a-muchos entre entidades y etiquetas'
)]
class EntidadEtiquetaController extends Controller
{
    use HasEmpresaContext;

    public function __construct(
        private readonly EntidadEtiquetaService $service
    ) {
    }
    /**
     * Display a listing of the resource.
     */
    #[OA\Get(
        path: '/api/entidad-etiquetas',
        summary: 'Listar relaciones entidad-etiqueta',
        security: [['sanctum' => []]],
        tags: ['Entidad-Etiqueta'],
        responses: [
        new OA\Response(response: 200, description: 'Operación exitosa'),
        ]
    )]

    public function index(Request $request): JsonResponse
    {
        $entidadEtiquetas = $this->service->listar(
            $this->resolveEmpresaOrFail(),
            $request->only(['etiqueta_id', 'entidad_tipo', 'entidad_id']),
            (int) $request->get('per_page', 15)
        );

        return response()->json([
            'success' => true,
            'data' => EntidadEtiquetaResource::collection($entidadEtiquetas),
            'meta' => [
                'current_page' => $entidadEtiquetas->currentPage(),
                'last_page' => $entidadEtiquetas->lastPage(),
                'per_page' => $entidadEtiquetas->perPage(),
                'total' => $entidadEtiquetas->total(),
            ]
        ]);
    }

    /**
     * Store a newly created resource in storage.
     */
    #[OA\Post(
        path: '/api/entidad-etiquetas',
        summary: 'Crear relación entidad-etiqueta',
        security: [['sanctum' => []]],
        tags: ['Entidad-Etiqueta'],
        responses: [
        new OA\Response(response: 201, description: 'Recurso creado'),
        new OA\Response(response: 422, description: 'Error de validación'),
        ]
    )]

    public function store(StoreEntidadEtiquetaRequest $request): JsonResponse
    {
        $entidadEtiqueta = $this->service->crear(
            (int) $request->etiqueta_id,
            (string) $request->entidad_tipo,
            (int) $request->entidad_id
        );

        return response()->json([
            'success' => true,
            'message' => 'Etiqueta asignada exitosamente',
            'data' => new EntidadEtiquetaResource($entidadEtiqueta)
        ], 201);
    }

    /**
     * Display the specified resource.
     */
    #[OA\Get(
        path: '/api/entidad-etiquetas/{entidadEtiqueta}',
        summary: 'Obtener relación entidad-etiqueta',
        security: [['sanctum' => []]],
        tags: ['Entidad-Etiqueta'],
        parameters: [
            new OA\Parameter(name: 'entidadEtiqueta', in: 'path', required: true, schema: new OA\Schema(type: 'integer')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Operación exitosa'),
            new OA\Response(response: 404, description: 'No encontrado'),
        ]
    )]
    public function show(EntidadEtiqueta $entidadEtiqueta): JsonResponse
    {
        return response()->json([
            'success' => true,
            'data' => new EntidadEtiquetaResource($entidadEtiqueta)
        ]);
    }

    /**
     * Update the specified resource in storage.
     */
    #[OA\Put(
        path: '/api/entidad-etiquetas/{entidadEtiqueta}',
        summary: 'Actualizar relación entidad-etiqueta',
        security: [['sanctum' => []]],
        tags: ['Entidad-Etiqueta'],
        parameters: [
            new OA\Parameter(name: 'entidadEtiqueta', in: 'path', required: true, schema: new OA\Schema(type: 'integer')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Operación exitosa'),
            new OA\Response(response: 404, description: 'No encontrado'),
        ]
    )]
    public function update(UpdateEntidadEtiquetaRequest $request, EntidadEtiqueta $entidadEtiqueta): JsonResponse
    {
        $entidadEtiqueta = $this->service->actualizar($entidadEtiqueta, $request->validated());

        return response()->json([
            'success' => true,
            'message' => 'Relación actualizada exitosamente',
            'data' => new EntidadEtiquetaResource($entidadEtiqueta)
        ]);
    }

    /**
     * Remove the specified resource from storage.
     */
    #[OA\Delete(
        path: '/api/entidad-etiquetas/{entidadEtiqueta}',
        summary: 'Eliminar relación entidad-etiqueta',
        security: [['sanctum' => []]],
        tags: ['Entidad-Etiqueta'],
        parameters: [
        new OA\Parameter(name: 'entidadEtiqueta', in: 'path', required: true, schema: new OA\Schema(type: 'integer')),
        ],
        responses: [
        new OA\Response(response: 200, description: 'Operación exitosa'),
        new OA\Response(response: 404, description: 'No encontrado'),
        ]
    )]

    public function destroy(EntidadEtiqueta $entidadEtiqueta): JsonResponse
    {
        $this->service->eliminar($entidadEtiqueta);

        return response()->json([
            'success' => true,
            'message' => 'Etiqueta removida de la entidad exitosamente'
        ]);
    }

    /**
     * Asignar múltiples etiquetas a una entidad.
     */
    #[OA\Post(
        path: '/api/entidad-etiquetas/asignar-multiples',
        summary: 'Asignar múltiples etiquetas a una entidad',
        security: [['sanctum' => []]],
        tags: ['Entidad-Etiqueta'],
        responses: [
            new OA\Response(response: 201, description: 'Etiquetas asignadas'),
            new OA\Response(response: 422, description: 'Error de validación'),
        ]
    )]
    public function asignarMultiples(AsignarEtiquetasMultiplesRequest $request): JsonResponse
    {
        $result = $this->service->asignarMultiples(
            array_map('intval', (array) $request->etiqueta_ids),
            (string) $request->entidad_tipo,
            (int) $request->entidad_id
        );

        $asignadas = array_map(static fn (EntidadEtiqueta $item): EntidadEtiquetaResource => new EntidadEtiquetaResource($item), $result['asignadas']);

        return response()->json([
            'success' => true,
            'message' => count($asignadas) . ' etiqueta(s) asignada(s) exitosamente',
            'data' => [
                'asignadas' => $asignadas,
                'ya_existentes' => $result['ya_existentes'],
            ]
        ], 201);
    }

    /**
     * Remover múltiples etiquetas de una entidad.
     */
    #[OA\Post(
        path: '/api/entidad-etiquetas/remover-multiples',
        summary: 'Remover múltiples etiquetas de una entidad',
        security: [['sanctum' => []]],
        tags: ['Entidad-Etiqueta'],
        responses: [
            new OA\Response(response: 200, description: 'Etiquetas removidas'),
            new OA\Response(response: 422, description: 'Error de validación'),
        ]
    )]
    public function removerMultiples(RemoverEtiquetasMultiplesRequest $request): JsonResponse
    {
        $removidas = $this->service->removerMultiples(
            array_map('intval', (array) $request->etiqueta_ids),
            (string) $request->entidad_tipo,
            (int) $request->entidad_id
        );

        return response()->json([
            'success' => true,
            'message' => "{$removidas} etiqueta(s) removida(s) exitosamente"
        ]);
    }

    /**
     * Obtener todas las etiquetas de una entidad.
     */
    #[OA\Get(
        path: '/api/entidad-etiquetas/por-entidad',
        summary: 'Obtener etiquetas de una entidad por tipo',
        security: [['sanctum' => []]],
        tags: ['Entidad-Etiqueta'],
        responses: [
            new OA\Response(response: 200, description: 'Operación exitosa'),
        ]
    )]
    public function porEntidad(BuscarEntidadPorTipoRequest $request): JsonResponse
    {
        $etiquetas = $this->service->porEntidad(
            $this->resolveEmpresaOrFail(),
            (string) $request->entidad_tipo,
            (int) $request->entidad_id
        );

        return response()->json([
            'success' => true,
            'data' => EntidadEtiquetaResource::collection($etiquetas)
        ]);
    }

    /**
     * Obtener todas las entidades de una etiqueta.
     */
    #[OA\Get(
        path: '/api/entidad-etiquetas/por-etiqueta/{etiquetaId}',
        summary: 'Obtener entidades de una etiqueta',
        security: [['sanctum' => []]],
        tags: ['Entidad-Etiqueta'],
        parameters: [
            new OA\Parameter(name: 'etiquetaId', in: 'path', required: true, schema: new OA\Schema(type: 'integer')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Operación exitosa'),
        ]
    )]
    public function porEtiqueta(PorEtiquetaRequest $request, int $etiquetaId): JsonResponse
    {
        $entidades = $this->service->porEtiqueta(
            $this->resolveEmpresaOrFail(),
            $etiquetaId,
            $request->filled('entidad_tipo') ? (string) $request->entidad_tipo : null
        );

        return response()->json([
            'success' => true,
            'data' => EntidadEtiquetaResource::collection($entidades)
        ]);
    }

    /**
     * Sincronizar etiquetas de una entidad (reemplaza todas las existentes).
     */
    #[OA\Post(
        path: '/api/entidad-etiquetas/sincronizar',
        summary: 'Sincronizar etiquetas de una entidad',
        security: [['sanctum' => []]],
        tags: ['Entidad-Etiqueta'],
        responses: [
            new OA\Response(response: 200, description: 'Etiquetas sincronizadas'),
            new OA\Response(response: 422, description: 'Error de validación'),
        ]
    )]
    public function sincronizar(SincronizarEtiquetasRequest $request): JsonResponse
    {
        $nuevas = $this->service->sincronizar(
            array_map('intval', (array) $request->etiqueta_ids),
            (string) $request->entidad_tipo,
            (int) $request->entidad_id
        );

        return response()->json([
            'success' => true,
            'message' => 'Etiquetas sincronizadas exitosamente',
            'data' => array_map(static fn (EntidadEtiqueta $item): EntidadEtiquetaResource => new EntidadEtiquetaResource($item), $nuevas)
        ]);
    }
}
