<?php

declare(strict_types=1);

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin \App\Models\ZonaGeografica
 */
class ZonaGeograficaResource extends JsonResource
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
            'nombre' => $this->nombre,
            'tipo' => $this->tipo,
            'zona_padre_id' => $this->zona_padre_id,
            'provincias_incluidas' => $this->provincias_incluidas,
            'vendedor_asignado_id' => $this->vendedor_asignado_id,
            'activa' => (bool) $this->activa,
            'created_at' => ($creadoEn = $this->getAttribute('creado_en')) instanceof \Carbon\CarbonInterface ? $creadoEn->toISOString() : null,
            'updated_at' => ($actualizadoEn = $this->getAttribute('actualizado_en')) instanceof \Carbon\CarbonInterface ? $actualizadoEn->toISOString() : null,
            'deleted_at' => null,

            // Relaciones
            'empresa' => $this->whenLoaded('empresa', fn () => $this->empresa ? [
                'id' => $this->empresa->id,
                'nombre' => $this->empresa->nombre,
            ] : null),
            'zona_padre' => $this->whenLoaded('zonaPadre', fn () => $this->zonaPadre ? [
                'id' => $this->zonaPadre->id,
                'nombre' => $this->zonaPadre->nombre,
                'tipo' => $this->zonaPadre->tipo,
            ] : null),
            'vendedor_asignado' => $this->whenLoaded('vendedorAsignado', fn () => $this->vendedorAsignado ? [
                'id' => $this->vendedorAsignado->id,
                'nombre_completo' => $this->vendedorAsignado->nombre_completo,
            ] : null),
        ];
    }
}
