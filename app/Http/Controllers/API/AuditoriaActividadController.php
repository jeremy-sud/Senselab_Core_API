<?php

declare(strict_types=1);

namespace App\Http\Controllers\API;

use App\Http\Controllers\Controller;
use App\Models\AuditoriaActividad;
use App\Services\AuditoriaActividadService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use App\Traits\HasCacheableQueries;
use OpenApi\Attributes as OA;
use App\Http\Resources\AuditoriaActividadResource;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class AuditoriaActividadController extends Controller
{
    use HasCacheableQueries;

    /** @var array<int, string> */
    protected array $cacheTags = ['auditoria_actividades', 'auditoria'];
    protected int $cacheTTL = 1800; // 30 minutos

    public function __construct(
        private readonly AuditoriaActividadService $service
    ) {
        $this->middleware('auth:sanctum');
    }

    /**
     * Display a listing of the resource.
     */
    #[OA\Get(
        path: '/api/auditoria-actividades',
        summary: 'Listar auditorías de actividad',
        description: 'Obtiene un listado de registros de auditoría (solo lectura)',
        security: [['sanctum' => []]],
        tags: ['Auditoría Actividades'],
        parameters: [
            new OA\Parameter(
                name: 'per_page',
                description: 'Cantidad de registros por página',
                in: 'query',
                required: false,
                schema: new OA\Schema(type: 'integer', default: 15)
            ),
            new OA\Parameter(
                name: 'usuario_id',
                description: 'Filtrar por usuario',
                in: 'query',
                required: false,
                schema: new OA\Schema(type: 'integer')
            ),
            new OA\Parameter(
                name: 'accion',
                description: 'Filtrar por acción (crear, actualizar, eliminar)',
                in: 'query',
                required: false,
                schema: new OA\Schema(type: 'string', enum: ['crear', 'actualizar', 'eliminar'])
            ),
            new OA\Parameter(
                name: 'tabla',
                description: 'Filtrar por tabla',
                in: 'query',
                required: false,
                schema: new OA\Schema(type: 'string')
            ),
            new OA\Parameter(
                name: 'fecha_inicio',
                description: 'Fecha inicial del rango',
                in: 'query',
                required: false,
                schema: new OA\Schema(type: 'string', format: 'date')
            ),
            new OA\Parameter(
                name: 'fecha_fin',
                description: 'Fecha final del rango',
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
    public function index(Request $request): AnonymousResourceCollection
    {
        $this->authorize('viewAny', AuditoriaActividad::class);

        $cacheKey = $this->generateCacheKey('auditoria_actividades.index', $request->only(['usuario_id', 'accion', 'tabla', 'fecha_inicio', 'fecha_fin', 'page', 'per_page']));

        return $this->getCached($cacheKey, function () use ($request) {
            $auditorias = $this->service->listar(
                $request->only(['usuario_id', 'accion', 'tabla', 'fecha_inicio', 'fecha_fin']),
                (int) $request->input('per_page', 15)
            );

            return AuditoriaActividadResource::collection($auditorias);
        });
    }

    /**
     * Display the specified resource.
     */
    #[OA\Get(
        path: '/api/auditoria-actividades/{id}',
        summary: 'Obtener auditoría específica',
        description: 'Obtiene los detalles de un registro de auditoría',
        security: [['sanctum' => []]],
        tags: ['Auditoría Actividades'],
        parameters: [
            new OA\Parameter(
                name: 'id',
                description: 'ID del registro de auditoría',
                in: 'path',
                required: true,
                schema: new OA\Schema(type: 'integer')
            )
        ],
        responses: [
            new OA\Response(
                response: 200,
                description: 'Auditoría obtenida exitosamente'
            )
        ]
    )]
    public function show(string $id): AuditoriaActividadResource
    {
        $auditoria = $this->service->obtener($id);
        $this->authorize('view', $auditoria);

        $cacheKey = $this->generateCacheKey("auditoria_actividades.show.{$id}");

        return $this->getCached($cacheKey, fn () => new AuditoriaActividadResource($auditoria));
    }

    /**
     * Obtener estadísticas de auditoría
     */
    #[OA\Get(
        path: '/api/auditoria-actividades/estadisticas',
        summary: 'Obtener estadísticas de auditoría',
        description: 'Obtiene estadísticas resumidas de actividad',
        security: [['sanctum' => []]],
        tags: ['Auditoría Actividades'],
        parameters: [
            new OA\Parameter(
                name: 'fecha_inicio',
                description: 'Fecha inicial del rango',
                in: 'query',
                required: false,
                schema: new OA\Schema(type: 'string', format: 'date')
            ),
            new OA\Parameter(
                name: 'fecha_fin',
                description: 'Fecha final del rango',
                in: 'query',
                required: false,
                schema: new OA\Schema(type: 'string', format: 'date')
            )
        ],
        responses: [
            new OA\Response(
                response: 200,
                description: 'Estadísticas obtenidas exitosamente'
            )
        ]
    )]
    public function estadisticas(Request $request): JsonResponse
    {
        $this->authorize('viewAny', AuditoriaActividad::class);

        $estadisticas = $this->service->estadisticas(
            $request->filled('fecha_inicio') ? (string) $request->fecha_inicio : null,
            $request->filled('fecha_fin') ? (string) $request->fecha_fin : null
        );

        return new JsonResponse(['data' => $estadisticas]);
    }

    /**
     * Exportar auditorías
     */
    #[OA\Get(
        path: '/api/auditoria-actividades/exportar',
        summary: 'Exportar auditorías',
        description: 'Exporta registros de auditoría en formato CSV',
        security: [['sanctum' => []]],
        tags: ['Auditoría Actividades'],
        parameters: [
            new OA\Parameter(
                name: 'fecha_inicio',
                description: 'Fecha inicial del rango',
                in: 'query',
                required: false,
                schema: new OA\Schema(type: 'string', format: 'date')
            ),
            new OA\Parameter(
                name: 'fecha_fin',
                description: 'Fecha final del rango',
                in: 'query',
                required: false,
                schema: new OA\Schema(type: 'string', format: 'date')
            ),
            new OA\Parameter(
                name: 'usuario_id',
                description: 'Filtrar por usuario',
                in: 'query',
                required: false,
                schema: new OA\Schema(type: 'integer')
            ),
            new OA\Parameter(
                name: 'tabla',
                description: 'Filtrar por tabla',
                in: 'query',
                required: false,
                schema: new OA\Schema(type: 'string')
            )
        ],
        responses: [
            new OA\Response(
                response: 200,
                description: 'Exportación generada exitosamente',
                content: new OA\MediaType(
                    mediaType: 'text/csv',
                    schema: new OA\Schema(type: 'string', format: 'binary')
                )
            )
        ]
    )]
    public function exportar(Request $request): \Illuminate\Http\Response|\Illuminate\Contracts\Routing\ResponseFactory
    {
        $this->authorize('viewAny', AuditoriaActividad::class);

        $csv = $this->service->exportarCsv(
            $request->only(['fecha_inicio', 'fecha_fin', 'usuario_id', 'tabla'])
        );

        $filename = 'auditoria_actividades_' . now()->format('Y-m-d_His') . '.csv';

        return response($csv, 200)
            ->header('Content-Type', 'text/csv')
            ->header('Content-Disposition', "attachment; filename=\"{$filename}\"");
    }
}
