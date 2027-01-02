<?php

declare(strict_types=1);

namespace App\Http\Schemas;

use OpenApi\Attributes as OA;

#[OA\Schema(
    schema: 'TiqueteDetalle',
    description: 'Esquema OpenAPI del modelo TiqueteDetalle (tabla `tiquetes_detalle`).',
    required: ['detalle_venta_id', 'horario_ruta_id', 'asiento_numero', 'precio_final_tiquete', 'estado'],
    properties: [
        new OA\Property(property: 'id', type: 'integer', readOnly: true),
        new OA\Property(property: 'detalle_venta_id', type: 'integer'),
        new OA\Property(property: 'horario_ruta_id', type: 'integer'),
        new OA\Property(property: 'asiento_numero', type: 'string'),
        new OA\Property(property: 'nombre_pasajero', type: 'string', nullable: true),
        new OA\Property(property: 'identificacion_pasajero', type: 'string', nullable: true),
        new OA\Property(property: 'precio_final_tiquete', type: 'number', format: 'float'),
        new OA\Property(property: 'estado', type: 'string'),
        new OA\Property(property: 'activo', type: 'boolean'),
        new OA\Property(property: 'eliminado', type: 'boolean'),
        new OA\Property(property: 'creado_en', type: 'string', format: 'date-time', readOnly: true),
        new OA\Property(property: 'actualizado_en', type: 'string', format: 'date-time', readOnly: true),
        new OA\Property(property: 'parada_origen_id', type: 'integer', nullable: true),
        new OA\Property(property: 'parada_destino_id', type: 'integer', nullable: true),
        new OA\Property(property: 'tipo_tarifa', type: 'string'),
        new OA\Property(property: 'bloqueo_temporal_id', type: 'integer', nullable: true),
        new OA\Property(property: 'empresa_id', type: 'integer', nullable: true),
        new OA\Property(property: 'codigo_boleto', type: 'string', nullable: true),
        new OA\Property(property: 'pasarela_referencia', type: 'string', nullable: true),
        new OA\Property(property: 'estado_pago', type: 'string'),
        new OA\Property(property: 'cambiado_a_tiquete_id', type: 'integer', nullable: true),
        new OA\Property(property: 'motivo_cambio', type: 'string', nullable: true),
        new OA\Property(property: 'diferencia_tarifa_cambio', type: 'number', format: 'float', nullable: true),
    ]
)]
class TiqueteDetalleSchema
{
}
