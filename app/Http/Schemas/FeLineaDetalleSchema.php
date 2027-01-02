<?php

declare(strict_types=1);

namespace App\Http\Schemas;

use OpenApi\Attributes as OA;

#[OA\Schema(
    schema: 'FeLineaDetalle',
    description: 'Esquema OpenAPI del modelo FeLineaDetalle (tabla `fe_lineas_detalle`).',
    required: ['comprobante_id', 'numero_linea', 'codigo', 'detalle', 'cantidad', 'precio_unitario', 'monto_total', 'subtotal', 'monto_total_linea'],
    properties: [
        new OA\Property(property: 'id', type: 'integer', readOnly: true),
        new OA\Property(property: 'comprobante_id', type: 'integer'),
        new OA\Property(property: 'numero_linea', type: 'integer'),
        new OA\Property(property: 'codigo_tipo', type: 'string'),
        new OA\Property(property: 'codigo', type: 'string'),
        new OA\Property(property: 'codigo_comercial', type: 'string', nullable: true),
        new OA\Property(property: 'detalle', type: 'string'),
        new OA\Property(property: 'cantidad', type: 'number', format: 'float'),
        new OA\Property(property: 'unidad_medida', type: 'string'),
        new OA\Property(property: 'unidad_medida_comercial', type: 'string', nullable: true),
        new OA\Property(property: 'precio_unitario', type: 'number', format: 'float'),
        new OA\Property(property: 'monto_total', type: 'number', format: 'float'),
        new OA\Property(property: 'monto_descuento', type: 'number', format: 'float'),
        new OA\Property(property: 'naturaleza_descuento', type: 'string', nullable: true),
        new OA\Property(property: 'subtotal', type: 'number', format: 'float'),
        new OA\Property(property: 'base_imponible', type: 'number', format: 'float'),
        new OA\Property(property: 'impuesto_codigo', type: 'string', nullable: true),
        new OA\Property(property: 'impuesto_codigo_tarifa', type: 'string', nullable: true),
        new OA\Property(property: 'impuesto_tarifa', type: 'number', format: 'float'),
        new OA\Property(property: 'impuesto_monto', type: 'number', format: 'float'),
        new OA\Property(property: 'exoneracion_tipo_documento', type: 'string', nullable: true),
        new OA\Property(property: 'exoneracion_numero_documento', type: 'string', nullable: true),
        new OA\Property(property: 'exoneracion_nombre_institucion', type: 'string', nullable: true),
        new OA\Property(property: 'exoneracion_fecha_emision', type: 'string', format: 'date', nullable: true),
        new OA\Property(property: 'exoneracion_porcentaje', type: 'number', format: 'float', nullable: true),
        new OA\Property(property: 'exoneracion_monto', type: 'number', format: 'float'),
        new OA\Property(property: 'monto_total_linea', type: 'number', format: 'float'),
        new OA\Property(property: 'metadata', type: 'array', items: new OA\Items(), nullable: true),
        new OA\Property(property: 'created_at', type: 'string', format: 'date-time', nullable: true, readOnly: true),
        new OA\Property(property: 'updated_at', type: 'string', format: 'date-time', nullable: true, readOnly: true),
        new OA\Property(property: 'impuesto_neto', type: 'number', format: 'float', nullable: true),
        new OA\Property(property: 'codigo_cabys', type: 'string', nullable: true),
        new OA\Property(property: 'codigo_descuento', type: 'string', nullable: true),
        new OA\Property(property: 'codigo_descuento_otro', type: 'string', nullable: true),
        new OA\Property(property: 'partida_arancelaria', type: 'string', nullable: true),
        new OA\Property(property: 'numero_vin_serie', type: 'string', nullable: true),
        new OA\Property(property: 'registro_medicamento', type: 'string', nullable: true),
        new OA\Property(property: 'forma_farmaceutica', type: 'string', nullable: true),
        new OA\Property(property: 'factor_calculo_iva', type: 'number', format: 'float', nullable: true),
        new OA\Property(property: 'iva_cobrado_fabrica', type: 'string', nullable: true),
        new OA\Property(property: 'impuesto_asumido_emisor_fabrica', type: 'number', format: 'float'),
        new OA\Property(property: 'monto_exportacion', type: 'number', format: 'float', nullable: true),
        new OA\Property(property: 'exoneracion_tipo_documento_otro', type: 'string', nullable: true),
        new OA\Property(property: 'exoneracion_articulo', type: 'string', nullable: true),
        new OA\Property(property: 'exoneracion_inciso', type: 'string', nullable: true),
        new OA\Property(property: 'exoneracion_nombre_institucion_otros', type: 'string', nullable: true),
        new OA\Property(property: 'exoneracion_tarifa_exonerada', type: 'number', format: 'float', nullable: true),
        new OA\Property(property: 'tipo_transaccion', type: 'string', nullable: true),
    ]
)]
class FeLineaDetalleSchema
{
}
