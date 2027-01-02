<?php

declare(strict_types=1);

/**
 * Controlador API para gestión de archivos adjuntos (`Archivo`).
 *
 * Centraliza subida, listado, descarga y manejo de metadatos de archivos.
 * Implementa almacenamiento en disco privado y cálculo de hash para integridad.
 */

namespace App\Http\Controllers\API;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreArchivoRequest;
use App\Http\Requests\UpdateArchivoRequest;
use App\Http\Resources\ArchivoResource;
use App\Models\Archivo;
use App\Services\ArchivoService;
use App\Traits\HasCacheableQueries;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use OpenApi\Attributes as OA;

class ArchivoController extends Controller
{
    use HasCacheableQueries;

    /** @var array<int, string> */
    protected array $cacheTags = ['archivos', 'documentos'];
    protected int $cacheTTL = 1800; // 30 minutos

    public function __construct(
        private readonly ArchivoService $archivoService
    ) {
        $this->middleware('auth:sanctum');
    }

    /**
     * Display a listing of the resource.
     */
    #[OA\Get(
        path: '/api/archivos',
        summary: 'Listar archivos',
        description: 'Obtiene un listado paginado de archivos adjuntos',
        security: [['sanctum' => []]],
        tags: ['Archivos'],
        parameters: [
            new OA\Parameter(
                name: 'per_page',
                description: 'Cantidad de registros por página',
                in: 'query',
                required: false,
                schema: new OA\Schema(type: 'integer', default: 15)
            ),
            new OA\Parameter(
                name: 'entidad_tipo',
                description: 'Filtrar por tipo de entidad',
                in: 'query',
                required: false,
                schema: new OA\Schema(type: 'string')
            ),
            new OA\Parameter(
                name: 'entidad_id',
                description: 'Filtrar por ID de entidad',
                in: 'query',
                required: false,
                schema: new OA\Schema(type: 'integer')
            ),
            new OA\Parameter(
                name: 'categoria',
                description: 'Filtrar por categoría',
                in: 'query',
                required: false,
                schema: new OA\Schema(type: 'string')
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
        $this->authorize('viewAny', Archivo::class);

        $cacheKey = $this->generateCacheKey('archivos.index', $request->only(['entidad_tipo', 'entidad_id', 'categoria', 'page', 'per_page']));

        return $this->getCached($cacheKey, function () use ($request) {
            $perPage = $request->input('per_page', 15);

            $query = Archivo::with(['empresa', 'usuario'])
                ->activos()
                ->noEliminados();

            if ($request->filled('entidad_tipo')) {
                $query->entidadTipo($request->entidad_tipo);
            }

            if ($request->filled('entidad_id')) {
                $query->where('entidad_id', $request->entidad_id);
            }

            if ($request->filled('categoria')) {
                $query->categoria($request->categoria);
            }

            $archivos = $query->orderBy('id', 'desc')->paginate($perPage);

            return ArchivoResource::collection($archivos);
        });
    }

    /**
     * Store a newly created resource in storage.
     */
    #[OA\Post(
        path: '/api/archivos',
        summary: 'Subir archivo',
        description: 'Sube un nuevo archivo y lo asocia a una entidad',
        security: [['sanctum' => []]],
        tags: ['Archivos'],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\MediaType(
                mediaType: 'multipart/form-data',
                schema: new OA\Schema(
                    required: ['archivo', 'entidad_tipo', 'entidad_id'],
                    properties: [
                        new OA\Property(property: 'archivo', type: 'string', format: 'binary'),
                        new OA\Property(property: 'entidad_tipo', type: 'string', example: 'App\\Models\\Producto'),
                        new OA\Property(property: 'entidad_id', type: 'integer', example: 1),
                        new OA\Property(property: 'categoria', type: 'string', example: 'imagen'),
                    ]
                )
            )
        ),
        responses: [
            new OA\Response(
                response: 201,
                description: 'Archivo subido exitosamente',
                content: new OA\JsonContent(
                    properties: [
                        new OA\Property(property: 'message', type: 'string'),
                        new OA\Property(property: 'data', type: 'object')
                    ]
                )
            )
        ]
    )]
    public function store(StoreArchivoRequest $request): ArchivoResource|JsonResponse
    {
        $this->authorize('create', Archivo::class);

        $file = $request->file('archivo');
        if (!$file instanceof UploadedFile) {
            return response()->json(['message' => 'Archivo inválido'], 422);
        }

        try {
            $user = auth('sanctum')->user();
            $archivo = $this->archivoService->subir(
                $file,
                $request->validated(),
                (int) ($user->empresa_id ?? 0),
                (int) (auth('sanctum')->id() ?? 0)
            );
            $this->clearCache();

            return (new ArchivoResource($archivo))
                ->additional(['message' => 'Archivo subido exitosamente']);

        } catch (\Exception $e) {
            if ($e instanceof \App\Exceptions\DomainException || $e instanceof \Illuminate\Validation\ValidationException || $e instanceof \Illuminate\Auth\Access\AuthorizationException || $e instanceof \Illuminate\Auth\AuthenticationException || $e instanceof \Illuminate\Database\Eloquent\ModelNotFoundException || $e instanceof \Symfony\Component\HttpKernel\Exception\HttpExceptionInterface) {
                throw $e;
            }
            return response()->json([
                'message' => 'Error al subir archivo',
                'error' => config('app.debug') ? $e->getMessage() : 'Error interno del servidor'
            ], 500);
        }
    }

    /**
     * Display the specified resource.
     */
    #[OA\Get(
        path: '/api/archivos/{archivo}',
        summary: 'Obtener archivo específico',
        description: 'Obtiene los metadatos de un archivo',
        security: [['sanctum' => []]],
        tags: ['Archivos'],
        parameters: [
            new OA\Parameter(
                name: 'archivo',
                description: 'ID del archivo',
                in: 'path',
                required: true,
                schema: new OA\Schema(type: 'integer')
            )
        ],
        responses: [
            new OA\Response(
                response: 200,
                description: 'Archivo obtenido exitosamente'
            )
        ]
    )]
    public function show(string $id): ArchivoResource
    {
        $archivo = Archivo::with(['empresa', 'usuario'])->findOrFail($id);
        $this->authorize('view', $archivo);

        $cacheKey = $this->generateCacheKey("archivos.show.{$id}");

        return $this->getCached($cacheKey, function () use ($archivo) {
            return new ArchivoResource($archivo);
        });
    }

    /**
     * Download the specified resource.
     */
    #[OA\Get(
        path: '/api/archivos/{id}/descargar',
        summary: 'Descargar archivo',
        description: 'Descarga el archivo físico',
        security: [['sanctum' => []]],
        tags: ['Archivos'],
        parameters: [
            new OA\Parameter(
                name: 'id',
                description: 'ID del archivo',
                in: 'path',
                required: true,
                schema: new OA\Schema(type: 'integer')
            )
        ],
        responses: [
            new OA\Response(
                response: 200,
                description: 'Archivo descargado',
                content: new OA\MediaType(mediaType: 'application/octet-stream')
            )
        ]
    )]
    public function descargar(string $id): \Symfony\Component\HttpFoundation\BinaryFileResponse|JsonResponse
    {
        $archivo = Archivo::findOrFail($id);
        $this->authorize('view', $archivo);

        if (!Storage::disk('private')->exists($archivo->ruta)) {
            return response()->json([
                'message' => 'Archivo no encontrado en el almacenamiento'
            ], 404);
        }

        $rutaCompleta = Storage::disk('private')->path($archivo->ruta);
        return response()->download($rutaCompleta, $archivo->nombre_original);
    }

    /**
     * Update the specified resource in storage.
     */
    #[OA\Put(
        path: '/api/archivos/{archivo}',
        summary: 'Actualizar metadatos de archivo',
        description: 'Actualiza la categoría u otros metadatos',
        security: [['sanctum' => []]],
        tags: ['Archivos'],
        parameters: [
            new OA\Parameter(
                name: 'archivo',
                description: 'ID del archivo',
                in: 'path',
                required: true,
                schema: new OA\Schema(type: 'integer')
            )
        ],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                properties: [
                    new OA\Property(property: 'categoria', type: 'string')
                ]
            )
        ),
        responses: [
            new OA\Response(
                response: 200,
                description: 'Archivo actualizado exitosamente'
            )
        ]
    )]
    public function update(UpdateArchivoRequest $request, string $id): ArchivoResource|JsonResponse
    {
        $archivo = Archivo::findOrFail($id);
        $this->authorize('update', $archivo);

        try {
            $archivoActualizado = $this->archivoService->actualizar($archivo, $request->validated());
            $this->clearCache();

            return (new ArchivoResource($archivoActualizado))
                ->additional(['message' => 'Archivo actualizado exitosamente']);

        } catch (\Exception $e) {
            if ($e instanceof \App\Exceptions\DomainException || $e instanceof \Illuminate\Validation\ValidationException || $e instanceof \Illuminate\Auth\Access\AuthorizationException || $e instanceof \Illuminate\Auth\AuthenticationException || $e instanceof \Illuminate\Database\Eloquent\ModelNotFoundException || $e instanceof \Symfony\Component\HttpKernel\Exception\HttpExceptionInterface) {
                throw $e;
            }
            return response()->json([
                'message' => 'Error al actualizar archivo',
                'error' => config('app.debug') ? $e->getMessage() : 'Error interno del servidor'
            ], 500);
        }
    }

    /**
     * Remove the specified resource from storage.
     */
    #[OA\Delete(
        path: '/api/archivos/{archivo}',
        summary: 'Eliminar archivo',
        description: 'Elimina el archivo del sistema',
        security: [['sanctum' => []]],
        tags: ['Archivos'],
        parameters: [
            new OA\Parameter(
                name: 'archivo',
                description: 'ID del archivo',
                in: 'path',
                required: true,
                schema: new OA\Schema(type: 'integer')
            )
        ],
        responses: [
            new OA\Response(
                response: 200,
                description: 'Archivo eliminado exitosamente'
            )
        ]
    )]
    public function destroy(string $id): JsonResponse
    {
        $archivo = Archivo::findOrFail($id);
        $this->authorize('delete', $archivo);

        try {
            $this->archivoService->eliminar($archivo);
            $this->clearCache();

            return response()->json([
                'message' => 'Archivo eliminado exitosamente'
            ]);

        } catch (\Exception $e) {
            if ($e instanceof \App\Exceptions\DomainException || $e instanceof \Illuminate\Validation\ValidationException || $e instanceof \Illuminate\Auth\Access\AuthorizationException || $e instanceof \Illuminate\Auth\AuthenticationException || $e instanceof \Illuminate\Database\Eloquent\ModelNotFoundException || $e instanceof \Symfony\Component\HttpKernel\Exception\HttpExceptionInterface) {
                throw $e;
            }
            return response()->json([
                'message' => 'Error al eliminar archivo',
                'error' => config('app.debug') ? $e->getMessage() : 'Error interno del servidor'
            ], 500);
        }
    }
}
