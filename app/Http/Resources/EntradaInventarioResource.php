<?php

declare(strict_types=1);

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin \App\Models\EntradaInventario
 */
class EntradaInventarioResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'empresa_id' => $this->empresa_id,
            'almacen' => $this->whenLoaded('almacen', function () {
                if (!$this->almacen) {
                    return null;
                }

                return [
                    'id' => $this->almacen->id,
                    'nombre' => $this->almacen->nombre,
                    'sucursal' => $this->almacen->relationLoaded('sucursal') && $this->almacen->sucursal ? [
                        'id' => $this->almacen->sucursal->id,
                        'nombre' => $this->almacen->sucursal->nombre,
                    ] : null,
                ];
            }),
            'almacen_id' => $this->almacen_id,
            'fecha_entrada' => $this->fecha_entrada,
            'tipo_entrada' => $this->tipo_entrada,
            'orden_compra' => $this->whenLoaded('ordenCompra', function () {
                return $this->ordenCompra ? [
                    'id' => $this->ordenCompra->id,
                    'numero_orden' => $this->ordenCompra->numero_orden
                ] : null;
            }),
            'orden_compra_id' => $this->orden_compra_id,
            'proveedor' => $this->whenLoaded('proveedor', function () {
                return $this->proveedor ? [
                    'id' => $this->proveedor->id,
                    'nombre' => $this->proveedor->nombre
                ] : null;
            }),
            'proveedor_id' => $this->proveedor_id,
            'documento_referencia' => $this->documento_referencia,
            'observaciones' => $this->observaciones,
            'estado' => $this->estado,
            'monto_total' => (float) $this->monto_total,
            'monto_total_formateado' => number_format((float) $this->monto_total, 2, '.', ','),
            'detalles' => $this->whenLoaded('detalles', function () {
                return $this->detalles->map(function (\App\Models\DetalleEntradaInventario $detalle): array {
                    return [
                        'id' => $detalle->id,
                        'producto' => $detalle->relationLoaded('producto') && $detalle->producto ? [
                            'id' => $detalle->producto->id,
                            'nombre' => $detalle->producto->nombre,
                            'codigo_barras' => $detalle->producto->codigo_barras,
                            'sku' => $detalle->producto->getAttribute('sku'),
                        ] : null,
                        'cantidad' => (float) $detalle->cantidad,
                        'precio_unitario' => (float) $detalle->getAttribute('precio_unitario'),
                        'subtotal' => (float) $detalle->subtotal,
                        'lote' => $detalle->lote,
                        'fecha_vencimiento' => $detalle->fecha_vencimiento
                    ];
                });
            }),
            'activo' => (bool) $this->activo,
            'eliminado' => (bool) $this->eliminado,
            'creado_en' => $this->creado_en,
            'actualizado_en' => $this->actualizado_en
        ];
    }
}
