<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class UpdateDeduccionLegalRequest extends FormRequest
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
        $routeParam = $this->route('deducciones_legale') ?? $this->route('deduccion_legal');
        $id = $routeParam instanceof \Illuminate\Database\Eloquent\Model ? $routeParam->getKey() : $routeParam;

        return [
            'codigo' => ['sometimes', 'string', 'max:20', 'unique:deducciones_legales,codigo,' . $id],
            'nombre' => ['sometimes', 'string', 'max:100'],
            'descripcion' => ['nullable', 'string', 'max:500'],
            'tipo' => ['sometimes', 'string', 'max:50'],
            'porcentaje_base' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'monto_fijo' => ['nullable', 'numeric', 'min:0'],
            'aplica_sobre' => ['nullable', 'string', 'max:50'],
            'es_obligatoria' => ['boolean'],
            'activa' => ['boolean'],
        ];
    }
}
