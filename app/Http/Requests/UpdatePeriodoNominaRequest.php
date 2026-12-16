<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Request de validación para actualizar Período de Nómina
 *
 * @package App\Http\Requests
 * @author Senselab - Jeremy Arias Solano
 */
class UpdatePeriodoNominaRequest extends FormRequest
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
            'nombre_periodo' => ['sometimes', 'string', 'max:100'],
            'fecha_inicio' => ['sometimes', 'date'],
            'fecha_fin' => ['sometimes', 'date', 'after:fecha_inicio'],
            'fecha_pago' => ['nullable', 'date', 'after_or_equal:fecha_fin'],
            'estado' => ['sometimes', 'string', 'max:50', Rule::in(['Abierto', 'Cerrado', 'Procesado'])],
            'observaciones' => ['nullable', 'string', 'max:2000'],
            'activo' => ['sometimes', 'boolean']
        ];
    }

    /**
     * Get the error messages for the defined validation rules.
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'fecha_fin.after' => 'La fecha de fin debe ser posterior a la fecha de inicio',
            'fecha_pago.after_or_equal' => 'La fecha de pago debe ser igual o posterior a la fecha de fin del período',
            'estado.in' => 'El estado debe ser Abierto, Cerrado o Procesado'
        ];
    }

    /**
     * Get custom attributes for validator errors.
     *
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'nombre_periodo' => 'nombre del período',
            'fecha_inicio' => 'fecha de inicio',
            'fecha_fin' => 'fecha de fin',
            'fecha_pago' => 'fecha de pago',
            'estado' => 'estado',
            'observaciones' => 'observaciones'
        ];
    }
}
