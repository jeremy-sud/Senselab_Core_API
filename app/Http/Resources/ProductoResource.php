<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ProductoResource extends JsonResource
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
            'codigo' => $this->codigo,
            'codigo_barras' => $this->codigo_barras,
            'nombre' => $this->nombre,
            'descripcion' => $this->descripcion,
            'categoria_id' => $this->categoria_id,
            'categoria' => $this->whenLoaded('categoria', function () {
                return [
                    'id' => $this->categoria->id,
                    'nombre' => $this->categoria->nombre,
                ];
            }),
            'marca_id' => $this->marca_id,
            'marca' => $this->whenLoaded('marca', function () {
                return [
                    'id' => $this->marca->id,
                    'nombre' => $this->marca->nombre,
                ];
            }),
            'unidad_medida_id' => $this->unidad_medida_id,
            'unidad_medida' => $this->whenLoaded('unidadMedida', function () {
                return [
                    'id' => $this->unidadMedida->id,
                    'nombre' => $this->unidadMedida->nombre,
                    'codigo_dgt' => $this->unidadMedida->codigo_dgt,
                    'simbolo' => $this->unidadMedida->codigo_dgt,
                ];
            }),
            'proveedor_id' => $this->proveedor_id,
            'cabys_id' => $this->cabys_id,
            'precio_compra' => (float) ($this->precio_compra ?? 0),
            'precio_costo' => (float) ($this->precio_compra ?? 0),
            'precio_venta' => (float) ($this->precio_venta ?? 0),
            'stock_minimo' => (float) ($this->stock_minimo ?? 0),
            'stock_maximo' => $this->stock_maximo !== null ? (float) $this->stock_maximo : null,
            'tipo_impuesto_id' => $this->tipo_impuesto_id,
            'tipo_impuesto' => $this->whenLoaded('tipoImpuesto', function () {
                return [
                    'id' => $this->tipoImpuesto->id,
                    'nombre' => $this->tipoImpuesto->nombre,
                    'codigo_hacienda' => $this->tipoImpuesto->codigo_hacienda,
                ];
            }),
            'tipo_producto' => $this->tipo_producto,
            'vende' => (bool) $this->vende,
            'compra' => (bool) $this->compra,
            'activo' => (bool) $this->activo,
            'controla_inventario' => (bool) $this->controla_inventario,
            'gestionado_inventario' => (bool) $this->controla_inventario,

            // Stock total (si está cargado — columna real stock_actual)
            'stock_total' => $this->when(
                $this->relationLoaded('inventarios'),
                fn (): float => round((float) $this->inventarios->sum('stock_actual'), 4)
            ),
            
            // Timestamps
            'creado_en' => $this->creado_en?->toISOString(),
            'actualizado_en' => $this->actualizado_en?->toISOString(),
        ];
    }
}
