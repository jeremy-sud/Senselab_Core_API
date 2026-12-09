<?php

declare(strict_types=1);

namespace App\Http\Controllers\API;

use App\Http\Controllers\Controller;
use App\Http\Requests\ConsultarCabysPublicoRequest;
use App\Http\Requests\ConsultarPreciosCombustibleRequest;
use App\Http\Requests\SyncTipoCambioPublicoRequest;
use App\Services\CostaRicaPublicApiService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use OpenApi\Attributes as OA;

#[OA\Tag(
    name: 'Integraciones Públicas CR',
    description: 'Consultas en vivo y sincronización con APIs públicas oficiales de Costa Rica (Ministerio de Hacienda y RECOPE)'
)]
class CostaRicaPublicApiController extends Controller
{
    public function __construct(
        private readonly CostaRicaPublicApiService $publicApiService
    ) {
    }

    #[OA\Get(
        path: '/api/cr/contribuyentes/{identificacion}',
        summary: 'Consultar contribuyente en Hacienda CR (/fe/ae)',
        description: 'Obtiene nombre legal, tipo de identificación, régimen tributario, situación tributaria (moroso/omiso) y actividades económicas oficiales.',
        security: [['sanctum' => []]],
        tags: ['Integraciones Públicas CR'],
        parameters: [
            new OA\Parameter(name: 'identificacion', in: 'path', required: true, description: 'Cédula física, jurídica o NITE (con o sin guiones)', schema: new OA\Schema(type: 'string', example: '3101102835')),
            new OA\Parameter(name: 'refresh', in: 'query', required: false, description: 'Forzar consulta fresca omitiendo caché', schema: new OA\Schema(type: 'boolean', example: false)),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Contribuyente encontrado'),
            new OA\Response(response: 404, description: 'Contribuyente no encontrado'),
            new OA\Response(response: 422, description: 'Identificación inválida'),
            new OA\Response(response: 502, description: 'Error en API pública de Hacienda'),
            new OA\Response(response: 503, description: 'Servicio de Hacienda no disponible'),
        ]
    )]
    public function contribuyente(Request $request, string $identificacion): JsonResponse
    {
        $result = $this->publicApiService->consultarContribuyente(
            $identificacion,
            $request->boolean('refresh')
        );

        $status = (int) ($result['status'] ?? 200);

        return response()->json([
            'success' => (bool) ($result['found'] ?? false),
            ...$result,
        ], $status);
    }

    #[OA\Get(
        path: '/api/cr/exoneraciones/{autorizacion}',
        summary: 'Validar exoneración tributaria en Hacienda CR (/fe/ex)',
        description: 'Consulta la vigencia, porcentaje de exoneración, institución emisora y códigos CAByS autorizados de un documento de exoneración.',
        security: [['sanctum' => []]],
        tags: ['Integraciones Públicas CR'],
        parameters: [
            new OA\Parameter(name: 'autorizacion', in: 'path', required: true, description: 'Número de autorización de exoneración (ej. AL-00000000-00)', schema: new OA\Schema(type: 'string', example: 'AL-00012345-26')),
            new OA\Parameter(name: 'refresh', in: 'query', required: false, schema: new OA\Schema(type: 'boolean', example: false)),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Exoneración validada'),
            new OA\Response(response: 404, description: 'Exoneración no encontrada'),
            new OA\Response(response: 502, description: 'Error en API pública de Hacienda'),
            new OA\Response(response: 503, description: 'Servicio de Hacienda no disponible'),
        ]
    )]
    public function exoneracion(Request $request, string $autorizacion): JsonResponse
    {
        $result = $this->publicApiService->consultarExoneracion(
            $autorizacion,
            $request->boolean('refresh')
        );

        $status = (int) ($result['status'] ?? 200);

        return response()->json([
            'success' => (bool) ($result['found'] ?? false),
            ...$result,
        ], $status);
    }

    #[OA\Get(
        path: '/api/cr/tipo-cambio',
        summary: 'Consultar tipo de cambio oficial del día (Hacienda/BCCR)',
        description: 'Obtiene el tipo de cambio oficial de compra/venta del USD y conversión del EUR desde la API pública de Hacienda.',
        security: [['sanctum' => []]],
        tags: ['Integraciones Públicas CR'],
        parameters: [
            new OA\Parameter(name: 'refresh', in: 'query', required: false, schema: new OA\Schema(type: 'boolean', example: false)),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Tipo de cambio obtenido exitosamente'),
            new OA\Response(response: 502, description: 'Error en API pública de Hacienda'),
            new OA\Response(response: 503, description: 'Servicio de Hacienda no disponible'),
        ]
    )]
    public function tipoCambio(Request $request): JsonResponse
    {
        $result = $this->publicApiService->consultarTipoCambio($request->boolean('refresh'));
        $status = (int) ($result['status'] ?? 200);

        return response()->json([
            'success' => (bool) ($result['found'] ?? false),
            ...$result,
        ], $status);
    }

    #[OA\Post(
        path: '/api/cr/tipo-cambio/sincronizar',
        summary: 'Sincronizar tipo de cambio oficial en tipos_cambio_historial',
        description: 'Consulta el tipo de cambio oficial USD/EUR en Hacienda/BCCR y actualiza de forma idempotente la tabla tipos_cambio_historial.',
        security: [['sanctum' => []]],
        tags: ['Integraciones Públicas CR'],
        responses: [
            new OA\Response(response: 200, description: 'Tipo de cambio sincronizado correctamente'),
            new OA\Response(response: 403, description: 'Sin permisos para editar tipos de cambio'),
            new OA\Response(response: 502, description: 'Error en API pública de Hacienda'),
        ]
    )]
    public function sincronizarTipoCambio(SyncTipoCambioPublicoRequest $request): JsonResponse
    {
        $refresh = $request->has('refresh') ? $request->boolean('refresh') : true;
        $result = $this->publicApiService->sincronizarTipoCambio($refresh);
        $status = (int) ($result['status'] ?? 200);

        return response()->json([
            'success' => (bool) ($result['found'] ?? false),
            ...$result,
        ], $status);
    }

    #[OA\Get(
        path: '/api/cr/cabys/consultar',
        summary: 'Consultar catálogo CAByS oficial en vivo (Hacienda /fe/cabys)',
        description: 'Busca códigos CAByS directamente en Hacienda por descripción (q) o código exacto (codigo) y permite sincronizarlos opcionalmente al catálogo local.',
        security: [['sanctum' => []]],
        tags: ['Integraciones Públicas CR'],
        parameters: [
            new OA\Parameter(name: 'q', in: 'query', required: false, description: 'Texto a buscar en descripción CAByS', schema: new OA\Schema(type: 'string', example: 'cafe')),
            new OA\Parameter(name: 'codigo', in: 'query', required: false, description: 'Código CAByS de hasta 13 dígitos', schema: new OA\Schema(type: 'string', example: '4111100000000')),
            new OA\Parameter(name: 'top', in: 'query', required: false, description: 'Máximo de resultados (1-50)', schema: new OA\Schema(type: 'integer', default: 15)),
            new OA\Parameter(name: 'sincronizar', in: 'query', required: false, description: 'Guardar/actualizar resultados en la tabla local cabys', schema: new OA\Schema(type: 'boolean', example: false)),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Resultados CAByS obtenidos'),
            new OA\Response(response: 422, description: 'Error de validación (requiere q o codigo)'),
            new OA\Response(response: 502, description: 'Error en API pública de Hacienda'),
        ]
    )]
    public function consultarCabys(ConsultarCabysPublicoRequest $request): JsonResponse
    {
        $validated = $request->validated();
        $result = $this->publicApiService->consultarCabys(
            isset($validated['q']) ? (string) $validated['q'] : null,
            isset($validated['codigo']) ? (string) $validated['codigo'] : null,
            (int) ($validated['top'] ?? 15),
            $request->boolean('sincronizar')
        );

        $status = (int) ($result['status'] ?? 200);

        return response()->json([
            'success' => $status === 200,
            ...$result,
        ], $status);
    }

    #[OA\Get(
        path: '/api/cr/combustibles/precios',
        summary: 'Consultar precios oficiales vigentes de combustibles (RECOPE)',
        description: 'Retorna los precios oficiales vigentes por litro en CRC de RECOPE (consumidor o plantel) para costeo de flotilla y auditoría de facturas.',
        security: [['sanctum' => []]],
        tags: ['Integraciones Públicas CR'],
        parameters: [
            new OA\Parameter(name: 'tipo', in: 'query', required: false, schema: new OA\Schema(type: 'string', enum: ['consumidor', 'plantel'], default: 'consumidor')),
            new OA\Parameter(name: 'refresh', in: 'query', required: false, schema: new OA\Schema(type: 'boolean', example: false)),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Precios de combustibles obtenidos'),
            new OA\Response(response: 422, description: 'Tipo inválido'),
            new OA\Response(response: 502, description: 'Error en API pública de RECOPE'),
        ]
    )]
    public function preciosCombustible(ConsultarPreciosCombustibleRequest $request): JsonResponse
    {
        $validated = $request->validated();
        $tipo = (string) ($validated['tipo'] ?? 'consumidor');

        $result = $this->publicApiService->consultarPreciosCombustible(
            $tipo,
            $request->boolean('refresh')
        );

        $status = (int) ($result['status'] ?? 200);

        return response()->json([
            'success' => (bool) ($result['found'] ?? false),
            ...$result,
        ], $status);
    }

    #[OA\Get(
        path: '/api/cr/regimen-especial/{tipo}/{identificacion}',
        summary: 'Consultar registro oficial Agropecuario (MAG) o Pesca (INCOPESCA)',
        description: 'Verifica si un contribuyente está activo en el registro agropecuario MAG (/fe/agropecuario) o pesquero/acuicultor INCOPESCA (/fe/pesca).',
        security: [['sanctum' => []]],
        tags: ['Integraciones Públicas CR'],
        parameters: [
            new OA\Parameter(name: 'tipo', in: 'path', required: true, schema: new OA\Schema(type: 'string', enum: ['agropecuario', 'pesca'])),
            new OA\Parameter(name: 'identificacion', in: 'path', required: true, schema: new OA\Schema(type: 'string', example: '3101102835')),
            new OA\Parameter(name: 'refresh', in: 'query', required: false, schema: new OA\Schema(type: 'boolean', example: false)),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Registro encontrado'),
            new OA\Response(response: 404, description: 'Registro no encontrado'),
            new OA\Response(response: 422, description: 'Tipo de registro inválido'),
        ]
    )]
    public function regimenEspecial(Request $request, string $tipo, string $identificacion): JsonResponse
    {
        if (!in_array($tipo, ['agropecuario', 'pesca'], true)) {
            return response()->json([
                'success' => false,
                'message' => 'Tipo de régimen especial inválido. Valores permitidos: agropecuario, pesca.',
            ], 422);
        }

        $result = $this->publicApiService->consultarRegimenEspecial(
            $tipo,
            $identificacion,
            $request->boolean('refresh')
        );

        $status = (int) ($result['status'] ?? 200);

        return response()->json([
            'success' => (bool) ($result['found'] ?? false),
            ...$result,
        ], $status);
    }
}
