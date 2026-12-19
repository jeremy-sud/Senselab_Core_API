<?php

declare(strict_types=1);

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Resource para Detalle de Salida de Inventario
 *
 * @package App\Http\Resources
 * @author Senselab - Jeremy Arias Solano
 * @mixin \App\Models\DetalleSalidaInventario
 */
class DetalleSalidaInventarioResource extends JsonResource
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
            'salida_inventario_id' => $this->salida_inventario_id,
            'producto_id' => $this->producto_id,
            'producto' => $this->whenLoaded('producto', function () {
                if (!$this->producto) {
                    return null;
                }

                return [
                    'id' => $this->producto->id,
                    'nombre' => $this->producto->nombre,
                    'codigo' => $this->producto->codigo,
                    'unidad_medida' => $this->producto->relationLoaded('unidadMedida')
                        ? $this->producto->unidadMedida?->nombre
                        : null,
                    'categoria' => $this->producto->relationLoaded('categoriaProducto')
                        ? data_get($this->producto->getRelation('categoriaProducto'), 'nombre')
                        : null,
                ];
            }),
            'cantidad' => number_format((float) $this->cantidad, 2),
            'costo_unitario_salida' => number_format((float) $this->getAttribute('costo_unitario_salida'), 2),
            'subtotal' => number_format((float) $this->getAttribute('subtotal'), 2),
            'lote' => $this->lote,
            'fecha_vencimiento' => $this->getAttribute('fecha_vencimiento'),
            'activo' => (bool) $this->activo,
            'created_at' => $this->getAttribute('creado_en') !== null ? $this->creado_en->toISOString() : null,
            'updated_at' => $this->getAttribute('actualizado_en') !== null ? $this->actualizado_en->toISOString() : null
        ];
    }
}
