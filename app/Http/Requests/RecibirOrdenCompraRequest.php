<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class RecibirOrdenCompraRequest extends FormRequest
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
            'almacen_id' => ['required', 'integer', 'exists:almacenes,id'],
            'fecha_recepcion' => ['nullable', 'date'],
            'documento_referencia' => ['nullable', 'string', 'max:100'],
            'dias_credito' => ['nullable', 'integer', 'min:0', 'max:365'],
            'generar_cuenta_por_pagar' => ['sometimes', 'boolean'],
            'generar_asiento_contable' => ['sometimes', 'boolean'],
            'observaciones' => ['nullable', 'string', 'max:1000'],
            'items' => ['nullable', 'array', 'min:1'],
            'items.*.producto_id' => ['required_with:items', 'integer', 'exists:productos,id'],
            'items.*.cantidad_recibida' => ['required_with:items', 'numeric', 'gt:0'],
            'items.*.costo_unitario' => ['nullable', 'numeric', 'min:0'],
            'items.*.lote' => ['nullable', 'string', 'max:100'],
            'items.*.fecha_vencimiento' => ['nullable', 'date'],
        ];
    }
}
