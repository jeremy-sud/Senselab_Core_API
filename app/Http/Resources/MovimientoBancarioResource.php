<?php

declare(strict_types=1);

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin \App\Models\MovimientoBancario
 */
class MovimientoBancarioResource extends JsonResource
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
            'cuenta_bancaria_id' => $this->cuenta_bancaria_id,
            'empresa_id' => $this->empresa_id,
            'fecha_movimiento' => $this->getAttribute('fecha_movimiento') !== null ? $this->fecha_movimiento->toISOString() : null,
            'fecha_valor' => $this->fecha_valor?->toISOString(),
            'tipo_movimiento' => $this->tipo_movimiento,
            'numero_referencia' => $this->numero_referencia,
            'descripcion' => $this->descripcion,
            'monto' => (float) $this->monto,
            'saldo_despues' => (float) $this->saldo_despues,
            'beneficiario' => $this->beneficiario,
            'conciliado' => (bool) $this->conciliado,
            'fecha_conciliacion' => $this->fecha_conciliacion?->toISOString(),
            'asiento_contable_id' => $this->asiento_contable_id,
            'notas' => $this->notas,
            'created_at' => ($creadoEn = $this->getAttribute('creado_en')) instanceof \Carbon\CarbonInterface ? $creadoEn->toISOString() : null,
            'updated_at' => ($actualizadoEn = $this->getAttribute('actualizado_en')) instanceof \Carbon\CarbonInterface ? $actualizadoEn->toISOString() : null,
            'deleted_at' => null,

            // Relaciones
            'cuenta_bancaria' => $this->whenLoaded('cuentaBancaria', fn () => $this->cuentaBancaria ? [
                'id' => $this->cuentaBancaria->id,
                'banco' => $this->cuentaBancaria->banco,
                'numero_cuenta' => $this->cuentaBancaria->getNumeroCuentaEnmascarado(),
            ] : null),
            'empresa' => $this->whenLoaded('empresa', fn () => $this->empresa ? [
                'id' => $this->empresa->id,
                'nombre' => $this->empresa->nombre,
            ] : null),
            'asiento_contable' => $this->whenLoaded('asientoContable', fn () => $this->asientoContable ? [
                'id' => $this->asientoContable->id,
                'numero_asiento' => $this->asientoContable->numero_asiento,
            ] : null),
        ];
    }
}
