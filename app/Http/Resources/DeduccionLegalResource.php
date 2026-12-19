<?php

declare(strict_types=1);

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin \App\Models\DeduccionLegal
 */
class DeduccionLegalResource extends JsonResource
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
            'codigo' => $this->codigo,
            'nombre' => $this->nombre,
            'descripcion' => $this->descripcion,
            'tipo' => $this->tipo,
            'porcentaje_base' => (float) $this->porcentaje_base,
            'monto_fijo' => (float) $this->monto_fijo,
            'aplica_sobre' => $this->aplica_sobre,
            'es_obligatoria' => (bool) $this->es_obligatoria,
            'activa' => (bool) $this->activa,
            'created_at' => $this->created_at?->toISOString(),
            'updated_at' => $this->updated_at?->toISOString(),
            'deleted_at' => ($deletedAt = $this->getAttribute('deleted_at')) instanceof \Carbon\CarbonInterface ? $deletedAt->toISOString() : null,
        ];
    }
}
