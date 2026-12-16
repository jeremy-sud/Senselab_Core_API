<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateRegimenTributarioRequest extends FormRequest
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
        $routeParam = $this->route('regimenes_tributario') ?? $this->route('regimenTributario') ?? $this->route('id');
        $id = $routeParam instanceof \Illuminate\Database\Eloquent\Model ? $routeParam->getKey() : $routeParam;

        return [
            'codigo' => [
                'sometimes',
                'string',
                'max:10',
                Rule::unique('regimenes_tributarios', 'codigo')->ignore($id),
            ],
            'nombre' => 'sometimes|string|max:255',
            'descripcion' => 'sometimes|nullable|string',
            'activo' => 'sometimes|boolean',
        ];
    }

    /**
     * Get custom messages for validator errors.
     */
    /**
     * Get the error messages for the defined validation rules.
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'codigo.max' => 'El código no puede superar los 10 caracteres',
            'codigo.unique' => 'Ya existe un régimen tributario con este código',
            'nombre.max' => 'El nombre no puede superar los 255 caracteres',
        ];
    }
}
