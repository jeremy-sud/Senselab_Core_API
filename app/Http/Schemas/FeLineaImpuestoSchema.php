<?php

declare(strict_types=1);

namespace App\Http\Schemas;

use OpenApi\Attributes as OA;

#[OA\Schema(
    schema: 'FeLineaImpuesto',
    description: 'Esquema OpenAPI del modelo FeLineaImpuesto (tabla `fe_linea_impuestos`).',
    required: ['linea_detalle_id', 'codigo'],
    properties: [
        new OA\Property(property: 'id', type: 'integer', readOnly: true),
        new OA\Property(property: 'linea_detalle_id', type: 'integer'),
        new OA\Property(property: 'codigo', type: 'string'),
        new OA\Property(property: 'codigo_impuesto_otro', type: 'string', nullable: true),
        new OA\Property(property: 'codigo_tarifa_iva', type: 'string', nullable: true),
        new OA\Property(property: 'tarifa', type: 'number', format: 'float', nullable: true),
        new OA\Property(property: 'factor_calculo_iva', type: 'number', format: 'float', nullable: true),
        new OA\Property(property: 'monto', type: 'number', format: 'float'),
        new OA\Property(property: 'monto_exportacion', type: 'number', format: 'float', nullable: true),
        new OA\Property(property: 'cantidad_unidad_medida', type: 'number', format: 'float', nullable: true),
        new OA\Property(property: 'porcentaje', type: 'number', format: 'float', nullable: true),
        new OA\Property(property: 'proporcion', type: 'number', format: 'float', nullable: true),
        new OA\Property(property: 'volumen_unidad_consumo', type: 'number', format: 'float', nullable: true),
        new OA\Property(property: 'impuesto_unidad', type: 'number', format: 'float', nullable: true),
        new OA\Property(property: 'exoneracion_tipo_documento', type: 'string', nullable: true),
        new OA\Property(property: 'exoneracion_tipo_documento_otro', type: 'string', nullable: true),
        new OA\Property(property: 'exoneracion_numero_documento', type: 'string', nullable: true),
        new OA\Property(property: 'exoneracion_articulo', type: 'string', nullable: true),
        new OA\Property(property: 'exoneracion_inciso', type: 'string', nullable: true),
        new OA\Property(property: 'exoneracion_nombre_institucion', type: 'string', nullable: true),
        new OA\Property(property: 'exoneracion_nombre_institucion_otros', type: 'string', nullable: true),
        new OA\Property(property: 'exoneracion_fecha_emision', type: 'string', format: 'date-time', nullable: true),
        new OA\Property(property: 'exoneracion_tarifa_exonerada', type: 'number', format: 'float', nullable: true),
        new OA\Property(property: 'exoneracion_monto', type: 'number', format: 'float', nullable: true),
        new OA\Property(property: 'created_at', type: 'string', format: 'date-time', nullable: true, readOnly: true),
        new OA\Property(property: 'updated_at', type: 'string', format: 'date-time', nullable: true, readOnly: true),
        new OA\Property(property: 'codigo_tarifa', type: 'string', nullable: true),
        new OA\Property(property: 'impuesto_asumido_emisor_fabrica', type: 'number', format: 'float', nullable: true),
        new OA\Property(property: 'dato_especifico_codigo', type: 'string', nullable: true),
        new OA\Property(property: 'dato_especifico_tipo_gravamen', type: 'string', nullable: true),
        new OA\Property(property: 'dato_especifico_unidad_medida', type: 'string', nullable: true),
        new OA\Property(property: 'dato_especifico_cantidad_base', type: 'number', format: 'float', nullable: true),
        new OA\Property(property: 'dato_especifico_monto_gravamen', type: 'number', format: 'float', nullable: true),
        new OA\Property(property: 'exoneracion_porcentaje', type: 'number', format: 'float', nullable: true),
    ]
)]
class FeLineaImpuestoSchema
{
}
