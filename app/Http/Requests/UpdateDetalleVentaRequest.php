<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class UpdateDetalleVentaRequest extends FormRequest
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
            'cantidad' => 'sometimes|numeric|min:0.01',
            'precio_unitario' => 'sometimes|numeric|min:0',
            'porcentaje_descuento' => 'nullable|numeric|min:0|max:100',
            'tasa_impuesto' => 'nullable|numeric|min:0',
            'detalle_adicional' => 'nullable|string',
        ];
    }
}
