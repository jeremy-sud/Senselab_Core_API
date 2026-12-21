<?php

declare(strict_types=1);

namespace App\Http\Controllers\API;

use App\Exceptions\SeatHoldConflictException;
use App\Http\Controllers\Controller;
use App\Http\Requests\HoldSeatRequest;
use App\Http\Requests\ReleaseSeatRequest;
use App\Services\TransportSeatHoldingService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use OpenApi\Attributes as OA;

class TransportTripSeatController extends Controller
{
    public function __construct(
        private readonly TransportSeatHoldingService $holdingService
    ) {
    }

    #[OA\Get(
        path: '/api/v1/transport/trips/{trip}/seatmap',
        summary: 'Mapa físico de asientos y disponibilidad en tiempo real estilo TIG',
        description: 'Retorna la configuración física del autobús (pisos, filas, columnas, pasillo) y el estado exacto de cada asiento: available, locked o booked con locked_until.',
        tags: ['Transporte'],
        parameters: [
            new OA\Parameter(
                name: 'trip',
                in: 'path',
                description: 'ID del viaje / horario de ruta',
                required: true,
                schema: new OA\Schema(type: 'integer', example: 1)
            ),
            new OA\Parameter(
                name: 'session_id',
                in: 'query',
                description: 'ID de sesión web o carrito para identificar asientos propios',
                required: false,
                schema: new OA\Schema(type: 'string', example: 'sess_9f82ab3c')
            ),
        ],
        responses: [
            new OA\Response(
                response: 200,
                description: 'Mapa de asientos y configuración física del bus obtenido exitosamente'
            ),
            new OA\Response(response: 404, description: 'Viaje no encontrado')
        ]
    )]
    public function seatmap(Request $request, int $trip): JsonResponse
    {
        $rawSession = $request->query('session_id') ?? $request->header('X-Session-ID');
        $sessionId = is_string($rawSession) ? $rawSession : null;
        $seatmapData = $this->holdingService->getSeatMap($trip, $sessionId);

        return response()->json([
            'success' => true,
            'data' => $seatmapData,
        ]);
    }

    #[OA\Post(
        path: '/api/v1/transport/trips/{trip}/hold-seat',
        summary: 'Retención atómica temporal de un asiento (Holding Time 10 minutos)',
        description: 'Bloquea atómicamente un asiento mediante transacción pesimista durante 10 minutos para evitar ventas dobles. Si ya expiró una retención previa, permite reclamarla.',
        tags: ['Transporte'],
        parameters: [
            new OA\Parameter(
                name: 'trip',
                in: 'path',
                description: 'ID del viaje / horario de ruta',
                required: true,
                schema: new OA\Schema(type: 'integer', example: 1)
            ),
        ],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['seat_number'],
                properties: [
                    new OA\Property(property: 'seat_number', type: 'string', example: '14'),
                    new OA\Property(property: 'passenger_session_id', type: 'string', example: 'sess_9f82ab3c')
                ]
            )
        ),
        responses: [
            new OA\Response(
                response: 200,
                description: 'Asiento retenido exitosamente por 10 minutos'
            ),
            new OA\Response(
                response: 409,
                description: 'Conflicto: El asiento ya está ocupado o retenido por otro usuario'
            ),
            new OA\Response(response: 422, description: 'Error de validación en parámetros'),
            new OA\Response(response: 429, description: 'Máximo de 6 asientos retenidos simultáneamente por viaje alcanzado')
        ]
    )]
    public function holdSeat(HoldSeatRequest $request, int $trip): JsonResponse
    {
        $validated = $request->validated();
        $seatNumber = (string) $validated['seat_number'];
        $sessionId = $validated['passenger_session_id'] ?? $request->header('X-Session-ID');
        $userId = auth('sanctum')->check() ? (int) auth('sanctum')->id() : null;
        $ip = $request->ip();

        try {
            $result = $this->holdingService->holdSeat($trip, $seatNumber, $sessionId, $userId, $ip);

            return response()->json([
                'success' => true,
                'data' => $result,
            ], 200);
        } catch (SeatHoldConflictException $e) {
            $status = $e->getHttpStatusCode();
            return response()->json([
                'success' => false,
                'error' => $status === 429 ? 'Too Many Seat Holds' : 'Conflict',
                'message' => $e->getMessage(),
                'seat_number' => $seatNumber,
                'trip_id' => $trip,
            ], $status);
        }
    }

    #[OA\Post(
        path: '/api/v1/transport/trips/{trip}/release-seat',
        summary: 'Liberación voluntaria de un asiento retenido',
        description: 'Permite al titular deseleccionar el asiento retenido antes del vencimiento del holding time presentando token_bloqueo o sesión autenticada propietaria.',
        tags: ['Transporte'],
        parameters: [
            new OA\Parameter(
                name: 'trip',
                in: 'path',
                description: 'ID del viaje / horario de ruta',
                required: true,
                schema: new OA\Schema(type: 'integer', example: 1)
            ),
        ],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['seat_number'],
                properties: [
                    new OA\Property(property: 'seat_number', type: 'string', example: '14'),
                    new OA\Property(property: 'token_bloqueo', type: 'string', example: '550e8400-e29b-41d4-a716-446655440000'),
                    new OA\Property(property: 'passenger_session_id', type: 'string', example: 'sess_9f82ab3c')
                ]
            )
        ),
        responses: [
            new OA\Response(
                response: 200,
                description: 'Asiento liberado correctamente'
            ),
            new OA\Response(response: 403, description: 'Sin prueba válida de propiedad (token_bloqueo o titular autenticado)')
        ]
    )]
    public function releaseSeat(ReleaseSeatRequest $request, int $trip): JsonResponse
    {
        $validated = $request->validated();
        $seatNumber = (string) $validated['seat_number'];
        $sessionId = $validated['passenger_session_id'] ?? $request->header('X-Session-ID');
        $holdToken = $validated['token_bloqueo'] ?? $request->header('X-Hold-Token');
        $userId = auth('sanctum')->check() ? (int) auth('sanctum')->id() : null;

        $result = $this->holdingService->releaseSeat(
            $trip,
            $seatNumber,
            $sessionId !== null ? (string) $sessionId : null,
            $userId,
            $holdToken !== null ? (string) $holdToken : null
        );

        return response()->json([
            'success' => true,
            'data' => $result,
        ], 200);
    }
}
