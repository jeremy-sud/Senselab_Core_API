<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StoreDeduccionLegalRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
     */
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'codigo' => ['required', 'string', 'max:20', 'unique:deducciones_legales,codigo'],
            'nombre' => ['required', 'string', 'max:100'],
            'descripcion' => ['nullable', 'string', 'max:500'],
            'tipo' => ['required', 'string', 'max:50'],
            'porcentaje_base' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'monto_fijo' => ['nullable', 'numeric', 'min:0'],
            'aplica_sobre' => ['nullable', 'string', 'max:50'],
            'es_obligatoria' => ['boolean'],
            'activa' => ['boolean'],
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
            'codigo.required' => 'El código es obligatorio',
            'codigo.unique' => 'Este código ya existe',
            'nombre.required' => 'El nombre es obligatorio',
            'tipo.required' => 'El tipo de deducción es obligatorio',
            'porcentaje_base.required_without' => 'Debe especificar porcentaje o monto fijo',
            'monto_fijo.required_without' => 'Debe especificar porcentaje o monto fijo',
            'aplica_sobre.required' => 'Debe especificar sobre qué se aplica la deducción',
        ];
    }
}
