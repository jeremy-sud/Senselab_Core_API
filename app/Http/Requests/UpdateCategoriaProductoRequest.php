<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateCategoriaProductoRequest extends FormRequest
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
        $routeParam = $this->route('categorias_producto') ?? $this->route('categoria_producto') ?? $this->route('id');
        $categoriaId = $routeParam instanceof \Illuminate\Database\Eloquent\Model ? $routeParam->getKey() : $routeParam;

        return [
            'nombre' => [
                'sometimes',
                'string',
                'max:255',
                Rule::unique('categorias_productos', 'nombre')->ignore($categoriaId),
            ],
            'descripcion' => ['nullable', 'string', 'max:1000'],
            'activo' => ['sometimes', 'boolean'],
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
            'nombre.unique' => 'Ya existe una categoría con este nombre en la empresa'
        ];
    }
}
