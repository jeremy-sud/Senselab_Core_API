<?php

declare(strict_types=1);

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin \App\Models\Webhook
 */
class WebhookResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'nombre' => $this->nombre,
            'url' => $this->url,
            'eventos' => $this->eventos,
            'descripcion' => $this->descripcion,
            'timeout_segundos' => $this->timeout_segundos,
            'max_reintentos' => $this->max_reintentos,
            'activo' => (bool) $this->activo,
            'consecutive_failures' => (int) ($this->consecutive_failures ?? 0),
            'auto_paused_at' => $this->auto_paused_at?->toIso8601String(),
            'last_failure_at' => $this->last_failure_at?->toIso8601String(),
            'last_failure_reason' => $this->last_failure_reason,
            'eliminado' => (bool) $this->eliminado,
            'creado_en' => $this->creado_en,
            'actualizado_en' => $this->actualizado_en,
        ];
    }
}
