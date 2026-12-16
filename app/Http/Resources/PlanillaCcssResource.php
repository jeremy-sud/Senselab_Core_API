<?php

declare(strict_types=1);

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin \App\Models\PlanillaCcss
 */
class PlanillaCcssResource extends JsonResource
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
            'periodo_nomina_id' => $this->periodo_nomina_id,
            'periodo' => $this->periodo,
            'fecha_generacion' => $this->getAttribute('fecha_generacion') !== null ? $this->fecha_generacion->toISOString() : null,
            'fecha_presentacion' => $this->fecha_presentacion?->toISOString(),
            'numero_planilla' => $this->numero_planilla,
            'total_empleados' => $this->total_empleados,
            'total_salarios' => (float) $this->total_salarios,
            'total_cuota_obrera' => (float) $this->total_cuota_obrera,
            'total_cuota_patronal' => (float) $this->total_cuota_patronal,
            'total_a_pagar' => (float) $this->total_a_pagar,
            'archivo_xml' => $this->archivo_xml,
            'archivo_pdf' => $this->archivo_pdf,
            'estado' => $this->estado,
            'fecha_pago' => $this->fecha_pago?->toISOString(),
            'notas' => $this->notas,
            'created_at' => ($creadoEn = $this->getAttribute('creado_en')) instanceof \Carbon\CarbonInterface ? $creadoEn->toISOString() : null,
            'updated_at' => ($actualizadoEn = $this->getAttribute('actualizado_en')) instanceof \Carbon\CarbonInterface ? $actualizadoEn->toISOString() : null,
            'deleted_at' => null,

            // Relaciones
            'empresa' => $this->whenLoaded('empresa', fn () => $this->empresa ? [
                'id' => $this->empresa->id,
                'nombre' => $this->empresa->nombre,
            ] : null),
            'periodo_nomina' => $this->whenLoaded('periodoNomina', fn () => $this->periodoNomina ? [
                'id' => $this->periodoNomina->id,
                'fecha_inicio' => $this->periodoNomina->getAttribute('fecha_inicio') !== null ? $this->periodoNomina->fecha_inicio->toISOString() : null,
                'fecha_fin' => $this->periodoNomina->getAttribute('fecha_fin') !== null ? $this->periodoNomina->fecha_fin->toISOString() : null,
            ] : null),
        ];
    }
}
