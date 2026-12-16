<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin \App\Models\Venta
 */
class VentaResource extends JsonResource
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
            'sucursal_id' => $this->sucursal_id,
            'numero_venta' => $this->numero_comprobante,
            'fecha_venta' => $this->getAttribute('fecha_venta') !== null ? $this->fecha_venta->toISOString() : null,
            'cliente_id' => $this->cliente_id,
            'cliente' => $this->whenLoaded('cliente', function () {
                if (!$this->cliente) {
                    return null;
                }

                return [
                    'id' => $this->cliente->id,
                    'nombre' => $this->cliente->nombre,
                    'identificacion' => $this->cliente->getAttribute('identificacion'),
                    'email' => $this->cliente->email,
                ];
            }),
            'usuario_id' => $this->usuario_id,
            'usuario' => $this->whenLoaded('usuario', function () {
                if (!$this->usuario) {
                    return null;
                }

                return [
                    'id' => $this->usuario->id,
                    'nombre' => $this->usuario->nombre,
                    'email' => $this->usuario->email,
                ];
            }),
            'tipo_venta' => $this->tipo_comprobante,
            'forma_pago_id' => $this->forma_pago_id,
            'forma_pago' => $this->whenLoaded('formaPago', function () {
                if (!$this->formaPago) {
                    return null;
                }

                return [
                    'id' => $this->formaPago->id,
                    'nombre' => $this->formaPago->nombre,
                ];
            }),
            'subtotal' => (float) $this->subtotal_bruto_total,
            'descuento' => (float) $this->monto_descuento_total,
            'impuestos' => (float) $this->monto_impuesto_total,
            'total' => (float) $this->monto_total_venta,
            'estado' => $this->estado_venta,
            'observaciones' => $this->observaciones,
            
            // Detalles de la venta
            'detalles' => $this->whenLoaded('detalles', function () {
                return $this->detalles->map(function ($detalle) {
                    return [
                        'id' => $detalle->id,
                        'producto_id' => $detalle->producto_id,
                        'producto_nombre' => $detalle->producto->nombre ?? null,
                        'producto_codigo' => $detalle->producto->codigo ?? null,
                        'cantidad' => (float) $detalle->cantidad,
                        'precio_unitario' => (float) $detalle->precio_unitario,
                        'descuento' => (float) $detalle->getAttribute('descuento'),
                        'impuesto' => (float) $detalle->getAttribute('impuesto'),
                        'subtotal' => (float) $detalle->getAttribute('subtotal'),
                        'total' => (float) $detalle->getAttribute('total'),
                    ];
                });
            }),
            
            // Factura electrónica
            'factura_electronica' => $this->whenLoaded('facturaElectronica', function () {
                if (!$this->facturaElectronica) {
                    return null;
                }

                return [
                    'id' => $this->facturaElectronica->id,
                    'clave_numerica' => $this->facturaElectronica->getAttribute('clave_numerica'),
                    'estado' => $this->facturaElectronica->estado,
                ];
            }),
            
            // Timestamps
            'creado_en' => $this->getAttribute('creado_en') !== null ? $this->creado_en->toISOString() : null,
            'actualizado_en' => $this->getAttribute('actualizado_en') !== null ? $this->actualizado_en->toISOString() : null,
        ];
    }
}
