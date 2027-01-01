<?php

declare(strict_types=1);

namespace App\Http\Schemas;

use OpenApi\Attributes as OA;

#[OA\Schema(
    schema: 'LogAccesoSistema',
    description: 'Esquema OpenAPI del modelo LogAccesoSistema (tabla `logs_acceso_sistema`).',
    required: ['tipo_evento', 'ip_address'],
    properties: [
        new OA\Property(property: 'id', type: 'integer', readOnly: true),
        new OA\Property(property: 'usuario_id', type: 'integer', nullable: true),
        new OA\Property(property: 'email', type: 'string', nullable: true),
        new OA\Property(property: 'tipo_evento', type: 'string'),
        new OA\Property(property: 'ip_address', type: 'string'),
        new OA\Property(property: 'user_agent', type: 'string', nullable: true),
        new OA\Property(property: 'metodo_autenticacion', type: 'string', nullable: true),
        new OA\Property(property: 'razon_fallo', type: 'string', nullable: true),
        new OA\Property(property: 'sesion_id', type: 'string', nullable: true),
        new OA\Property(property: 'duracion_sesion', type: 'integer', nullable: true),
        new OA\Property(property: 'pais', type: 'string', nullable: true),
        new OA\Property(property: 'ciudad', type: 'string', nullable: true),
        new OA\Property(property: 'creado_en', type: 'string', format: 'date-time', readOnly: true),
    ]
)]
class LogAccesoSistemaSchema
{
}
