<?php

declare(strict_types=1);

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Resource para Comprobante Electrónico Recibido
 *
 * @package App\Http\Resources
 * @author Senselab - Jeremy Arias Solano
 * @mixin \App\Models\ComprobanteRecibidoElectronico
 */
class ComprobanteRecibidoElectronicoResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'empresa_id' => $this->empresa_id,
            'proveedor_id' => $this->proveedor_id,
            'proveedor' => $this->whenLoaded('proveedor', function () {
                if (!$this->proveedor) {
                    return null;
                }

                return [
                    'id' => $this->proveedor->id,
                    'nombre' => $this->proveedor->nombre,
                    'identificacion' => $this->proveedor->getAttribute('identificacion')
                ];
            }),
            'clave_numerica' => $this->clave_numerica,
            'consecutivo_receptor' => $this->getAttribute('consecutivo_receptor'),
            'tipo_documento_dgt' => $this->getAttribute('tipo_documento_dgt'),
            'tipo_documento_nombre' => $this->obtenerNombreTipoDocumento(),
            'fecha_emision_comprobante' => $this->getAttribute('fecha_emision_comprobante'),
            'fecha_recepcion_sistema' => $this->getAttribute('fecha_recepcion_sistema'),
            'moneda' => $this->moneda,
            'total_impuesto' => ($totalImpuesto = $this->getAttribute('total_impuesto')) ? number_format((float) $totalImpuesto, 2) : null,
            'total_comprobante' => number_format((float) $this->getAttribute('total_comprobante'), 2),
            'estado_hacienda' => $this->getAttribute('estado_hacienda'),
            'mensaje_hacienda' => $this->mensaje_hacienda,
            'fecha_respuesta_hacienda' => $this->getAttribute('fecha_respuesta_hacienda'),
            'confirmado_usuario' => $this->getAttribute('confirmado_usuario'),
            'confirmado_usuario_texto' => $this->obtenerTextoConfirmacion(),
            'fecha_confirmacion_usuario' => $this->getAttribute('fecha_confirmacion_usuario'),
            'usuario_confirmacion' => $this->whenLoaded('usuarioConfirmacion', function () {
                if (!$this->usuarioConfirmacion) {
                    return null;
                }

                return [
                    'id' => $this->usuarioConfirmacion->id,
                    'nombre' => $this->usuarioConfirmacion->nombre
                ];
            }),
            'entrada_inventario_id' => $this->getAttribute('entrada_inventario_id'),
            'entrada_inventario' => $this->whenLoaded('entradaInventario', function () {
                if (!$this->entradaInventario) {
                    return null;
                }

                return [
                    'id' => $this->entradaInventario->id,
                    'fecha_entrada' => $this->entradaInventario->fecha_entrada
                ];
            }),
            'activo' => (bool) $this->activo,
            'created_at' => $this->getAttribute('creado_en') !== null ? $this->creado_en->toISOString() : null,
            'updated_at' => $this->getAttribute('actualizado_en') !== null ? $this->actualizado_en->toISOString() : null
        ];
    }

    private function obtenerNombreTipoDocumento(): string
    {
        $tipos = [
            '01' => 'Factura Electrónica',
            '02' => 'Nota de Débito',
            '03' => 'Nota de Crédito',
            '04' => 'Tiquete Electrónico',
            '08' => 'Factura de Compra',
            '09' => 'Factura de Exportación'
        ];

        $tipoDocumento = $this->getAttribute('tipo_documento_dgt');

        return is_string($tipoDocumento) || is_int($tipoDocumento)
            ? ($tipos[$tipoDocumento] ?? 'Desconocido')
            : 'Desconocido';
    }

    private function obtenerTextoConfirmacion(): string
    {
        return match ($this->getAttribute('confirmado_usuario')) {
            0 => 'Pendiente',
            1 => 'Confirmado',
            2 => 'Rechazado',
            default => 'Desconocido'
        };
    }
}
