<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StoreComprobanteRecibidoElectronicoRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Mapea alias legacy (`tipo_documento_dgt`, `fecha_emision_comprobante`, `total_comprobante`,
     * `total_impuesto`, `xml_contenido`) hacia las columnas canónicas de BD (FASE 67.1 — B-01).
     */
    protected function prepareForValidation(): void
    {
        $aliases = [
            'tipo_documento' => 'tipo_documento_dgt',
            'fecha_emision' => 'fecha_emision_comprobante',
            'monto_total' => 'total_comprobante',
            'monto_impuesto' => 'total_impuesto',
            'xml_original' => 'xml_contenido',
        ];

        $merge = [];
        foreach ($aliases as $canonical => $legacy) {
            if (! $this->has($canonical) && $this->has($legacy)) {
                $merge[$canonical] = $this->input($legacy);
            }
        }

        if ($merge !== []) {
            $this->merge($merge);
        }
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'proveedor_id' => 'nullable|exists:proveedores,id',
            'clave_numerica' => 'required|string|size:50|unique:comprobantes_recibidos_electronicos,clave_numerica',
            'consecutivo' => 'nullable|string|max:20',
            'consecutivo_receptor' => 'nullable|string|max:20',
            'tipo_documento' => 'required|string|size:2|in:01,02,03,04,08,09',
            'fecha_emision' => 'required|date',
            'numero_cedula_emisor' => 'nullable|string|max:20',
            'nombre_emisor' => 'nullable|string|max:200',
            'moneda' => 'nullable|string|size:3|in:CRC,USD,EUR',
            'tipo_cambio' => 'nullable|numeric|min:0',
            'monto_impuesto' => 'nullable|numeric|min:0',
            'monto_impuesto_acreditable' => 'nullable|numeric|min:0',
            'monto_total_gasto_aplicable' => 'nullable|numeric|min:0',
            'monto_total' => 'required|numeric|min:0',
            'condicion_impuesto' => 'nullable|string|in:01,02,03,04,05',
            'codigo_actividad_receptor' => 'nullable|string|max:6',
            'xml_original' => 'nullable|string',
            'entrada_inventario_id' => 'nullable|exists:entradas_inventario,id',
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
            'clave_numerica.required' => 'La clave numérica es obligatoria',
            'clave_numerica.size' => 'La clave numérica debe tener exactamente 50 caracteres',
            'clave_numerica.unique' => 'Ya existe un comprobante con esta clave numérica',
            'tipo_documento.required' => 'El tipo de documento DGT es obligatorio',
            'tipo_documento.in' => 'El tipo de documento debe ser: 01, 02, 03, 04, 08 o 09',
            'fecha_emision.required' => 'La fecha de emisión es obligatoria',
            'monto_total.required' => 'El total del comprobante es obligatorio',
            'monto_total.min' => 'El total del comprobante debe ser mayor o igual a 0',
        ];
    }
}
