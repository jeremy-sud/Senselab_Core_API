<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin \App\Models\Proveedor
 */
class ProveedorResource extends JsonResource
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
            'tipo_identificacion' => $this->tipo_identificacion,
            'numero_identificacion' => $this->numero_identificacion,
            'identificacion' => $this->numero_identificacion,
            'nombre' => $this->nombre,
            'nombre_comercial' => $this->nombre_comercial,
            'email' => $this->email,
            'telefono' => $this->telefono,
            'direccion' => $this->direccion,
            'provincia' => $this->provincia,
            'canton' => $this->canton,
            'distrito' => $this->distrito,
            'limite_credito' => $this->getAttribute('limite_credito') !== null ? (float) $this->limite_credito : null,
            'plazo_credito_dias' => $this->getAttribute('plazo_credito_dias') !== null ? (int) $this->plazo_credito_dias : null,
            'dias_credito' => $this->getAttribute('plazo_credito_dias') !== null ? (int) $this->plazo_credito_dias : null,
            'activo' => (bool) $this->activo,
            
            // Productos asociados
            'productos' => $this->whenLoaded('productos', function () {
                return ProductoResource::collection($this->productos);
            }),
            
            // Estadísticas
            'ordenes_compra_count' => $this->whenCounted('ordenesCompra'),
            'cuentas_por_pagar_count' => $this->whenCounted('cuentasPorPagar'),
            
            // Timestamps
            'creado_en' => $this->getAttribute('creado_en') !== null ? $this->creado_en->toISOString() : null,
            'actualizado_en' => $this->getAttribute('actualizado_en') !== null ? $this->actualizado_en->toISOString() : null,
        ];
    }
}
