<?php

declare(strict_types=1);

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Resource para Pago de Nómina
 *
 * @package App\Http\Resources
 * @author Senselab - Jeremy Arias Solano
 * @mixin \App\Models\PagoNomina
 */
class PagoNominaResource extends JsonResource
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
            'empresa' => $this->whenLoaded('empresa', function () {
                if (!$this->empresa) {
                    return null;
                }

                return [
                    'id' => $this->empresa->id,
                    'nombre' => $this->empresa->nombre
                ];
            }),
            'empleado_id' => $this->empleado_id,
            'empleado' => $this->whenLoaded('empleado', function () {
                if (!$this->empleado) {
                    return null;
                }

                return [
                    'id' => $this->empleado->id,
                    'nombre_completo' => $this->empleado->nombre . ' ' . (string) $this->empleado->getAttribute('apellido1') . ' ' . (string) $this->empleado->getAttribute('apellido2'),
                    'numero_identificacion' => $this->empleado->getAttribute('numero_identificacion'),
                    'cargo' => $this->empleado->relationLoaded('cargo')
                        ? $this->empleado->cargo?->nombre
                        : null,
                ];
            }),
            'periodo_nomina_id' => $this->periodo_nomina_id,
            'periodo_nomina' => $this->whenLoaded('periodoNomina', function () {
                if (!$this->periodoNomina) {
                    return null;
                }

                return [
                    'id' => $this->periodoNomina->id,
                    'nombre_periodo' => $this->periodoNomina->nombre_periodo,
                    'fecha_inicio' => $this->periodoNomina->fecha_inicio,
                    'fecha_fin' => $this->periodoNomina->fecha_fin,
                    'estado' => $this->periodoNomina->estado
                ];
            }),
            'fecha_pago' => $this->fecha_pago,
            'monto_bruto' => number_format((float) $this->monto_bruto, 2),
            'total_deducciones' => number_format((float) $this->total_deducciones, 2),
            'monto_neto_pagado' => number_format((float) $this->monto_neto_pagado, 2),
            'porcentaje_deducciones' => $this->monto_bruto > 0
                ? number_format(($this->total_deducciones / $this->monto_bruto) * 100, 2)
                : '0.00',
            'metodo_pago_id' => $this->metodo_pago_id,
            'metodo_pago' => $this->whenLoaded('metodoPago', function () {
                if (!$this->metodoPago) {
                    return null;
                }

                return [
                    'id' => $this->metodoPago->id,
                    'nombre' => $this->metodoPago->nombre
                ];
            }),
            'referencia_pago' => $this->referencia_pago,
            'estado' => $this->estado,
            'observaciones' => $this->observaciones,
            'activo' => (bool) $this->activo,
            'created_at' => $this->creado_en?->toISOString(),
            'updated_at' => $this->actualizado_en?->toISOString()
        ];
    }
}
