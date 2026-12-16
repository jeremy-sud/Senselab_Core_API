<?php

declare(strict_types=1);

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin \App\Models\AuditoriaActividad
 */
class AuditoriaActividadResource extends JsonResource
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
            'usuario_id' => $this->usuario_id,
            'empresa_id' => $this->empresa_id,
            'accion' => $this->accion,
            'tabla' => $this->tabla,
            'registro_id' => $this->registro_id,
            'valores_anteriores' => $this->getAttribute('valores_anteriores'),
            'valores_nuevos' => $this->getAttribute('valores_nuevos'),
            'ip_address' => $this->ip_address,
            'user_agent' => $this->user_agent,
            'created_at' => $this->creado_en,
            'updated_at' => null,
            'cambios' => $this->when(isset($this->cambios), $this->cambios),
            'usuario' => new UsuarioResource($this->whenLoaded('usuario')),
            'empresa' => new EmpresaResource($this->whenLoaded('empresa')),
        ];
    }
}
