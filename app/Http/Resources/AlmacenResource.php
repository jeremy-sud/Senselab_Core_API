<?php

declare(strict_types=1);

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin \App\Models\Almacen
 */
class AlmacenResource extends JsonResource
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
            'responsable_id' => $this->responsable_id,
            'codigo' => $this->codigo,
            'nombre' => $this->nombre,
            'descripcion' => $this->descripcion,
            'ubicacion' => $this->ubicacion,
            'es_principal' => (bool) $this->es_principal,
            'activo' => (bool) $this->activo,

            // Relaciones
            'sucursal' => $this->whenLoaded('sucursal', function () {
                if (!$this->sucursal) {
                    return null;
                }

                return [
                    'id' => $this->sucursal->id,
                    'nombre' => $this->sucursal->nombre,
                ];
            }),

            // Estadísticas de inventario (sin N+1, usando relación real inventariosProductos)
            'inventarios_count' => $this->whenCounted('inventariosProductos'),
            'valor_total_inventario' => $this->when(
                $this->relationLoaded('inventariosProductos'),
                function (): float {
                    return round((float) $this->inventariosProductos->sum(function ($inv): float {
                        $stock = (float) ($inv->stock_actual ?? 0);
                        $costo = (float) ($inv->costo_promedio ?? 0);
                        if ($costo <= 0 && $inv->relationLoaded('producto') && $inv->producto !== null) {
                            $costo = (float) ($inv->producto->precio_compra ?? 0);
                        }

                        return $stock * $costo;
                    }), 2);
                }
            ),

            // Timestamps
            'creado_en' => $this->getAttribute('creado_en') !== null ? $this->creado_en->toISOString() : null,
            'actualizado_en' => $this->getAttribute('actualizado_en') !== null ? $this->actualizado_en->toISOString() : null,
        ];
    }
}
