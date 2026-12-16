<?php

declare(strict_types=1);

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Resource para Detalle de Asiento Contable
 *
 * @package App\Http\Resources
 * @author Senselab - Jeremy Arias Solano
 * @mixin \App\Models\DetalleAsiento
 */
class DetalleAsientoResource extends JsonResource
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
            'asiento_contable_id' => $this->asiento_contable_id,
            'asiento_contable' => $this->whenLoaded('asientoContable', function () {
                if (!$this->asientoContable) {
                    return null;
                }

                return [
                    'id' => $this->asientoContable->id,
                    'fecha' => $this->asientoContable->getAttribute('fecha'),
                    'descripcion' => $this->asientoContable->getAttribute('descripcion'),
                    'estado' => $this->asientoContable->estado
                ];
            }),
            'cuenta_contable_id' => $this->cuenta_contable_id,
            'cuenta_contable' => $this->whenLoaded('cuentaContable', function () {
                if (!$this->cuentaContable) {
                    return null;
                }

                return [
                    'id' => $this->cuentaContable->id,
                    'numero_cuenta' => $this->cuentaContable->getAttribute('numero_cuenta'),
                    'nombre_cuenta' => $this->cuentaContable->getAttribute('nombre_cuenta'),
                    'saldo_actual' => number_format((float) ($this->cuentaContable->saldo_actual ?? 0), 2)
                ];
            }),
            'debe' => number_format((float) $this->debe, 2),
            'haber' => number_format((float) $this->haber, 2),
            'descripcion' => $this->descripcion,
            'activo' => (bool) $this->activo,
            'created_at' => $this->creado_en?->toISOString(),
            'updated_at' => $this->actualizado_en?->toISOString()
        ];
    }
}
