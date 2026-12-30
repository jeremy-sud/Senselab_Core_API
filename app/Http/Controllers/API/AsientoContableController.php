<?php

declare(strict_types=1);

namespace App\Http\Controllers\API;

use App\Exceptions\DomainException;
use App\Http\Controllers\Controller;
use App\Http\Requests\CierreContableAnualRequest;
use App\Http\Requests\RevaluacionCambiariaRequest;
use App\Http\Requests\ReversarAsientoContableRequest;
use App\Http\Requests\StoreAsientoContableRequest;
use App\Http\Requests\UpdateAsientoContableRequest;
use App\Http\Resources\AsientoContableResource;
use App\Models\AsientoContable;
use App\Services\AsientoContableService;
use App\Services\Contabilidad\CierreContableAnualService;
use App\Services\Contabilidad\RevaluacionCambiariaService;
use App\Traits\HasEmpresaContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use OpenApi\Attributes as OA;

/**
 * AsientoContableController - Versión Refactorizada (FASE 4.2)
 *
 * Controlador simplificado usando Service Layer Pattern
 * Reducción de líneas: 719 → ~200 (-72%)
 *
 * Refactorización completada: 13 de febrero de 2026
 */
class AsientoContableController extends Controller
{
    use HasEmpresaContext;

    public function __construct(
        private AsientoContableService $asientoService,
        private ?CierreContableAnualService $cierreAnualService = null,
        private ?RevaluacionCambiariaService $revaluacionCambiariaService = null,
    ) {
    }

