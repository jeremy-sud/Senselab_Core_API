<?php

declare(strict_types=1);

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Resource para Asiento Contable
 *
 * @package App\Http\Resources
 * @author Senselab - Jeremy Arias Solano
 * @mixin \App\Models\AsientoContable
 */
class AsientoContableResource extends JsonResource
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
            'fecha' => $this->getAttribute('fecha'),
            'descripcion' => $this->getAttribute('descripcion'),
            'total_debe' => number_format((float) $this->total_debe, 2),
            'total_haber' => number_format((float) $this->total_haber, 2),
            'estado' => $this->estado,
            'activo' => (bool) $this->activo,
            'detalles' => DetalleAsientoResource::collection($this->whenLoaded('detalles')),
            'created_at' => $this->getAttribute('creado_en') !== null ? $this->creado_en->toISOString() : null,
            'updated_at' => $this->getAttribute('actualizado_en') !== null ? $this->actualizado_en->toISOString() : null
        ];
    }
}
