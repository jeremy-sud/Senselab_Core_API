<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StoreDetalleVentaRequest extends FormRequest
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
            'venta_id' => 'required|exists:ventas,id',
            'producto_id' => 'required|exists:productos,id',
            'numero_linea' => 'nullable|integer|min:1',
            'cantidad' => 'required|numeric|min:0.01',
            'precio_unitario' => 'required|numeric|min:0',
            'porcentaje_descuento' => 'nullable|numeric|min:0|max:100',
            'tipo_impuesto_id' => 'nullable|exists:tipos_impuesto,id',
            'tasa_impuesto' => 'nullable|numeric|min:0',
            'detalle_adicional' => 'nullable|string',
        ];
    }
}
