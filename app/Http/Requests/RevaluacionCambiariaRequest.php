<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class RevaluacionCambiariaRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'fecha_corte' => ['required', 'date'],
            'moneda' => ['nullable', 'string', 'size:3', 'in:USD,EUR'],
            'tipo_cambio_cierre' => ['nullable', 'numeric', 'gt:0'],
            'cuenta_ganancia_cambiaria_id' => ['nullable', 'integer', 'exists:cuentas_contables,id'],
            'cuenta_perdida_cambiaria_id' => ['nullable', 'integer', 'exists:cuentas_contables,id'],
            'cuenta_contrapartida_activo_id' => ['nullable', 'integer', 'exists:cuentas_contables,id'],
            'cuenta_contrapartida_pasivo_id' => ['nullable', 'integer', 'exists:cuentas_contables,id'],
            'preview' => ['nullable', 'boolean'],
        ];
    }
}
