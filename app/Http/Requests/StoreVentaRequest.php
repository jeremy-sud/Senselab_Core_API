<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Request de validación para crear ventas
 *
 * @author Jeremy Arias Solano <deadmooncr@gmail.com>
 * @copyright 2025 Senselab
 */
class StoreVentaRequest extends FormRequest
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
        $authUser = $this->user();
        $empresaId = $authUser !== null ? (int) $authUser->empresa_id : 0;

        return [
            'sucursal_id' => ['required', Rule::exists('sucursales', 'id')->where('empresa_id', $empresaId)],
            'cliente_id' => ['required', Rule::exists('clientes', 'id')->where('empresa_id', $empresaId)],
            'usuario_id' => ['required', Rule::exists('usuarios', 'id')->where('empresa_id', $empresaId)],
            'almacen_id' => ['nullable', Rule::exists('almacenes', 'id')->where('empresa_id', $empresaId)],
            'forma_pago_id' => ['nullable', 'exists:formas_pago,id'],
            'fecha_venta' => ['required', 'date'],
            'tipo_comprobante' => ['required', 'in:factura,tiquete,nota_credito,nota_debito'],
            'tipo_pago' => ['nullable', 'string', 'max:50'],
            'estado' => ['nullable', 'string', 'max:50'],
            'observaciones' => ['nullable', 'string', 'max:2000'],
            'detalles' => ['required', 'array', 'min:1'],
            'detalles.*.producto_id' => ['required', Rule::exists('productos', 'id')->where('empresa_id', $empresaId)],
            'detalles.*.cantidad' => ['required', 'numeric', 'min:0.01'],
            'detalles.*.precio_unitario' => ['required', 'numeric', 'min:0'],
            'detalles.*.descuento' => ['nullable', 'numeric', 'min:0'],
            'detalles.*.porcentaje_impuesto' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'detalles.*.descripcion' => ['nullable', 'string', 'max:1000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    /**
     * Get the error messages for the defined validation rules.
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'sucursal_id.required' => 'La sucursal es obligatoria',
            'cliente_id.required' => 'El cliente es obligatorio',
            'usuario_id.required' => 'El usuario es obligatorio',
            'forma_pago_id.required' => 'La forma de pago es obligatoria',
            'fecha_venta.required' => 'La fecha de venta es obligatoria',
            'tipo_comprobante.required' => 'El tipo de comprobante es obligatorio',
            'tipo_comprobante.in' => 'Tipo de comprobante inválido',
            'detalles.required' => 'Debe agregar al menos un detalle a la venta',
            'detalles.min' => 'Debe agregar al menos un detalle a la venta',
            'detalles.*.producto_id.required' => 'El producto es obligatorio en cada detalle',
            'detalles.*.cantidad.required' => 'La cantidad es obligatoria',
            'detalles.*.cantidad.min' => 'La cantidad debe ser mayor a 0',
            'detalles.*.precio_unitario.required' => 'El precio unitario es obligatorio',
            'detalles.*.precio_unitario.min' => 'El precio debe ser mayor o igual a 0',
        ];
    }
}
