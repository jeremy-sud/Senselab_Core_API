<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class ProcesarPeriodoNominaRequest extends FormRequest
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
            'contabilizar_provisiones' => ['nullable', 'boolean'],
            'porcentaje_ins_riesgos' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'ajustes_empleados' => ['nullable', 'array'],
            'ajustes_empleados.*.empleado_id' => ['required_with:ajustes_empleados', 'integer', 'exists:empleados,id'],
            'ajustes_empleados.*.cantidad_hijos' => ['nullable', 'integer', 'min:0', 'max:20'],
            'ajustes_empleados.*.aplica_conyuge' => ['nullable', 'boolean'],
            'ajustes_empleados.*.horas_extra_dobles' => ['nullable', 'numeric', 'min:0'],
            'ajustes_empleados.*.porcentaje_ins_riesgos' => ['nullable', 'numeric', 'min:0', 'max:100'],
        ];
    }
}
