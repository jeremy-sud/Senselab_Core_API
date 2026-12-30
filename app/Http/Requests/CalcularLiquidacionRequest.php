<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class CalcularLiquidacionRequest extends FormRequest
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
            'salario_promedio_mensual' => ['nullable', 'numeric', 'min:0'],
            'meses_antiguedad' => ['nullable', 'integer', 'min:0', 'max:600'],
            'fecha_salida' => ['nullable', 'date'],
            'con_responsabilidad_patronal' => ['nullable', 'boolean'],
            'preaviso_trabajado' => ['nullable', 'boolean'],
            'dias_vacaciones_disfrutados' => ['nullable', 'numeric', 'min:0'],
            'incluir_prestaciones_proporcionales' => ['nullable', 'boolean'],
        ];
    }
}
