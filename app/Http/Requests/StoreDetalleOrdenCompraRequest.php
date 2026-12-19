<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StoreDetalleOrdenCompraRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'orden_compra_id' => 'required|exists:ordenes_compra,id',
            'producto_id' => 'required|exists:productos,id',
            'numero_linea' => 'nullable|integer|min:1',
            'cantidad' => 'required|numeric|min:0.01',
            'precio_unitario' => 'required|numeric|min:0',
            'porcentaje_impuesto' => 'nullable|numeric|min:0',
            'detalle_adicional' => 'nullable|string',
        ];
    }
}
