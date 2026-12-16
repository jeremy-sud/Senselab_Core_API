<?php

declare(strict_types=1);

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin \App\Models\LogAccesoSistema
 */
class LogAccesoSistemaResource extends JsonResource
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
            'email' => $this->email,
            'tipo_evento' => $this->tipo_evento,
            'ip_address' => $this->ip_address,
            'user_agent' => $this->user_agent,
            'metodo_autenticacion' => $this->metodo_autenticacion,
            'razon_fallo' => $this->razon_fallo,
            'sesion_id' => $this->sesion_id,
            'duracion_sesion' => $this->duracion_sesion,
            'pais' => $this->pais,
            'ciudad' => $this->ciudad,
            'fecha_acceso' => $this->getAttribute('creado_en') !== null ? $this->creado_en->toISOString() : null,
            'created_at' => $this->getAttribute('creado_en') !== null ? $this->creado_en->toISOString() : null,
            'updated_at' => null,
            'deleted_at' => null,

            // Relaciones
            'usuario' => $this->whenLoaded('usuario', fn () => $this->usuario ? [
                'id' => $this->usuario->id,
                'name' => $this->usuario->getAttribute('name') ?? $this->usuario->nombre,
                'email' => $this->usuario->email,
            ] : null),
        ];
    }
}
