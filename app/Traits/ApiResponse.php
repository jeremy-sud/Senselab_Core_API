<?php

declare(strict_types=1);

namespace App\Traits;

use Illuminate\Contracts\Pagination\CursorPaginator;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Str;

/**
 * Trait ApiResponse — FASE 15 / FASE 69.3
 *
 * Envelope unificado para todas las respuestas API (offset y cursor pagination).
 * Formato: {success, message?, data?, errors?, meta?, links?, trace_id}
 */
trait ApiResponse
{
    /**
     * @param array<string, mixed> $meta
     */
    protected function successResponse(
        mixed $data = null,
        string $message = '',
        int $statusCode = 200,
        array $meta = [],
    ): JsonResponse {
        $response = ['success' => true];

        if ($message !== '') {
            $response['message'] = $message;
        }

        if ($data !== null) {
            $response['data'] = $data;
        }

        if ($meta !== []) {
            $response['meta'] = $meta;
        }

        return response()->json($response, $statusCode);
    }

    protected function createdResponse(
        mixed $data = null,
        string $message = 'Recurso creado exitosamente'
    ): JsonResponse {
        return $this->successResponse($data, $message, 201);
    }

    /** @param LengthAwarePaginator<int, mixed> $paginator */
    protected function paginatedResponse(
        LengthAwarePaginator $paginator,
        string $resourceClass = ''
    ): JsonResponse {
        $data = $resourceClass !== ''
            ? $resourceClass::collection($paginator->items())
            : $paginator->items();

        return response()->json([
            'success' => true,
            'data' => $data,
            'meta' => [
                'pagination_mode' => 'offset',
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
            ],
        ]);
    }

    /**
     * Respuesta estandarizada para paginación basada en cursor (`?pagination=cursor` — FASE 69.3).
     *
     * @param CursorPaginator<int, mixed> $paginator
     */
    protected function cursorPaginatedResponse(
        CursorPaginator $paginator,
        string $resourceClass = ''
    ): JsonResponse {
        $data = $resourceClass !== ''
            ? $resourceClass::collection($paginator->items())
            : $paginator->items();

        return response()->json([
            'success' => true,
            'data' => $data,
            'meta' => [
                'pagination_mode' => 'cursor',
                'per_page' => $paginator->perPage(),
                'next_cursor' => $paginator->nextCursor()?->encode(),
                'prev_cursor' => $paginator->previousCursor()?->encode(),
                'has_more' => $paginator->hasMorePages(),
            ],
            'links' => [
                'next' => $paginator->nextPageUrl(),
                'prev' => $paginator->previousPageUrl(),
            ],
        ]);
    }

    protected function errorResponse(
        string $message = 'Error interno del servidor',
        int $statusCode = 500,
        mixed $errors = null
    ): JsonResponse {
        $traceId = request()->header('X-Trace-ID') ?? (string) Str::uuid();

        $response = [
            'success' => false,
            'message' => $message,
            'trace_id' => $traceId,
        ];

        if ($errors !== null) {
            $response['errors'] = $errors;
        }

        return response()->json($response, $statusCode)
            ->withHeaders(['X-Trace-ID' => $traceId]);
    }

    protected function deletedResponse(string $message = 'Recurso eliminado exitosamente'): JsonResponse
    {
        return $this->successResponse(message: $message);
    }
}
