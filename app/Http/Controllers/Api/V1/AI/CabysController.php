<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\AI;

use App\Http\Controllers\Controller;
use App\Services\AI\CabysClassifierService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use OpenApi\Attributes as OA;

#[OA\Tag(
    name: 'AI - Clasificación CABYS',
    description: 'Endpoints para clasificación automática de códigos CABYS (Catálogo de Bienes y Servicios de Costa Rica) mediante IA'
)]
class CabysController extends Controller
{
    public function __construct(
        private CabysClassifierService $cabysService
    ) {}

    #[OA\Post(
        path: '/api/ai/cabys/classify',
        operationId: 'classifyProduct',
        summary: 'Clasificar producto en CABYS',
        description: 'Clasifica un producto según la descripción y sugiere códigos CABYS usando IA',
        security: [['sanctum' => []]],
        tags: ['AI - Clasificación CABYS'],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['description'],
                properties: [
                    new OA\Property(property: 'description', type: 'string', minLength: 3, maxLength: 500, example: 'Arroz blanco grano largo'),
                    new OA\Property(property: 'category_hint', type: 'string', maxLength: 100, example: 'Alimentos'),
                    new OA\Property(property: 'max_suggestions', type: 'integer', minimum: 1, maximum: 10, example: 5),
                ]
            )
        ),
        responses: [
            new OA\Response(response: 200, description: 'Producto clasificado exitosamente'),
            new OA\Response(response: 401, description: 'No autenticado'),
            new OA\Response(response: 422, description: 'Datos de validación inválidos'),
            new OA\Response(response: 500, description: 'Error interno del servidor'),
        ]
    )]
    public function classifyProduct(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'description' => 'required|string|min:3|max:500',
            'category_hint' => 'nullable|string|max:100',
            'max_suggestions' => 'nullable|integer|min:1|max:10',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Datos de validación inválidos',
                'errors' => $validator->errors(),
            ], 422);
        }

        try {
            $producto = [
                'nombre' => $request->input('description'),
                'descripcion' => $request->input('description'),
                'categoria' => $request->input('category_hint', ''),
            ];

            $result = $this->cabysService->classifyProduct($producto);

            return response()->json([
                'success' => true,
                'data' => $result,
            ]);
        } catch (\Exception $e) {
            if ($e instanceof \App\Exceptions\DomainException || $e instanceof \Illuminate\Validation\ValidationException || $e instanceof \Illuminate\Auth\Access\AuthorizationException || $e instanceof \Illuminate\Auth\AuthenticationException || $e instanceof \Illuminate\Database\Eloquent\ModelNotFoundException || $e instanceof \Symfony\Component\HttpKernel\Exception\HttpExceptionInterface) {
                throw $e;
            }
            return response()->json([
                'success' => false,
                'message' => 'Error al clasificar producto',
                'error' => config('app.debug') ? $e->getMessage() : 'Error interno del servidor',
            ], 500);
        }
    }

    #[OA\Post(
        path: '/api/ai/cabys/batch',
        operationId: 'batchClassifyCabys',
        summary: 'Clasificar múltiples productos en CABYS',
        description: 'Clasifica un lote de hasta 50 productos en códigos CABYS',
        security: [['sanctum' => []]],
        tags: ['AI - Clasificación CABYS'],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['products'],
                properties: [
                    new OA\Property(
                        property: 'products',
                        type: 'array',
                        minItems: 1,
                        maxItems: 50,
                        items: new OA\Items(
                            type: 'object',
                            properties: [
                                new OA\Property(property: 'description', type: 'string', minLength: 3, maxLength: 500),
                                new OA\Property(property: 'id', type: 'string', maxLength: 50),
                            ]
                        )
                    ),
                ]
            )
        ),
        responses: [
            new OA\Response(response: 200, description: 'Productos clasificados exitosamente'),
            new OA\Response(response: 401, description: 'No autenticado'),
            new OA\Response(response: 422, description: 'Datos de validación inválidos'),
            new OA\Response(response: 500, description: 'Error interno del servidor'),
        ]
    )]
    public function batchClassify(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'products' => 'required|array|min:1|max:50',
            'products.*.description' => 'required|string|min:3|max:500',
            'products.*.id' => 'nullable|string|max:50',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Datos de validación inválidos',
                'errors' => $validator->errors(),
            ], 422);
        }

        try {
            // Transformar productos al formato esperado por el servicio
            $productos = array_map(function ($p) {
                return [
                    'id' => $p['id'] ?? null,
                    'nombre' => $p['description'],
                    'descripcion' => $p['description'],
                ];
            }, $request->input('products'));

            $result = $this->cabysService->classifyBatch($productos);

            return response()->json([
                'success' => true,
                'data' => $result,
            ]);
        } catch (\Exception $e) {
            if ($e instanceof \App\Exceptions\DomainException || $e instanceof \Illuminate\Validation\ValidationException || $e instanceof \Illuminate\Auth\Access\AuthorizationException || $e instanceof \Illuminate\Auth\AuthenticationException || $e instanceof \Illuminate\Database\Eloquent\ModelNotFoundException || $e instanceof \Symfony\Component\HttpKernel\Exception\HttpExceptionInterface) {
                throw $e;
            }
            return response()->json([
                'success' => false,
                'message' => 'Error al clasificar productos',
                'error' => config('app.debug') ? $e->getMessage() : 'Error interno del servidor',
            ], 500);
        }
    }

    #[OA\Get(
        path: '/api/ai/cabys/search',
        operationId: 'searchCabys',
        summary: 'Buscar códigos CABYS',
        description: 'Busca códigos CABYS por descripción textual',
        security: [['sanctum' => []]],
        tags: ['AI - Clasificación CABYS'],
        parameters: [
            new OA\Parameter(name: 'query', in: 'query', required: true, description: 'Término de búsqueda', schema: new OA\Schema(type: 'string', minLength: 2, maxLength: 200)),
            new OA\Parameter(name: 'limit', in: 'query', required: false, description: 'Número máximo de resultados', schema: new OA\Schema(type: 'integer', minimum: 1, maximum: 50, default: 10)),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Resultados de búsqueda CABYS'),
            new OA\Response(response: 401, description: 'No autenticado'),
            new OA\Response(response: 422, description: 'Datos de validación inválidos'),
            new OA\Response(response: 500, description: 'Error interno del servidor'),
        ]
    )]
    public function searchByDescription(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'query' => 'required|string|min:2|max:200',
            'limit' => 'nullable|integer|min:1|max:50',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Datos de validación inválidos',
                'errors' => $validator->errors(),
            ], 422);
        }

        try {
            $result = $this->cabysService->searchCabys(
                $request->input('query'),
                $request->input('limit', 10)
            );

            return response()->json([
                'success' => true,
                'data' => $result,
            ]);
        } catch (\Exception $e) {
            if ($e instanceof \App\Exceptions\DomainException || $e instanceof \Illuminate\Validation\ValidationException || $e instanceof \Illuminate\Auth\Access\AuthorizationException || $e instanceof \Illuminate\Auth\AuthenticationException || $e instanceof \Illuminate\Database\Eloquent\ModelNotFoundException || $e instanceof \Symfony\Component\HttpKernel\Exception\HttpExceptionInterface) {
                throw $e;
            }
            return response()->json([
                'success' => false,
                'message' => 'Error al buscar códigos CABYS',
                'error' => config('app.debug') ? $e->getMessage() : 'Error interno del servidor',
            ], 500);
        }
    }

    #[OA\Get(
        path: '/api/ai/cabys/validate/{code}',
        operationId: 'validateCabysCode',
        summary: 'Validar código CABYS',
        description: 'Verifica si un código CABYS es válido y retorna su información',
        security: [['sanctum' => []]],
        tags: ['AI - Clasificación CABYS'],
        parameters: [
            new OA\Parameter(name: 'code', in: 'path', required: true, description: 'Código CABYS a validar (8-13 dígitos)', schema: new OA\Schema(type: 'string', example: '1010101000100')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Código validado'),
            new OA\Response(response: 401, description: 'No autenticado'),
            new OA\Response(response: 422, description: 'Formato de código CABYS inválido'),
            new OA\Response(response: 500, description: 'Error interno del servidor'),
        ]
    )]
    public function validateCode(string $code): JsonResponse
    {
        if (strlen($code) < 8 || strlen($code) > 13) {
            return response()->json([
                'success' => false,
                'message' => 'Formato de código CABYS inválido',
                'data' => [
                    'valid' => false,
                    'code' => $code,
                ],
            ], 422);
        }

        try {
            $result = $this->cabysService->validateCabys($code);

            return response()->json([
                'success' => true,
                'data' => $result,
            ]);
        } catch (\Exception $e) {
            if ($e instanceof \App\Exceptions\DomainException || $e instanceof \Illuminate\Validation\ValidationException || $e instanceof \Illuminate\Auth\Access\AuthorizationException || $e instanceof \Illuminate\Auth\AuthenticationException || $e instanceof \Illuminate\Database\Eloquent\ModelNotFoundException || $e instanceof \Symfony\Component\HttpKernel\Exception\HttpExceptionInterface) {
                throw $e;
            }
            return response()->json([
                'success' => false,
                'message' => 'Error al validar código CABYS',
                'error' => config('app.debug') ? $e->getMessage() : 'Error interno del servidor',
            ], 500);
        }
    }

    #[OA\Get(
        path: '/api/ai/cabys/suggest/{productoId}',
        operationId: 'suggestCabysForProduct',
        summary: 'Sugerencias CABYS para producto existente',
        description: 'Obtiene sugerencias de códigos CABYS para un producto registrado en el sistema',
        security: [['sanctum' => []]],
        tags: ['AI - Clasificación CABYS'],
        parameters: [
            new OA\Parameter(name: 'productoId', in: 'path', required: true, description: 'ID del producto', schema: new OA\Schema(type: 'integer')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Sugerencias generadas exitosamente'),
            new OA\Response(response: 401, description: 'No autenticado'),
            new OA\Response(response: 404, description: 'Producto no encontrado'),
            new OA\Response(response: 500, description: 'Error interno del servidor'),
        ]
    )]
    public function suggestForProduct(Request $request, int $productoId): JsonResponse
    {
        try {
            $empresaId = $request->user()->empresa_id;

            $producto = DB::table('productos')
                ->where('id', $productoId)
                ->where('empresa_id', $empresaId)
                ->first();

            if (!$producto) {
                return response()->json([
                    'success' => false,
                    'message' => 'Producto no encontrado',
                ], 404);
            }

            $result = $this->cabysService->classifyProduct([
                'nombre' => $producto->nombre ?? 'Producto',
                'descripcion' => $producto->descripcion ?? '',
                'categoria' => $producto->categoria ?? '',
                'id' => $producto->id,
            ]);

            return response()->json([
                'success' => true,
                'data' => array_merge($result, [
                    'current_code' => $producto->codigo_cabys ?? null,
                ]),
            ]);
        } catch (\Exception $e) {
            if ($e instanceof \App\Exceptions\DomainException || $e instanceof \Illuminate\Validation\ValidationException || $e instanceof \Illuminate\Auth\Access\AuthorizationException || $e instanceof \Illuminate\Auth\AuthenticationException || $e instanceof \Illuminate\Database\Eloquent\ModelNotFoundException || $e instanceof \Symfony\Component\HttpKernel\Exception\HttpExceptionInterface) {
                throw $e;
            }
            return response()->json([
                'success' => false,
                'message' => 'Error al obtener sugerencias para producto',
                'error' => config('app.debug') ? $e->getMessage() : 'Error interno del servidor',
            ], 500);
        }
    }

    public function getCategories(): JsonResponse
    {
        try {
            $result = $this->cabysService->getMainCategories();

            return response()->json([
                'success' => true,
                'data' => $result,
            ]);
        } catch (\Exception $e) {
            if ($e instanceof \App\Exceptions\DomainException || $e instanceof \Illuminate\Validation\ValidationException || $e instanceof \Illuminate\Auth\Access\AuthorizationException || $e instanceof \Illuminate\Auth\AuthenticationException || $e instanceof \Illuminate\Database\Eloquent\ModelNotFoundException || $e instanceof \Symfony\Component\HttpKernel\Exception\HttpExceptionInterface) {
                throw $e;
            }
            return response()->json([
                'success' => false,
                'message' => 'Error al obtener categorías',
                'error' => config('app.debug') ? $e->getMessage() : 'Error interno del servidor',
            ], 500);
        }
    }
}
