<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin \App\Models\Notificacion
 */
class NotificacionResource extends JsonResource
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
            
            // Usuario receptor
            'usuario_id' => $this->usuario_id,
            'usuario' => new UsuarioResource($this->whenLoaded('usuario')),
            
            // Tipo de notificación
            'tipo' => $this->tipo,
            'categoria' => $this->getAttribute('categoria'),
            'prioridad' => $this->prioridad,
            
            // Contenido
            'titulo' => $this->titulo,
            'mensaje' => $this->mensaje,
            'icono' => $this->getAttribute('icono'),
            'color' => $this->getAttribute('color'),
            
            // Datos adicionales (JSON)
            'datos' => $this->datos,
            
            // Entidad relacionada (morfable — solo si fue eager-loaded, 0 N+1)
            'entidad_tipo' => $this->getAttribute('entidad_tipo'),
            'entidad_id' => $this->getAttribute('entidad_id'),
            'entidad' => $this->whenLoaded(
                'entidad',
                fn () => $this->getEntidadResource()
            ),
            
            // Acciones
            'accion_url' => $this->getAttribute('accion_url'),
            'accion_texto' => $this->getAttribute('accion_texto'),
            
            // Estado
            'leida' => $this->leida,
            'fecha_lectura' => $this->getAttribute('fecha_lectura'),
            'archivada' => $this->getAttribute('archivada'),
            
            // Canal de envío
            'canal' => $this->getAttribute('canal'),
            'enviada_email' => $this->getAttribute('enviada_email'),
            'enviada_push' => $this->getAttribute('enviada_push'),
            
            // Timestamps
            'created_at' => $this->creado_en,
            'updated_at' => null,
            'expires_at' => $expiresAt = $this->getAttribute('expires_at'),
            
            // Información adicional
            'tiempo_transcurrido' => $this->getAttribute('creado_en') !== null ? $this->creado_en->diffForHumans() : null,
            'esta_expirada' => $expiresAt ? $expiresAt < now() : false,
        ];
    }

    /**
     * Get the appropriate resource for the related entity.
     */
    protected function getEntidadResource(): mixed
    {
        if (!$this->relationLoaded('entidad')) {
            return null;
        }

        $entidad = $this->getRelation('entidad');

        if (!$entidad) {
            return null;
        }

        $entidadTipo = $this->getAttribute('entidad_tipo');

        return match ($entidadTipo) {
            'App\Models\ComprobanteElectronicoFe' => new ComprobanteElectronicoFeResource($entidad),
            'App\Models\Venta' => new VentaResource($entidad),
            'App\Models\OrdenCompra' => new OrdenCompraResource($entidad),
            'App\Models\CuentaPorCobrar' => new CuentaPorCobrarResource($entidad),
            'App\Models\CuentaPorPagar' => new CuentaPorPagarResource($entidad),
            'App\Models\Usuario' => new UsuarioResource($entidad),
            default => [
                'id' => data_get($entidad, 'id'),
                'tipo' => is_string($entidadTipo) ? class_basename($entidadTipo) : '',
            ],
        };
    }
}
