<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreUrlShortenerRequest;
use App\Http\Requests\UpdateUrlShortenerRequest;
use App\Http\Resources\UrlShortenerResource;
use App\Models\UrlShortener;
use App\Services\UrlShortenerService;
use App\Traits\HasCacheableQueries;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\ValidationException;
use OpenApi\Attributes as OA;

/**
 * Controlador para gestión de URLs acortadas
 *
 * @author Jeremy Arias Solano <deadmooncr@gmail.com>
 * @copyright 2025 Senselab
 */

#[OA\Tag(
    name: 'URL Shortener',
    description: 'Servicio de acortamiento de URLs para compartir enlaces'
)]
class UrlShortenerController extends Controller
{
    use HasCacheableQueries;

    /** @var array<int, string> */
    protected array $cacheTags = ['url-shortener', 'urls'];
    protected int $cacheTTL = 1800; // 30 minutos - URLs dinámicas por clicks

    public function __construct(
        private readonly UrlShortenerService $service
    ) {
    }

    /**
     * Display a listing of the resource.
     */
        #[OA\Get(
        path: '/api/url-shortener',
        summary: 'Listar URLs acortadas',
        security: [['sanctum' => []]],
        tags: ['URL Shortener'],
        responses: [
            new OA\Response(response: 200, description: 'Operación exitosa'),
        ]
    )]

    public function index(Request $request): AnonymousResourceCollection
    {
        $this->authorize('viewAny', UrlShortener::class);

        $cacheKey = $this->getCacheKey('index', [
            'empresa_id' => $request->input('empresa_id'),
            'usuario_id' => $request->input('usuario_id'),
            'activo' => $request->input('activo'),
            'no_expirados' => $request->input('no_expirados'),
            'per_page' => $request->input('per_page', 15)
        ]);

        $urls = $this->cacheQueryIfEnabled($cacheKey, fn () => $this->service->listar(
            $request->only(['empresa_id', 'usuario_id', 'activo', 'no_expirados']),
            (int) $request->input('per_page', 15)
        ));

        return UrlShortenerResource::collection($urls);
    }

    /**
     * Store a newly created resource in storage.
     */
        #[OA\Post(
        path: '/api/url-shortener',
        summary: 'Crear URL corta',
        security: [['sanctum' => []]],
        tags: ['URL Shortener'],
        responses: [
            new OA\Response(response: 201, description: 'Recurso creado'),
            new OA\Response(response: 422, description: 'Error de validación'),
        ]
    )]

    public function store(StoreUrlShortenerRequest $request): JsonResponse
    {
        $this->authorize('create', UrlShortener::class);

        try {
            $urlShortener = $this->service->crear($request->validated());

            $this->flushCache();

            return response()->json([
                'success' => true,
                'message' => 'URL acortada creada exitosamente',
                'data' => new UrlShortenerResource($urlShortener)
            ], 201);
        } catch (ValidationException $e) {
            return response()->json([
                'success' => false,
                'message' => 'Error de validación',
                'errors' => $e->errors()
            ], 422);
        } catch (\Exception $e) {
            if ($e instanceof \App\Exceptions\DomainException || $e instanceof \Illuminate\Auth\Access\AuthorizationException || $e instanceof \Illuminate\Auth\AuthenticationException || $e instanceof \Illuminate\Database\Eloquent\ModelNotFoundException || $e instanceof \Symfony\Component\HttpKernel\Exception\HttpExceptionInterface) {
                throw $e;
            }
            return response()->json([
                'success' => false,
                'message' => 'Error al crear URL acortada',
                'error' => config('app.debug') ? $e->getMessage() : 'Error interno del servidor'
            ], 500);
        }
    }

    /**
     * Display the specified resource.
     */
        #[OA\Get(
        path: '/api/url-shortener/{id}',
        summary: 'Obtener URL corta',
        security: [['sanctum' => []]],
        tags: ['URL Shortener'],
        parameters: [
            new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Operación exitosa'),
            new OA\Response(response: 404, description: 'No encontrado'),
        ]
    )]

    public function show(string $id): JsonResponse
    {
        try {
            $url = $this->service->obtener($id);

            $this->authorize('view', $url);

            return response()->json([
                'success' => true,
                'data' => new UrlShortenerResource($url)
            ]);
        } catch (\Exception $e) {
            if ($e instanceof \App\Exceptions\DomainException || $e instanceof \Illuminate\Validation\ValidationException || $e instanceof \Illuminate\Auth\Access\AuthorizationException || $e instanceof \Illuminate\Auth\AuthenticationException || $e instanceof \Illuminate\Database\Eloquent\ModelNotFoundException || $e instanceof \Symfony\Component\HttpKernel\Exception\HttpExceptionInterface) {
                throw $e;
            }
            return response()->json([
                'success' => false,
                'message' => 'URL no encontrada',
                'error' => config('app.debug') ? $e->getMessage() : 'Error interno del servidor'
            ], 404);
        }
    }

    /**
     * Update the specified resource in storage.
     */
    #[OA\Put(
        path: '/api/url-shortener/{id}',
        summary: 'Actualizar URL corta',
        security: [['sanctum' => []]],
        tags: ['URL Shortener'],
        parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))],
        responses: [
            new OA\Response(response: 200, description: 'URL actualizada'),
            new OA\Response(response: 404, description: 'No encontrada'),
            new OA\Response(response: 422, description: 'Error de validación'),
        ]
    )]
    public function update(UpdateUrlShortenerRequest $request, string $id): JsonResponse
    {
        try {
            $url = $this->service->obtener($id);

            $this->authorize('update', $url);

            $url = $this->service->actualizar($url, $request->validated());

            $this->flushCache();

            return response()->json([
                'success' => true,
                'message' => 'URL actualizada exitosamente',
                'data' => new UrlShortenerResource($url)
            ]);
        } catch (ValidationException $e) {
            return response()->json([
                'success' => false,
                'message' => 'Error de validación',
                'errors' => $e->errors()
            ], 422);
        } catch (\Exception $e) {
            if ($e instanceof \App\Exceptions\DomainException || $e instanceof \Illuminate\Auth\Access\AuthorizationException || $e instanceof \Illuminate\Auth\AuthenticationException || $e instanceof \Illuminate\Database\Eloquent\ModelNotFoundException || $e instanceof \Symfony\Component\HttpKernel\Exception\HttpExceptionInterface) {
                throw $e;
            }
            return response()->json([
                'success' => false,
                'message' => 'Error al actualizar URL',
                'error' => config('app.debug') ? $e->getMessage() : 'Error interno del servidor'
            ], 500);
        }
    }

    /**
     * Remove the specified resource from storage.
     */
        #[OA\Delete(
        path: '/api/url-shortener/{id}',
        summary: 'Eliminar URL corta',
        security: [['sanctum' => []]],
        tags: ['URL Shortener'],
        parameters: [
            new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Operación exitosa'),
            new OA\Response(response: 404, description: 'No encontrado'),
        ]
    )]

    public function destroy(string $id): JsonResponse
    {
        try {
            $url = $this->service->obtener($id);

            $this->authorize('delete', $url);
            $this->service->eliminar($url);

            $this->flushCache();

            return response()->json([
                'success' => true,
                'message' => 'URL eliminada exitosamente'
            ]);
        } catch (\Exception $e) {
            if ($e instanceof \App\Exceptions\DomainException || $e instanceof \Illuminate\Validation\ValidationException || $e instanceof \Illuminate\Auth\Access\AuthorizationException || $e instanceof \Illuminate\Auth\AuthenticationException || $e instanceof \Illuminate\Database\Eloquent\ModelNotFoundException || $e instanceof \Symfony\Component\HttpKernel\Exception\HttpExceptionInterface) {
                throw $e;
            }
            return response()->json([
                'success' => false,
                'message' => 'Error al eliminar URL',
                'error' => config('app.debug') ? $e->getMessage() : 'Error interno del servidor'
            ], 500);
        }
    }

    /**
     * Redirigir usando el slug
     */
    public function redirect(string $slug): \Illuminate\Http\RedirectResponse|JsonResponse
    {
        try {
            $url = $this->service->resolveAndTrackRedirect($slug);

            return redirect($url->url_original);
        } catch (\Exception $e) {
            if ($e instanceof \App\Exceptions\DomainException || $e instanceof \Illuminate\Validation\ValidationException || $e instanceof \Illuminate\Auth\Access\AuthorizationException || $e instanceof \Illuminate\Auth\AuthenticationException || $e instanceof \Illuminate\Database\Eloquent\ModelNotFoundException || $e instanceof \Symfony\Component\HttpKernel\Exception\HttpExceptionInterface) {
                throw $e;
            }
            return response()->json([
                'success' => false,
                'message' => 'URL no encontrada o expirada'
            ], 404);
        }
    }

    /**
     * Obtener estadísticas de una URL
     */
    #[OA\Get(
        path: '/api/url-shortener/{id}/stats',
        summary: 'Estadísticas de clics de una URL corta',
        security: [['sanctum' => []]],
        tags: ['URL Shortener'],
        parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))],
        responses: [
            new OA\Response(response: 200, description: 'Estadísticas obtenidas'),
            new OA\Response(response: 404, description: 'No encontrada'),
        ]
    )]
    public function stats(string $id): JsonResponse
    {
        try {
            return response()->json([
                'success' => true,
                'data' => $this->service->obtenerEstadisticas($id),
            ]);
        } catch (\Exception $e) {
            if ($e instanceof \App\Exceptions\DomainException || $e instanceof \Illuminate\Validation\ValidationException || $e instanceof \Illuminate\Auth\Access\AuthorizationException || $e instanceof \Illuminate\Auth\AuthenticationException || $e instanceof \Illuminate\Database\Eloquent\ModelNotFoundException || $e instanceof \Symfony\Component\HttpKernel\Exception\HttpExceptionInterface) {
                throw $e;
            }
            return response()->json([
                'success' => false,
                'message' => 'URL no encontrada',
                'error' => config('app.debug') ? $e->getMessage() : 'Error interno del servidor'
            ], 404);
        }
    }
}