    /**
     * GET /api/asientos-contables
     * Listar asientos contables con paginación y filtros
     */
    #[OA\Get(
        path: '/api/asientos-contables',
        summary: 'Listar asientos contables',
        description: 'Obtiene listado paginado de asientos con filtros por estado, fechas y cuenta contable',
        security: [['sanctum' => []]],
        tags: ['Contabilidad'],
        responses: [
            new OA\Response(response: 200, description: 'Operación exitosa'),
            new OA\Response(response: 401, description: 'No autenticado'),
            new OA\Response(response: 403, description: 'No autorizado')
        ]
    )]
    public function index(Request $request): AnonymousResourceCollection
    {
        $this->authorize('viewAny', AsientoContable::class);
        $this->resolveEmpresaOrFail($request->input('empresa_id'));

        $perPage = (int) $request->input('per_page', 15);

        $asientos = match (true) {
            $request->filled('estado')
                => $this->asientoService->porEstado($request->input('estado'), $perPage),

            $request->filled(['desde', 'hasta'])
                => $this->asientoService->entreFechas(
                    new \DateTime($request->input('desde')),
                    new \DateTime($request->input('hasta')),
                    $perPage
                ),

            $request->filled('cuenta_contable_id')
                => $this->asientoService->porCuenta((int) $request->input('cuenta_contable_id'), $perPage),

            default => $this->asientoService->listar($perPage)
        };

        return AsientoContableResource::collection($asientos);
    }

    /**
     * POST /api/asientos-contables
     * Crear nuevo asiento contable
     */
    #[OA\Post(
        path: '/api/asientos-contables',
        summary: 'Crear asiento contable',
        description: 'Registra un nuevo asiento contable con detalles. El debe debe ser igual al haber',
        security: [['sanctum' => []]],
        tags: ['Contabilidad'],
        responses: [
            new OA\Response(response: 201, description: 'Recurso creado exitosamente'),
            new OA\Response(response: 401, description: 'No autenticado'),
            new OA\Response(response: 422, description: 'Error de validación')
        ]
    )]
    public function store(StoreAsientoContableRequest $request): JsonResponse
    {
        $this->authorize('create', AsientoContable::class);

        try {
            $asiento = $this->asientoService->crear($request->validated());

            return response()->json([
                'message' => 'Asiento contable creado exitosamente',
                'data' => AsientoContableResource::make($asiento)->resolve()
            ], 201);
        } catch (DomainException $e) {
            return response()->json([
                'message' => $e->getMessage(),
            ], $e->getHttpStatusCode());
        } catch (\Throwable $e) {
            return response()->json([
                'message' => 'Error al crear asiento contable',
                'error' => config('app.debug') ? $e->getMessage() : 'Error interno del servidor'
            ], 422);
        }
    }

    /**
     * GET /api/asientos-contables/{id}
     * Obtener detalle de un asiento
     */
    #[OA\Get(
        path: '/api/asientos-contables/{asientos_contable}',
        summary: 'Obtener asiento contable',
        description: 'Retorna los datos completos de un asiento con sus detalles y cuentas',
        security: [['sanctum' => []]],
        tags: ['Contabilidad'],
        responses: [
            new OA\Response(response: 200, description: 'Operación exitosa'),
            new OA\Response(response: 401, description: 'No autenticado'),
            new OA\Response(response: 403, description: 'No autorizado')
        ]
    )]
    public function show(int $id): JsonResponse
    {
        $asiento = $this->asientoService->obtener($id);

        if (!$asiento) {
            return response()->json(['message' => 'Asiento no encontrado'], 404);
        }

        $this->authorize('view', $asiento);
        $this->assertEmpresa($asiento);

        return response()->json(AsientoContableResource::make($asiento)->resolve());
    }

    /**
     * PUT /api/asientos-contables/{id}
     * Actualizar asiento contable
     */
    #[OA\Put(
        path: '/api/asientos-contables/{asientos_contable}',
        summary: 'Actualizar asiento contable',
        description: 'Modifica un asiento existente. No permite modificar asientos mayorizados',
        security: [['sanctum' => []]],
        tags: ['Contabilidad'],
        responses: [
            new OA\Response(response: 200, description: 'Recurso actualizado exitosamente'),
            new OA\Response(response: 401, description: 'No autenticado'),
            new OA\Response(response: 404, description: 'Recurso no encontrado'),
            new OA\Response(response: 409, description: 'Asiento mayorizado o período cerrado (inmutable)'),
            new OA\Response(response: 422, description: 'Error de validación')
        ]
    )]
    public function update(UpdateAsientoContableRequest $request, int $id): JsonResponse
    {
        $asiento = $this->asientoService->obtener($id);

        if (!$asiento) {
            return response()->json(['message' => 'Asiento no encontrado'], 404);
        }

        $this->authorize('update', $asiento);
        $this->assertEmpresa($asiento);

        try {
            $asiento = $this->asientoService->actualizar($asiento, $request->validated());

            return response()->json([
                'message' => 'Asiento actualizado exitosamente',
                'data' => AsientoContableResource::make($asiento)->resolve()
            ]);
        } catch (DomainException $e) {
            return response()->json([
                'message' => $e->getMessage(),
            ], $e->getHttpStatusCode());
        } catch (\Throwable $e) {
            return response()->json([
                'message' => 'Error al actualizar asiento',
                'error' => config('app.debug') ? $e->getMessage() : 'Error interno del servidor'
            ], 422);
        }
    }

    /**
     * DELETE /api/asientos-contables/{id}
     * Eliminar asiento contable (soft delete)
     */
    #[OA\Delete(
        path: '/api/asientos-contables/{asientos_contable}',
        summary: 'Eliminar asiento contable',
        description: 'Realiza soft delete del asiento. No permite eliminar asientos mayorizados',
        security: [['sanctum' => []]],
        tags: ['Contabilidad'],
        responses: [
            new OA\Response(response: 200, description: 'Recurso eliminado exitosamente'),
            new OA\Response(response: 401, description: 'No autenticado'),
            new OA\Response(response: 404, description: 'Recurso no encontrado'),
            new OA\Response(response: 409, description: 'Asiento mayorizado o período cerrado (inmutable)')
        ]
    )]
    public function destroy(int $id): JsonResponse
    {
        $asiento = $this->asientoService->obtener($id);

        if (!$asiento) {
            return response()->json(['message' => 'Asiento no encontrado'], 404);
        }

        $this->authorize('delete', $asiento);
        $this->assertEmpresa($asiento);

        try {
            $this->asientoService->eliminar($asiento);

            return response()->json(['message' => 'Asiento eliminado exitosamente']);
        } catch (DomainException $e) {
            return response()->json([
                'message' => $e->getMessage(),
            ], $e->getHttpStatusCode());
        } catch (\Throwable $e) {
            return response()->json([
                'message' => 'Error al eliminar asiento',
                'error' => config('app.debug') ? $e->getMessage() : 'Error interno del servidor'
            ], 500);
        }
    }

    #[OA\Post(
        path: '/api/asientos-contables/{id}/mayorizar',
        operationId: 'mayorizarAsientoContable',
        summary: 'Mayorizar asiento contable',
        description: 'Valida el balanceo en partida doble y marca el asiento como Mayorizado.',
        security: [['sanctum' => []]],
        tags: ['Contabilidad'],
        parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))],
        responses: [
            new OA\Response(response: 200, description: 'Asiento mayorizado exitosamente'),
            new OA\Response(response: 404, description: 'Asiento no encontrado'),
            new OA\Response(response: 422, description: 'Asiento desbalanceado o ya mayorizado'),
        ]
    )]
    public function mayorizar(int $id): JsonResponse
    {
        $asiento = $this->asientoService->obtener($id);

        if (!$asiento) {
            return response()->json(['message' => 'Asiento no encontrado'], 404);
        }

        $this->authorize('update', $asiento);
        $this->assertEmpresa($asiento);

        $mayorizado = $this->asientoService->mayorizar($asiento);

        return response()->json([
            'message' => 'Asiento mayorizado exitosamente',
            'data' => AsientoContableResource::make($mayorizado)->resolve(),
        ]);
    }

    #[OA\Post(
        path: '/api/asientos-contables/{id}/reversar',
        operationId: 'reversarAsientoContable',
        summary: 'Reversar asiento contable mayorizado',
        description: 'Genera un contra-asiento contable balanceado (debe ↔ haber invertidos) que anula el efecto en libros de un asiento mayorizado.',
        security: [['sanctum' => []]],
        tags: ['Contabilidad'],
        parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))],
        requestBody: new OA\RequestBody(
            required: false,
            content: new OA\JsonContent(
                properties: [
                    new OA\Property(property: 'motivo', type: 'string', maxLength: 255, nullable: true),
                    new OA\Property(property: 'fecha_reverso', type: 'string', format: 'date', nullable: true),
                ]
            )
        ),
        responses: [
            new OA\Response(response: 201, description: 'Contra-asiento de reverso creado exitosamente'),
            new OA\Response(response: 404, description: 'Asiento no encontrado'),
            new OA\Response(response: 409, description: 'Asiento no mayorizado, ya reversado o período cerrado'),
        ]
    )]
    public function reversar(ReversarAsientoContableRequest $request, int $id): JsonResponse
    {
        $asiento = $this->asientoService->obtener($id);

        if (!$asiento) {
            return response()->json(['message' => 'Asiento no encontrado'], 404);
        }

        $this->authorize('update', $asiento);
        $this->assertEmpresa($asiento);

        $validated = $request->validated();

        $reverso = $this->asientoService->reversar(
            $asiento,
            isset($validated['motivo']) ? (string) $validated['motivo'] : null,
            isset($validated['fecha_reverso']) ? (string) $validated['fecha_reverso'] : null
        );

        return response()->json([
            'message' => 'Contra-asiento de reverso emitido exitosamente',
            'data' => AsientoContableResource::make($reverso)->resolve(),
        ], 201);
    }

    #[OA\Get(
        path: '/api/asientos-contables/{id}/validar',
        operationId: 'validarAsientoContable',
        summary: 'Validar balanceo de asiento contable',
        description: 'Verifica si total_debe y total_haber cumplen partida doble exacta.',
        security: [['sanctum' => []]],
        tags: ['Contabilidad'],
        parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))],
        responses: [
            new OA\Response(response: 200, description: 'Resultado de validación de balanceo'),
            new OA\Response(response: 404, description: 'Asiento no encontrado'),
        ]
    )]
    public function validar(int $id): JsonResponse
    {
        $asiento = $this->asientoService->obtener($id);

        if (!$asiento) {
            return response()->json(['message' => 'Asiento no encontrado'], 404);
        }

        $this->authorize('view', $asiento);
        $this->assertEmpresa($asiento);

        $balanceado = $this->asientoService->validarBalanceo($asiento);

        return response()->json([
            'data' => [
                'asiento_id' => $asiento->id,
                'balanceado' => $balanceado,
                'total_debe' => (float) $asiento->total_debe,
                'total_haber' => (float) $asiento->total_haber,
                'diferencia' => round((float) $asiento->total_debe - (float) $asiento->total_haber, 2),
                'estado' => $asiento->estado,
            ],
        ]);
    }

    #[OA\Post(
        path: '/api/asientos-contables/cierre-anual',
        operationId: 'ejecutarCierreContableAnual',
        summary: 'Ejecutar cierre contable anual automatizado',
        description: 'Salda cuentas nominales (Ingresos, Costos, Gastos) del ejercicio fiscal contra Resultados Acumulados y cierra el período en configuraciones.',
        security: [['sanctum' => []]],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['anio'],
                properties: [
                    new OA\Property(property: 'anio', type: 'integer', example: 2026),
                    new OA\Property(property: 'cuenta_resultados_acumulados_id', type: 'integer', nullable: true),
                    new OA\Property(property: 'cerrar_periodo', type: 'boolean', default: true),
                    new OA\Property(property: 'preview', type: 'boolean', default: false),
                ]
            )
        ),
        tags: ['Contabilidad'],
        responses: [
            new OA\Response(response: 200, description: 'Vista previa de cierre anual calculada'),
            new OA\Response(response: 201, description: 'Asiento de cierre contable anual mayorizado exitosamente'),
            new OA\Response(response: 409, description: 'El período fiscal ya se encuentra cerrado'),
            new OA\Response(response: 422, description: 'Error de validación o configuración contable'),
        ]
    )]
    public function cierreAnual(CierreContableAnualRequest $request): JsonResponse
    {
        $this->authorize('create', AsientoContable::class);
        $empresaId = $this->resolveEmpresaOrFail();
        $validated = $request->validated();
        $preview = (bool) ($validated['preview'] ?? false);

        $service = $this->cierreAnualService ?? app(CierreContableAnualService::class);

        $resultado = $service->ejecutarCierreAnual(
            $empresaId,
            (int) $validated['anio'],
            isset($validated['cuenta_resultados_acumulados_id']) ? (int) $validated['cuenta_resultados_acumulados_id'] : null,
            (bool) ($validated['cerrar_periodo'] ?? true),
            $preview,
            $this->authenticatedUser($request)->id
        );

        return response()->json([
            'success' => true,
            'message' => $preview
                ? 'Vista previa de cierre contable anual calculada exitosamente'
                : 'Cierre contable anual ejecutado y mayorizado exitosamente',
            'data' => $resultado,
        ], $preview ? 200 : 201);
    }

    #[OA\Post(
        path: '/api/asientos-contables/revaluacion-cambiaria',
        operationId: 'ejecutarRevaluacionCambiariaNic21',
        summary: 'Ejecutar revaluación cambiaria NIC 21 (USD/EUR)',
        description: 'Calcula el diferencial cambiario sobre partidas monetarias abiertas (CxC, CxP, Bancos) al tipo de cambio de cierre y opcionalmente contabiliza el asiento automático.',
        security: [['sanctum' => []]],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['fecha_corte'],
                properties: [
                    new OA\Property(property: 'fecha_corte', type: 'string', format: 'date', example: '2026-12-31'),
                    new OA\Property(property: 'moneda', type: 'string', enum: ['USD', 'EUR'], default: 'USD'),
                    new OA\Property(property: 'tipo_cambio_cierre', type: 'number', nullable: true),
                    new OA\Property(property: 'cuenta_ganancia_cambiaria_id', type: 'integer', nullable: true),
                    new OA\Property(property: 'cuenta_perdida_cambiaria_id', type: 'integer', nullable: true),
                    new OA\Property(property: 'cuenta_contrapartida_activo_id', type: 'integer', nullable: true),
                    new OA\Property(property: 'cuenta_contrapartida_pasivo_id', type: 'integer', nullable: true),
                    new OA\Property(property: 'preview', type: 'boolean', default: true),
                ]
            )
        ),
        tags: ['Contabilidad'],
        responses: [
            new OA\Response(response: 200, description: 'Vista previa de revaluación cambiaria NIC 21'),
            new OA\Response(response: 201, description: 'Asiento de revaluación cambiaria mayorizado exitosamente'),
            new OA\Response(response: 422, description: 'Tipo de cambio o cuentas contables faltantes'),
        ]
    )]
    public function revaluacionCambiaria(RevaluacionCambiariaRequest $request): JsonResponse
    {
        $this->authorize('create', AsientoContable::class);
        $empresaId = $this->resolveEmpresaOrFail();
        $validated = $request->validated();
        $preview = (bool) ($validated['preview'] ?? true);

        $service = $this->revaluacionCambiariaService ?? app(RevaluacionCambiariaService::class);
        $resultado = $service->ejecutarRevaluacion(
            $empresaId,
            $validated,
            $this->authenticatedUser($request)->id
        );

        return response()->json([
            'success' => true,
            'message' => $preview
                ? 'Simulación de revaluación cambiaria NIC 21 calculada exitosamente'
                : 'Revaluación cambiaria NIC 21 contabilizada exitosamente',
            'data' => $resultado,
        ], $preview ? 200 : 201);
    }
}
