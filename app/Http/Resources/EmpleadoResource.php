<?php

declare(strict_types=1);

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin \App\Models\Empleado
 */
class EmpleadoResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'empresa_id' => $this->empresa_id,
            'nombre_completo' => trim("{$this->nombre} {$this->primer_apellido} {$this->segundo_apellido}"),
            'nombre' => $this->nombre,
            'primer_apellido' => $this->primer_apellido,
            'segundo_apellido' => $this->segundo_apellido,
            'tipo_documento' => $this->tipo_documento,
            'numero_documento' => $this->numero_documento,
            'fecha_nacimiento' => $this->fecha_nacimiento,
            'edad' => $this->fecha_nacimiento ? \Carbon\Carbon::parse($this->fecha_nacimiento)->age : null,
            'genero' => $this->getAttribute('genero'),
            'fecha_contratacion' => $fechaContratacion = $this->getAttribute('fecha_contratacion'),
            'antiguedad_anos' => is_string($fechaContratacion) || $fechaContratacion instanceof \DateTimeInterface ? \Carbon\Carbon::parse($fechaContratacion)->diffInYears(now()) : null,
            'cargo' => $this->whenLoaded('cargo', function () {
                if (!$this->cargo) {
                    return null;
                }

                return [
                    'id' => $this->cargo->id,
                    'nombre' => $this->cargo->nombre
                ];
            }),
            'cargo_id' => $this->cargo_id,
            'salario' => (float) $this->salario,
            'salario_formateado' => number_format((float) $this->salario, 2, '.', ','),
            'usuario' => $this->whenLoaded('usuario', function () {
                return $this->usuario ? [
                    'id' => $this->usuario->id,
                    'nombre_usuario' => $this->usuario->getAttribute('nombre_usuario'),
                    'email' => $this->usuario->email
                ] : null;
            }),
            'usuario_id' => $this->usuario_id,
            'direccion' => $this->direccion,
            'telefono' => $this->telefono,
            'email' => $this->email,
            'activo' => (bool) $this->activo,
            'eliminado' => (bool) $this->eliminado,
            'creado_en' => $this->creado_en,
            'actualizado_en' => $this->actualizado_en
        ];
    }
}
