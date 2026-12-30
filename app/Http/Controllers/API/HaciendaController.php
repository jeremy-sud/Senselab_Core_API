<?php

declare(strict_types=1);

namespace App\Http\Controllers\API;

use App\Http\Controllers\Controller;
use App\Http\Requests\FirmarHaciendaComprobanteRequest;
use App\Http\Requests\GenerarHaciendaComprobanteRequest;
use App\Models\ComprobanteElectronicoFe;
use App\Services\Hacienda\HaciendaWorkflowService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use OpenApi\Attributes as OA;

/**
 * API Controller - Integración con Hacienda Costa Rica v4.4 (consolidado en API/ — FASE 62.1).
 *
 * Delega 100% de la lógica a HaciendaWorkflowService sobre la tabla canónica
 * `comprobantes_electronicos_fe` con autorización explícita vía ComprobanteElectronicoFePolicy.
 */
#[OA\Tag(
    name: 'Hacienda - Facturación Electrónica',
    description: 'Integración con el sistema de Hacienda Costa Rica para comprobantes electrónicos v4.4 (MH-DGT-RES-0027-2024)'
)]
class HaciendaController extends Controller
{
    public function __construct(
        protected HaciendaWorkflowService $workflowService,
    ) {
    }

    #[OA\Post(
        path: '/api/v1/hacienda/generar',
        operationId: 'generarComprobanteHacienda',
        summary: 'Preparar comprobante electrónico para Hacienda v4.4',
        description: 'Prepara un comprobante electrónico existente (genera clave numérica oficial 506 si aún no posee)',
        security: [['sanctum' => []]],
        tags: ['Hacienda - Facturación Electrónica'],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['comprobante_id'],
                properties: [
                    new OA\Property(property: 'comprobante_id', type: 'integer', example: 1),
                    new OA\Property(property: 'tipo', type: 'string', enum: ['01', '02', '03', '04', '08', '09', '10'], example: '01'),
                ]
            )
        ),
        responses: [
            new OA\Response(response: 201, description: 'Comprobante preparado exitosamente'),
            new OA\Response(response: 200, description: 'Comprobante ya existía preparado'),
            new OA\Response(response: 401, description: 'No autenticado'),
            new OA\Response(response: 403, description: 'Sin permiso'),
            new OA\Response(response: 422, description: 'Datos de validación inválidos'),
        ]
    )]
    public function generar(GenerarHaciendaComprobanteRequest $request): JsonResponse
    {
        $this->authorize('create', ComprobanteElectronicoFe::class);

        $validated = $request->validated();
        $result = $this->workflowService->preparar(
            (int) $validated['comprobante_id'],
            isset($validated['tipo']) ? (string) $validated['tipo'] : null
        );

        $comprobante = $result['comprobante'];

        return $this->successResponse([
            'id' => $comprobante->id,
            'clave' => $comprobante->clave,
            'estado' => $comprobante->estado,
            'tipo' => $comprobante->tipo_documento,
        ], $result['created'] ? 'Comprobante generado exitosamente' : 'Comprobante ya existe', $result['created'] ? 201 : 200);
    }

    #[OA\Post(
        path: '/api/v1/hacienda/{id}/generar-xml',
        operationId: 'generarXmlHacienda',
        summary: 'Generar y validar XML v4.4 del comprobante',
        description: 'Genera el XML conforme al XSD oficial DGT v4.4 y lo valida localmente antes de almacenarlo',
        security: [['sanctum' => []]],
        tags: ['Hacienda - Facturación Electrónica'],
        parameters: [
            new OA\Parameter(name: 'id', in: 'path', required: true, description: 'ID del comprobante electrónico', schema: new OA\Schema(type: 'integer')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'XML v4.4 generado y validado exitosamente'),
            new OA\Response(response: 401, description: 'No autenticado'),
            new OA\Response(response: 403, description: 'Sin permiso'),
            new OA\Response(response: 404, description: 'Comprobante no encontrado'),
            new OA\Response(response: 422, description: 'El XML no cumple el esquema XSD v4.4'),
        ]
    )]
    public function generarXml(int $id): JsonResponse
    {
        $comprobante = $this->workflowService->obtener($id);
        $this->authorize('update', $comprobante);

        $result = $this->workflowService->generarXml($comprobante);

        return $this->successResponse([
            'id' => $result['comprobante']->id,
            'xml_preview' => substr($result['xml'], 0, 500) . '...',
        ], 'XML generado exitosamente');
    }

    #[OA\Post(
        path: '/api/v1/hacienda/{id}/firmar',
        operationId: 'firmarComprobanteHacienda',
        summary: 'Firmar comprobante con certificado digital XAdES-EPES',
        description: 'Firma el XML v4.4 del comprobante con certificado .p12 según MH-DGT-RES-0027-2024',
        security: [['sanctum' => []]],
        tags: ['Hacienda - Facturación Electrónica'],
        parameters: [
            new OA\Parameter(name: 'id', in: 'path', required: true, description: 'ID del comprobante electrónico', schema: new OA\Schema(type: 'integer')),
        ],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['certificado_id'],
                properties: [
                    new OA\Property(property: 'certificado_id', type: 'integer', example: 1),
                ]
            )
        ),
        responses: [
            new OA\Response(response: 200, description: 'Comprobante firmado exitosamente'),
            new OA\Response(response: 401, description: 'No autenticado'),
            new OA\Response(response: 403, description: 'Sin permiso'),
            new OA\Response(response: 404, description: 'Comprobante no encontrado'),
            new OA\Response(response: 422, description: 'XML no generado o certificado inválido'),
        ]
    )]
    public function firmar(int $id, FirmarHaciendaComprobanteRequest $request): JsonResponse
    {
        $comprobante = $this->workflowService->obtener($id);
        $this->authorize('update', $comprobante);

        $firmado = $this->workflowService->firmar($comprobante, (int) $request->validated('certificado_id'));

        return $this->successResponse([
            'id' => $firmado->id,
            'estado' => $firmado->estado,
            'firmado' => !empty($firmado->xml_firmado),
        ], 'Comprobante firmado exitosamente');
    }

    #[OA\Post(
        path: '/api/v1/hacienda/{id}/enviar',
        operationId: 'enviarComprobanteHacienda',
        summary: 'Enviar comprobante firmado a Hacienda',
        description: 'Envía el comprobante firmado XAdES-EPES al API de recepción del Ministerio de Hacienda CR',
        security: [['sanctum' => []]],
        tags: ['Hacienda - Facturación Electrónica'],
        parameters: [
            new OA\Parameter(name: 'id', in: 'path', required: true, description: 'ID del comprobante electrónico', schema: new OA\Schema(type: 'integer')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Comprobante enviado'),
            new OA\Response(response: 401, description: 'No autenticado'),
            new OA\Response(response: 403, description: 'Sin permiso'),
            new OA\Response(response: 404, description: 'Comprobante no encontrado'),
            new OA\Response(response: 422, description: 'Comprobante no está firmado'),
        ]
    )]
    public function enviar(int $id): JsonResponse
    {
        $comprobante = $this->workflowService->obtener($id);
        $this->authorize('update', $comprobante);

        $result = $this->workflowService->enviar($comprobante);
        $actualizado = $result['comprobante'];
        $respuesta = $result['respuesta'];

        return $this->successResponse([
            'id' => $actualizado->id,
            'clave' => $actualizado->clave,
            'estado' => $actualizado->estado,
            'respuesta' => $respuesta,
        ], ($respuesta['success'] ?? false) ? 'Comprobante enviado a Hacienda exitosamente' : 'Error al enviar');
    }

    #[OA\Get(
        path: '/api/v1/hacienda/{id}/estado',
        operationId: 'getEstadoHacienda',
        summary: 'Consultar estado en Hacienda',
        description: 'Consulta el estado actual (`ind-estado` y `respuesta-xml`) en la API de Hacienda y sincroniza el comprobante',
        security: [['sanctum' => []]],
        tags: ['Hacienda - Facturación Electrónica'],
        parameters: [
            new OA\Parameter(name: 'id', in: 'path', required: true, description: 'ID del comprobante electrónico', schema: new OA\Schema(type: 'integer')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Estado obtenido exitosamente'),
            new OA\Response(response: 401, description: 'No autenticado'),
            new OA\Response(response: 403, description: 'Sin permiso'),
            new OA\Response(response: 404, description: 'Comprobante no encontrado'),
            new OA\Response(response: 422, description: 'No se pudo obtener el estado'),
        ]
    )]
    public function getEstado(int $id): JsonResponse
    {
        $comprobante = $this->workflowService->obtener($id);
        $this->authorize('view', $comprobante);

        $result = $this->workflowService->consultarEstado($comprobante);

        return $this->successResponse($result['data'], 'Estado obtenido exitosamente');
    }

    #[OA\Get(
        path: '/api/v1/hacienda/estadisticas/resumen',
        operationId: 'estadisticasHacienda',
        summary: 'Estadísticas de comprobantes Hacienda',
        description: 'Obtiene estadísticas de comprobantes electrónicos del tenant agrupados por estado',
        security: [['sanctum' => []]],
        tags: ['Hacienda - Facturación Electrónica'],
        responses: [
            new OA\Response(response: 200, description: 'Estadísticas obtenidas'),
            new OA\Response(response: 401, description: 'No autenticado'),
            new OA\Response(response: 403, description: 'Sin permiso'),
        ]
    )]
    public function estadisticas(): JsonResponse
    {
        $this->authorize('viewAny', ComprobanteElectronicoFe::class);

        return $this->successResponse($this->workflowService->estadisticas(), 'Estadísticas de comprobantes');
    }

    #[OA\Get(
        path: '/api/v1/hacienda',
        operationId: 'indexHacienda',
        summary: 'Listar comprobantes Hacienda',
        description: 'Lista comprobantes electrónicos del tenant actual con filtros por estado, tipo v4.4 y clave',
        security: [['sanctum' => []]],
        tags: ['Hacienda - Facturación Electrónica'],
        parameters: [
            new OA\Parameter(name: 'estado', in: 'query', required: false, schema: new OA\Schema(type: 'string', enum: ['pendiente', 'enviando', 'recibido', 'procesando', 'aceptado', 'rechazado', 'error'])),
            new OA\Parameter(name: 'tipo', in: 'query', required: false, schema: new OA\Schema(type: 'string', enum: ['01', '02', '03', '04', '08', '09', '10'])),
            new OA\Parameter(name: 'clave', in: 'query', required: false, schema: new OA\Schema(type: 'string')),
            new OA\Parameter(name: 'per_page', in: 'query', required: false, schema: new OA\Schema(type: 'integer', default: 15)),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Listado paginado de comprobantes'),
            new OA\Response(response: 401, description: 'No autenticado'),
            new OA\Response(response: 403, description: 'Sin permiso'),
        ]
    )]
    public function index(Request $request): JsonResponse
    {
        $this->authorize('viewAny', ComprobanteElectronicoFe::class);

        $comprobantes = $this->workflowService->listar(
            $request->only(['estado', 'tipo', 'clave']),
            (int) $request->input('per_page', 15)
        );

        return $this->successResponse($comprobantes);
    }

    #[OA\Get(
        path: '/api/v1/hacienda/{id}',
        operationId: 'showHacienda',
        summary: 'Detalle de comprobante Hacienda',
        description: 'Obtiene el detalle del comprobante electrónico y la respuesta de Hacienda',
        security: [['sanctum' => []]],
        tags: ['Hacienda - Facturación Electrónica'],
        parameters: [
            new OA\Parameter(name: 'id', in: 'path', required: true, description: 'ID del comprobante electrónico', schema: new OA\Schema(type: 'integer')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Detalle del comprobante'),
            new OA\Response(response: 401, description: 'No autenticado'),
            new OA\Response(response: 403, description: 'Sin permiso'),
            new OA\Response(response: 404, description: 'Comprobante no encontrado'),
        ]
    )]
    public function show(int $id): JsonResponse
    {
        $comprobante = $this->workflowService->obtener($id);
        $this->authorize('view', $comprobante);

        return $this->successResponse([
            'id' => $comprobante->id,
            'empresa_id' => $comprobante->empresa_id,
            'venta_id' => $comprobante->venta_id,
            'clave' => $comprobante->clave,
            'consecutivo' => $comprobante->consecutivo,
            'tipo_documento' => $comprobante->tipo_documento,
            'estado' => $comprobante->estado,
            'fecha_emision' => $comprobante->fecha_emision->toIso8601String(),
            'fecha_respuesta' => $comprobante->fecha_respuesta?->toIso8601String(),
            'mensaje_hacienda' => $comprobante->mensaje_hacienda,
            'codigo_respuesta_hacienda' => $comprobante->codigo_respuesta_hacienda,
            'created_at' => $comprobante->created_at?->toIso8601String(),
        ]);
    }
}
