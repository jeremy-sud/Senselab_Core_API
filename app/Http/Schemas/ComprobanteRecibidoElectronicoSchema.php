<?php

declare(strict_types=1);

namespace App\Http\Schemas;

use OpenApi\Attributes as OA;

#[OA\Schema(
    schema: 'ComprobanteRecibidoElectronico',
    description: 'Esquema OpenAPI del modelo ComprobanteRecibidoElectronico (tabla `comprobantes_recibidos_electronicos`).',
    required: ['empresa_id', 'clave_numerica', 'fecha_emision', 'tipo_documento', 'numero_cedula_emisor', 'nombre_emisor', 'monto_total'],
    properties: [
        new OA\Property(property: 'id', type: 'integer', readOnly: true),
        new OA\Property(property: 'empresa_id', type: 'integer'),
        new OA\Property(property: 'proveedor_id', type: 'integer', nullable: true),
        new OA\Property(property: 'clave_numerica', type: 'string'),
        new OA\Property(property: 'consecutivo', type: 'string', nullable: true),
        new OA\Property(property: 'fecha_emision', type: 'string', format: 'date'),
        new OA\Property(property: 'tipo_documento', type: 'string'),
        new OA\Property(property: 'numero_cedula_emisor', type: 'string'),
        new OA\Property(property: 'nombre_emisor', type: 'string'),
        new OA\Property(property: 'monto_total', type: 'number', format: 'float'),
        new OA\Property(property: 'monto_impuesto', type: 'number', format: 'float'),
        new OA\Property(property: 'moneda', type: 'string'),
        new OA\Property(property: 'xml_original', type: 'string', nullable: true),
        new OA\Property(property: 'estado_validacion', type: 'string'),
        new OA\Property(property: 'mensaje_hacienda', type: 'string', nullable: true),
        new OA\Property(property: 'detalle_mensaje', type: 'string', nullable: true),
        new OA\Property(property: 'contabilizado', type: 'boolean'),
        new OA\Property(property: 'activo', type: 'boolean'),
        new OA\Property(property: 'eliminado', type: 'boolean'),
        new OA\Property(property: 'creado_en', type: 'string', format: 'date-time', readOnly: true),
        new OA\Property(property: 'actualizado_en', type: 'string', format: 'date-time', readOnly: true),
        new OA\Property(property: 'condicion_impuesto', type: 'string'),
        new OA\Property(property: 'monto_impuesto_acreditable', type: 'number', format: 'float', nullable: true),
        new OA\Property(property: 'tipo_cambio', type: 'number', format: 'float'),
        new OA\Property(property: 'confirmado_usuario', type: 'integer'),
        new OA\Property(property: 'fecha_confirmacion_usuario', type: 'string', format: 'date-time', nullable: true),
        new OA\Property(property: 'usuario_confirmacion_id', type: 'integer', nullable: true),
        new OA\Property(property: 'entrada_inventario_id', type: 'integer', nullable: true),
        new OA\Property(property: 'tipo_mensaje_receptor', type: 'string', nullable: true),
        new OA\Property(property: 'consecutivo_receptor', type: 'string', nullable: true),
        new OA\Property(property: 'codigo_actividad_receptor', type: 'string', nullable: true),
        new OA\Property(property: 'monto_total_gasto_aplicable', type: 'number', format: 'float', nullable: true),
        new OA\Property(property: 'xml_mensaje_receptor', type: 'string', nullable: true),
        new OA\Property(property: 'xml_mensaje_receptor_firmado', type: 'string', nullable: true),
        new OA\Property(property: 'xml_respuesta_hacienda', type: 'string', nullable: true),
        new OA\Property(property: 'estado_hacienda', type: 'string', nullable: true),
        new OA\Property(property: 'fecha_respuesta_hacienda', type: 'string', format: 'date-time', nullable: true),
        new OA\Property(property: 'fecha_limite_aceptacion', type: 'string', format: 'date', nullable: true),
    ]
)]
class ComprobanteRecibidoElectronicoSchema
{
}
