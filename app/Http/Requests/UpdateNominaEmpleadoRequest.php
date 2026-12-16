<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class UpdateNominaEmpleadoRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'periodo_nomina_id' => 'sometimes|integer|exists:periodos_nomina,id',
            'empleado_id' => 'sometimes|integer|exists:empleados,id',
            'salario_bruto' => 'sometimes|numeric|min:0',
            'horas_extras' => 'nullable|numeric|min:0',
            'monto_horas_extras' => 'nullable|numeric|min:0',
            'bonificaciones' => 'nullable|numeric|min:0',
            'deducciones_ccss' => 'nullable|numeric|min:0',
            'deducciones_impuesto_renta' => 'nullable|numeric|min:0',
            'otras_deducciones' => 'nullable|numeric|min:0',
            'observaciones' => 'nullable|string',
        ];
    }
}
