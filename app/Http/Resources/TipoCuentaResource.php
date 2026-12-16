<?php

declare(strict_types=1);

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Resource para Tipo de Cuenta Contable
 *
 * @package App\Http\Resources
 * @author Senselab - Jeremy Arias Solano
 * @mixin \App\Models\TipoCuenta
 */
class TipoCuentaResource extends JsonResource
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
            'nombre' => $this->nombre,
            'descripcion' => $this->descripcion,
            'naturaleza' => $this->naturaleza,
            'activo' => (bool) $this->activo,
            'cuentas_contables_count' => $this->whenCounted('cuentasContables'),
            'cuentas_contables' => $this->when(
                $request->has('include_cuentas') && $this->relationLoaded('cuentasContables'),
                function () {
                    return $this->cuentasContables->map(function (\App\Models\CuentaContable $cuenta): array {
                        return [
                            'id' => $cuenta->id,
                            'numero_cuenta' => $cuenta->getAttribute('numero_cuenta'),
                            'nombre_cuenta' => $cuenta->getAttribute('nombre_cuenta'),
                        ];
                    });
                }
            ),
            'created_at' => $this->creado_en?->toISOString(),
            'updated_at' => $this->actualizado_en?->toISOString()
        ];
    }
}
