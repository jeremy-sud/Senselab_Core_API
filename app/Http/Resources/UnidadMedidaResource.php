<?php

declare(strict_types=1);

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin \App\Models\UnidadMedida
 */
class UnidadMedidaResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'nombre' => $this->nombre,
            'abreviatura' => $abreviatura = $this->getAttribute('abreviatura'),
            'codigo_oficial' => $this->getAttribute('codigo_oficial'),
            'nombre_completo' => "{$this->nombre} (" . (string) $abreviatura . ')',
            'activo' => (bool) $this->activo,
            'eliminado' => (bool) $this->eliminado,
            'creado_en' => $this->creado_en,
            'actualizado_en' => $this->actualizado_en,
            'productos_count' => $this->whenCounted('productos')
        ];
    }
}
