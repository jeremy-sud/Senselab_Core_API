<?php

declare(strict_types=1);

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Resource para Configuración del Sistema
 *
 * @package App\Http\Resources
 * @author Senselab - Jeremy Arias Solano
 * @mixin \App\Models\Configuracion
 */
class ConfiguracionResource extends JsonResource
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
            'clave' => $this->clave,
            'valor' => $this->valor,
            'valor_formateado' => $this->obtenerValorFormateado(),
            'tipo_dato' => $this->tipo_dato,
            'descripcion' => $this->descripcion,
            'activo' => (bool) $this->activo,
            'created_at' => $this->getAttribute('creado_en') !== null ? $this->creado_en->toISOString() : null,
            'updated_at' => $this->getAttribute('actualizado_en') !== null ? $this->actualizado_en->toISOString() : null
        ];
    }

    private function obtenerValorFormateado(): mixed
    {
        switch ($this->tipo_dato) {
            case 'numero':
                return is_numeric($this->valor) ? (float) $this->valor : $this->valor;
            case 'booleano':
                return filter_var($this->valor, FILTER_VALIDATE_BOOLEAN);
            case 'json':
                return is_string($this->valor) ? json_decode($this->valor, true) : null;
            default:
                return $this->valor;
        }
    }
}
