<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ClienteResource extends JsonResource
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
            'apellidos' => $this->apellidos,
            'nombre_comercial' => $this->nombre_comercial,
            'email' => $this->email,
            'telefono' => $this->telefono,
            'direccion' => $this->direccion,
            'provincia' => $this->provincia,
            'canton' => $this->canton,
            'distrito' => $this->distrito,
            'limite_credito' => $this->limite_credito !== null ? (float) $this->limite_credito : null,
            'plazo_credito_dias' => $this->plazo_credito_dias !== null ? (int) $this->plazo_credito_dias : null,
            'dias_credito' => $this->plazo_credito_dias !== null ? (int) $this->plazo_credito_dias : null,
            'activo' => (bool) $this->activo,
            
            // Estadísticas (si están cargadas)
            'ventas_count' => $this->whenCounted('ventas'),
            'cuentas_por_cobrar_count' => $this->whenCounted('cuentasPorCobrar'),
            
            // Timestamps
            'creado_en' => $this->creado_en?->toISOString(),
            'actualizado_en' => $this->actualizado_en?->toISOString(),
        ];
    }
}
