<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StoreDetalleSalidaInventarioRequest extends FormRequest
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
            'salida_inventario_id' => 'required|exists:salidas_inventario,id',
            'producto_id' => 'required|exists:productos,id',
            'numero_linea' => 'nullable|integer|min:1',
            'cantidad' => 'required|numeric|min:0.01',
            'costo_unitario' => 'required_without:costo_unitario_salida|numeric|min:0',
            'costo_unitario_salida' => 'required_without:costo_unitario|numeric|min:0',
            'total_linea' => 'nullable|numeric|min:0',
            'lote' => 'nullable|string|max:100',
            'observaciones' => 'nullable|string'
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
            'salida_inventario_id.required' => 'La salida de inventario es obligatoria',
            'salida_inventario_id.exists' => 'La salida de inventario no existe',
            'producto_id.required' => 'El producto es obligatorio',
            'producto_id.exists' => 'El producto seleccionado no existe',
            'cantidad.required' => 'La cantidad es obligatoria',
            'cantidad.numeric' => 'La cantidad debe ser un número',
            'cantidad.min' => 'La cantidad debe ser mayor a 0',
            'costo_unitario.required' => 'El costo unitario es obligatorio',
            'costo_unitario.numeric' => 'El costo unitario debe ser un número',
            'costo_unitario.min' => 'El costo unitario debe ser mayor o igual a 0'
        ];
    }
}
