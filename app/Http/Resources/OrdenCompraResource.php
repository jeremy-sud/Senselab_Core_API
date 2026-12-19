<?php

declare(strict_types=1);

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin \App\Models\OrdenCompra
 */
class OrdenCompraResource extends JsonResource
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
            'numero_orden' => $this->numero_orden,
            'fecha_orden' => $this->getAttribute('fecha_orden') !== null ? $this->fecha_orden->toISOString() : null,
            'fecha_entrega_esperada' => $this->fecha_entrega_esperada?->toISOString(),
            'fecha_entrega_estimada' => $this->fecha_entrega_esperada?->toISOString(),
            'moneda' => $this->moneda,
            'proveedor_id' => $this->proveedor_id,
            'proveedor' => $this->whenLoaded('proveedor', function () {
                if (!$this->proveedor) {
                    return null;
                }

                return [
                    'id' => $this->proveedor->id,
                    'nombre' => $this->proveedor->nombre,
                    'numero_identificacion' => $this->proveedor->numero_identificacion,
                    'identificacion' => $this->proveedor->numero_identificacion,
                    'email' => $this->proveedor->email,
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
            'subtotal' => (float) ($this->subtotal ?? 0),
            'impuesto_total' => (float) ($this->impuesto_total ?? 0),
            'impuestos' => (float) ($this->impuesto_total ?? 0),
            'total_orden' => (float) ($this->total_orden ?? 0),
            'total' => (float) ($this->total_orden ?? 0),
            'estado' => $this->estado,
            'observaciones' => $this->observaciones,

            // Detalles de la orden (blindado contra N+1 en producto)
            'detalles' => $this->whenLoaded('detalles', function () {
                return $this->detalles->map(function ($detalle) {
                    $productoLoaded = $detalle->relationLoaded('producto') ? $detalle->producto : null;

                    return [
                        'id' => $detalle->id,
                        'numero_linea' => (int) ($detalle->numero_linea ?? 0),
                        'producto_id' => $detalle->producto_id,
                        'producto_nombre' => $productoLoaded?->nombre,
                        'producto_codigo' => $productoLoaded?->codigo,
                        'cantidad' => (float) ($detalle->cantidad ?? 0),
                        'precio_unitario' => (float) ($detalle->precio_unitario ?? 0),
                        'porcentaje_impuesto' => (float) ($detalle->porcentaje_impuesto ?? 0),
                        'monto_impuesto' => (float) ($detalle->monto_impuesto ?? 0),
                        'impuesto' => (float) ($detalle->monto_impuesto ?? 0),
                        'subtotal_linea' => (float) ($detalle->subtotal_linea ?? 0),
                        'subtotal' => (float) ($detalle->subtotal_linea ?? 0),
                        'total_linea' => (float) ($detalle->total_linea ?? 0),
                        'total' => (float) ($detalle->total_linea ?? 0),
                    ];
                });
            }),

            // Timestamps
            'creado_en' => $this->getAttribute('creado_en') !== null ? $this->creado_en->toISOString() : null,
            'actualizado_en' => $this->getAttribute('actualizado_en') !== null ? $this->actualizado_en->toISOString() : null,
        ];
    }
}
