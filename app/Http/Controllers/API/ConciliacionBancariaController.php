<?php

declare(strict_types=1);

namespace App\Http\Controllers\API;

use App\Http\Controllers\Controller;
use App\Models\Usuario;
use App\Services\ConciliacionBancariaService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use OpenApi\Attributes as OA;

/**
 * Controlador de Conciliación Bancaria SINPE / ACH (BNCR, BCR, BAC — FASE 26.4).
 */
class ConciliacionBancariaController extends Controller
{
    public function __construct(
        private readonly ConciliacionBancariaService $conciliacionService
    ) {}

    #[OA\Get(
        path: '/api/conciliaciones',
        operationId: 'listarConciliacionesBancarias',
        summary: 'Listar historial de conciliaciones bancarias del inquilino',
        security: [['sanctum' => []]],
        tags: ['Conciliación Bancaria'],
        parameters: [
            new OA\Parameter(name: 'cuenta_bancaria_id', in: 'query', required: false, schema: new OA\Schema(type: 'integer')),
            new OA\Parameter(name: 'per_page', in: 'query', required: false, schema: new OA\Schema(type: 'integer', default: 15)),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Listado paginado de conciliaciones bancarias'),
            new OA\Response(response: 403, description: 'Sin permiso ver-asientos_contables'),
        ]
    )]
    public function index(Request $request): JsonResponse
    {
        /** @var Usuario $user */
        $user = $request->user();
        $cuentaId = $request->filled('cuenta_bancaria_id') ? (int) $request->query('cuenta_bancaria_id') : null;
        $perPage = (int) $request->query('per_page', 15);

        return response()->json([
            'success' => true,
            'data' => $this->conciliacionService->listar((int) $user->empresa_id, $cuentaId, $perPage),
        ]);
    }

    #[OA\Get(
        path: '/api/conciliaciones/{id}',
        operationId: 'obtenerConciliacionBancaria',
        summary: 'Obtener detalle de una conciliación bancaria',
        security: [['sanctum' => []]],
        tags: ['Conciliación Bancaria'],
        parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))],
        responses: [
            new OA\Response(response: 200, description: 'Detalle de la conciliación bancaria'),
            new OA\Response(response: 404, description: 'No encontrada'),
        ]
    )]
    public function show(Request $request, int $id): JsonResponse
    {
        /** @var Usuario $user */
        $user = $request->user();

        return response()->json([
            'success' => true,
            'data' => $this->conciliacionService->obtener((int) $user->empresa_id, $id),
        ]);
    }

    #[OA\Get(
        path: '/api/conciliaciones/cuenta/{cuentaBancariaId}/pendientes',
        operationId: 'listarMovimientosPendientesConciliacion',
        summary: 'Listar movimientos bancarios pendientes de conciliar para una cuenta',
        security: [['sanctum' => []]],
        tags: ['Conciliación Bancaria'],
        parameters: [new OA\Parameter(name: 'cuentaBancariaId', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))],
        responses: [
            new OA\Response(response: 200, description: 'Movimientos pendientes de conciliación'),
            new OA\Response(response: 404, description: 'Cuenta bancaria no encontrada'),
        ]
    )]
    public function pendientes(Request $request, int $cuentaBancariaId): JsonResponse
    {
        /** @var Usuario $user */
        $user = $request->user();

        return response()->json([
            'success' => true,
            'data' => $this->conciliacionService->pendientes((int) $user->empresa_id, $cuentaBancariaId),
        ]);
    }

    #[OA\Post(
        path: '/api/conciliaciones/importar-extracto',
        operationId: 'importarExtractoBancario',
        summary: 'Importar extracto CSV de BNCR, BCR, BAC o SINPE/ACH con deduplicación',
        security: [['sanctum' => []]],
        tags: ['Conciliación Bancaria'],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['cuenta_bancaria_id', 'banco', 'csv_content'],
                properties: [
                    new OA\Property(property: 'cuenta_bancaria_id', type: 'integer', example: 1),
                    new OA\Property(property: 'banco', type: 'string', enum: ['BNCR', 'BCR', 'BAC', 'SINPE', 'OTRO'], example: 'BAC'),
                    new OA\Property(property: 'csv_content', type: 'string', example: "fecha,referencia,descripcion,credito,debito\n28/11/2026,SINPE-998877,Pago Cliente,150000.00,0"),
                ]
            )
        ),
        responses: [
            new OA\Response(response: 201, description: 'Extracto importado exitosamente'),
            new OA\Response(response: 422, description: 'Validación fallida'),
        ]
    )]
    public function importarExtracto(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'cuenta_bancaria_id' => ['required', 'integer', 'exists:cuentas_bancarias,id'],
            'banco' => ['required', 'in:BNCR,BCR,BAC,SINPE,OTRO'],
            'csv_content' => ['required', 'string', 'min:5'],
        ]);

        /** @var Usuario $user */
        $user = $request->user();

        $resultado = $this->conciliacionService->importarExtractoCsv(
            (int) $user->empresa_id,
            (int) $validated['cuenta_bancaria_id'],
            (string) $validated['banco'],
            (string) $validated['csv_content']
        );

        return response()->json([
            'success' => true,
            'message' => 'Extracto bancario importado correctamente.',
            'data' => $resultado,
        ], 201);
    }

    #[OA\Post(
        path: '/api/conciliaciones/ejecutar',
        operationId: 'ejecutarConciliacionBancaria',
        summary: 'Ejecutar conciliación bancaria 1:1 (SINPE/ACH) por comprobante y monto',
        security: [['sanctum' => []]],
        tags: ['Conciliación Bancaria'],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['cuenta_bancaria_id', 'banco', 'saldo_banco', 'periodo_inicio', 'periodo_fin'],
                properties: [
                    new OA\Property(property: 'cuenta_bancaria_id', type: 'integer', example: 1),
                    new OA\Property(property: 'banco', type: 'string', enum: ['BNCR', 'BCR', 'BAC', 'SINPE', 'OTRO'], example: 'BNCR'),
                    new OA\Property(property: 'saldo_banco', type: 'number', format: 'decimal', example: 1500000.00),
                    new OA\Property(property: 'periodo_inicio', type: 'string', format: 'date', example: '2026-11-01'),
                    new OA\Property(property: 'periodo_fin', type: 'string', format: 'date', example: '2026-11-30'),
                    new OA\Property(property: 'csv_content', type: 'string', nullable: true),
                    new OA\Property(property: 'tolerancia_monto', type: 'number', default: 0.01),
                ]
            )
        ),
        responses: [
            new OA\Response(response: 201, description: 'Conciliación bancaria ejecutada y registrada'),
            new OA\Response(response: 422, description: 'Datos inválidos'),
        ]
    )]
    public function ejecutar(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'cuenta_bancaria_id' => ['required', 'integer', 'exists:cuentas_bancarias,id'],
            'banco' => ['required', 'in:BNCR,BCR,BAC,SINPE,OTRO'],
            'saldo_banco' => ['required', 'numeric'],
            'periodo_inicio' => ['required', 'date'],
            'periodo_fin' => ['required', 'date', 'after_or_equal:periodo_inicio'],
            'csv_content' => ['required_without:movimientos', 'nullable', 'string'],
            'movimientos' => ['required_without:csv_content', 'nullable', 'array'],
            'movimientos.*.fecha' => ['required_with:movimientos', 'string'],
            'movimientos.*.referencia' => ['nullable', 'string', 'max:100'],
            'movimientos.*.descripcion' => ['nullable', 'string', 'max:255'],
            'movimientos.*.tipo_movimiento' => ['nullable', 'string', 'max:40'],
            'movimientos.*.monto' => ['required_with:movimientos', 'numeric'],
            'tolerancia_monto' => ['nullable', 'numeric', 'min:0', 'max:100'],
        ]);

        /** @var Usuario $user */
        $user = $request->user();

        $resultado = $this->conciliacionService->ejecutarConciliacion(
            (int) $user->empresa_id,
            (int) $validated['cuenta_bancaria_id'],
            (string) $validated['banco'],
            isset($validated['csv_content']) ? (string) $validated['csv_content'] : null,
            isset($validated['movimientos']) && is_array($validated['movimientos']) ? array_values($validated['movimientos']) : null,
            (float) $validated['saldo_banco'],
            (string) $validated['periodo_inicio'],
            (string) $validated['periodo_fin'],
            (int) $user->id,
            isset($validated['tolerancia_monto']) ? (float) $validated['tolerancia_monto'] : 0.01
        );

        return response()->json([
            'success' => true,
            'message' => 'Conciliación bancaria ejecutada exitosamente.',
            'data' => $resultado,
        ], 201);
    }

    #[OA\Post(
        path: '/api/conciliaciones/movimientos/{movimientoId}/conciliar',
        operationId: 'conciliarMovimientoBancarioManual',
        summary: 'Conciliar manualmente un movimiento bancario pendiente',
        security: [['sanctum' => []]],
        tags: ['Conciliación Bancaria'],
        parameters: [new OA\Parameter(name: 'movimientoId', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))],
        responses: [
            new OA\Response(response: 200, description: 'Movimiento conciliado manualmente'),
            new OA\Response(response: 404, description: 'Movimiento no encontrado'),
        ]
    )]
    public function conciliarManual(Request $request, int $movimientoId): JsonResponse
    {
        $validated = $request->validate([
            'asiento_contable_id' => ['nullable', 'integer', 'exists:asientos_contables,id'],
            'notas' => ['nullable', 'string', 'max:500'],
        ]);

        /** @var Usuario $user */
        $user = $request->user();

        $mov = $this->conciliacionService->conciliarManual(
            (int) $user->empresa_id,
            $movimientoId,
            isset($validated['asiento_contable_id']) ? (int) $validated['asiento_contable_id'] : null,
            isset($validated['notas']) ? (string) $validated['notas'] : null
        );

        return response()->json([
            'success' => true,
            'message' => 'Movimiento bancario conciliado manualmente.',
            'data' => $mov,
        ]);
    }
}
