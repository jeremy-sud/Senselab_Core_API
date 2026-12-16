<?php

declare(strict_types=1);

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Resource para Período de Nómina
 *
 * @package App\Http\Resources
 * @author Senselab - Jeremy Arias Solano
 * @mixin \App\Models\PeriodoNomina
 */
class PeriodoNominaResource extends JsonResource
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
            'nombre_periodo' => $this->nombre_periodo,
            'fecha_inicio' => $this->fecha_inicio,
            'fecha_fin' => $this->fecha_fin,
            'fecha_pago' => $this->fecha_pago,
            'estado' => $this->estado,
            'observaciones' => $this->observaciones,
            'activo' => (bool) $this->activo,
            'totales' => $this->when($this->relationLoaded('pagosNomina'), function () {
                $totales = $this->pagosNomina->reduce(function ($carry, $pago) {
                    $carry['total_empleados']++;
                    $carry['total_bruto'] += $pago->monto_bruto;
                    $carry['total_deducciones'] += $pago->total_deducciones;
                    $carry['total_neto'] += $pago->monto_neto_pagado;
                    return $carry;
                }, [
                    'total_empleados' => 0,
                    'total_bruto' => 0,
                    'total_deducciones' => 0,
                    'total_neto' => 0
                ]);

                return [
                    'total_empleados' => $totales['total_empleados'],
                    'total_bruto' => number_format($totales['total_bruto'], 2),
                    'total_deducciones' => number_format($totales['total_deducciones'], 2),
                    'total_neto' => number_format($totales['total_neto'], 2)
                ];
            }),
            'pagos' => PagoNominaResource::collection($this->whenLoaded('pagosNomina')),
            'creado_en' => $this->getAttribute('creado_en') !== null ? $this->creado_en->toISOString() : null,
            'actualizado_en' => $this->getAttribute('actualizado_en') !== null ? $this->actualizado_en->toISOString() : null
        ];
    }
}
