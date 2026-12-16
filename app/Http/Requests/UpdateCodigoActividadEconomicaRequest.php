<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class UpdateCodigoActividadEconomicaRequest extends FormRequest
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
        $routeParam = $this->route('codigos_actividad_economica') ?? $this->route('codigo_actividad_economica');
        $id = $routeParam instanceof \Illuminate\Database\Eloquent\Model ? $routeParam->getKey() : $routeParam;

        return [
            'codigo' => ['sometimes', 'string', 'max:20', 'unique:codigos_actividad_economica,codigo,' . $id],
            'descripcion' => ['sometimes', 'string', 'max:500'],
            'categoria_principal' => ['nullable', 'string', 'max:100'],
            'activo' => ['boolean'],
        ];
    }
}
