<?php

declare(strict_types=1);

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin \App\Models\MensajeHacienda
 */
class MensajeHaciendaResource extends JsonResource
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
            'comprobante_id' => $this->comprobante_id,
            'clave_numerica' => $this->clave_numerica,
            'tipo_mensaje' => $this->tipo_mensaje,
            'mensaje' => $this->getAttribute('mensaje'),
            'detalle_mensaje' => $this->detalle_mensaje,
            'fecha_emision' => $this->getAttribute('fecha_emision') !== null ? $this->fecha_emision->toISOString() : null,
            'estado' => $this->estado,
            'fecha_procesamiento' => $this->fecha_procesamiento?->toISOString(),
            'numero_consecutivo' => $this->getAttribute('numero_consecutivo'),
            'codigo_actividad' => $this->getAttribute('codigo_actividad'),
            'condicion_impuesto' => $this->getAttribute('condicion_impuesto'),
            'monto_total_impuesto' => (float) $this->getAttribute('monto_total_impuesto'),
            'created_at' => $this->created_at?->toISOString(),
            'updated_at' => $this->updated_at?->toISOString(),
            'deleted_at' => null,

            // Relaciones
            'empresa' => $this->whenLoaded('empresa', fn () => $this->empresa ? [
                'id' => $this->empresa->id,
                'nombre' => $this->empresa->nombre,
            ] : null),
            'comprobante' => $this->whenLoaded('comprobante', fn () => $this->comprobante ? [
                'id' => $this->comprobante->id,
                'consecutivo' => $this->comprobante->getAttribute('consecutivo'),
            ] : null),
        ];
    }
}
