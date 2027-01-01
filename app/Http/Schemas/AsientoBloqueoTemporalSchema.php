<?php

declare(strict_types=1);

namespace App\Http\Schemas;

use OpenApi\Attributes as OA;

#[OA\Schema(
    schema: 'AsientoBloqueoTemporal',
    description: 'Esquema OpenAPI del modelo AsientoBloqueoTemporal (tabla `asientos_bloqueos_temporales`).',
    required: ['empresa_id', 'horario_ruta_id', 'asiento_numero', 'token_bloqueo', 'expira_en'],
    properties: [
        new OA\Property(property: 'id', type: 'integer', readOnly: true),
        new OA\Property(property: 'empresa_id', type: 'integer'),
        new OA\Property(property: 'horario_ruta_id', type: 'integer'),
        new OA\Property(property: 'asiento_numero', type: 'string'),
        new OA\Property(property: 'bus_asiento_id', type: 'integer', nullable: true),
        new OA\Property(property: 'parada_origen_id', type: 'integer', nullable: true),
        new OA\Property(property: 'parada_destino_id', type: 'integer', nullable: true),
        new OA\Property(property: 'token_bloqueo', type: 'string'),
        new OA\Property(property: 'session_id', type: 'string', nullable: true),
        new OA\Property(property: 'usuario_id', type: 'integer', nullable: true),
        new OA\Property(property: 'cliente_id', type: 'integer', nullable: true),
        new OA\Property(property: 'ip_address', type: 'string', nullable: true),
        new OA\Property(property: 'estado', type: 'string'),
        new OA\Property(property: 'bloqueado_en', type: 'string', format: 'date-time'),
        new OA\Property(property: 'expira_en', type: 'string', format: 'date-time'),
        new OA\Property(property: 'creado_en', type: 'string', format: 'date-time', readOnly: true),
        new OA\Property(property: 'actualizado_en', type: 'string', format: 'date-time', readOnly: true),
        new OA\Property(property: 'pasarela_referencia', type: 'string', nullable: true),
        new OA\Property(property: 'metodo_pago', type: 'string', nullable: true),
        new OA\Property(property: 'monto_pago', type: 'number', format: 'float', nullable: true),
        new OA\Property(property: 'datos_transaccion', type: 'array', items: new OA\Items(), nullable: true),
    ]
)]
class AsientoBloqueoTemporalSchema
{
}
