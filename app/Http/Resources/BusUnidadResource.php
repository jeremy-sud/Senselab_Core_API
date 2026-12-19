<?php

declare(strict_types=1);

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Resource para Bus/Unidad de Transporte
 *
 * @package App\Http\Resources
 * @author Senselab - Jeremy Arias Solano
 * @mixin \App\Models\BusUnidad
 */
class BusUnidadResource extends JsonResource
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
            'empresa' => $this->whenLoaded('empresa', function () {
                if (!$this->empresa) {
                    return null;
                }

                return [
                    'id' => $this->empresa->id,
                    'nombre' => $this->empresa->nombre
                ];
            }),
            'placa' => $this->placa,
            'modelo_id' => $this->modelo_id,
            'modelo' => $this->whenLoaded('modelo', function () {
                if (!$this->modelo) {
                    return null;
                }

                return [
                    'id' => $this->modelo->id,
                    'nombre' => $this->modelo->nombre
                ];
            }),
            'capacidad_asientos' => $this->capacidad_asientos,
            'identificador_interno' => $this->identificador_interno,
            'activo' => (bool) $this->activo,
            'total_viajes' => $this->whenCounted('horariosRuta'),
            'created_at' => $this->creado_en?->toISOString(),
            'updated_at' => $this->actualizado_en?->toISOString()
        ];
    }
}
