<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreConfiguracionRequest extends FormRequest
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
            'clave' => [
                'required',
                'string',
                'max:255',
                Rule::unique('configuraciones')->where(function ($query) {
                    return $query->where('empresa_id', auth()->user()?->empresa_id);
                })
            ],
            'valor' => 'required|string',
            'tipo_dato' => 'required|string|in:string,integer,float,boolean,json,array',
            'descripcion' => 'nullable|string'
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
            'clave.required' => 'La clave es obligatoria',
            'clave.unique' => 'Ya existe una configuración con esta clave en tu empresa',
            'valor.required' => 'El valor es obligatorio',
            'tipo_dato.required' => 'El tipo de dato es obligatorio',
            'tipo_dato.in' => 'El tipo de dato debe ser: string, integer, float, boolean, json o array'
        ];
    }
}
