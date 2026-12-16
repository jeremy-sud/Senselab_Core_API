<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Request de validación para crear órdenes de compra
 *
 * @author Jeremy Arias Solano <deadmooncr@gmail.com>
 * @copyright 2025 Senselab
 */
class StoreOrdenCompraRequest extends FormRequest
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
            'proveedor_id' => ['required', Rule::exists('proveedores', 'id')->where('empresa_id', $empresaId)],
            'usuario_id' => ['required', Rule::exists('usuarios', 'id')->where('empresa_id', $empresaId)],
            'fecha_orden' => ['required', 'date'],
            'fecha_entrega_esperada' => ['nullable', 'date', 'after_or_equal:fecha_orden'],
            'estado' => ['required', 'in:borrador,pendiente,aprobada,recibida,cancelada'],
            'observaciones' => ['nullable', 'string', 'max:2000'],
            'detalles' => ['required', 'array', 'min:1'],
            'detalles.*.producto_id' => ['required', Rule::exists('productos', 'id')->where('empresa_id', $empresaId)],
            'detalles.*.cantidad' => ['required', 'numeric', 'min:0.01'],
            'detalles.*.precio_unitario' => ['required', 'numeric', 'min:0'],
            'detalles.*.descuento' => ['nullable', 'numeric', 'min:0'],
            'detalles.*.descripcion' => ['nullable', 'string', 'max:1000'],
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
            'proveedor_id.required' => 'El proveedor es obligatorio',
            'usuario_id.required' => 'El usuario es obligatorio',
            'fecha_orden.required' => 'La fecha de orden es obligatoria',
            'fecha_entrega_esperada.after_or_equal' => 'La fecha de entrega debe ser igual o posterior a la fecha de orden',
            'estado.required' => 'El estado es obligatorio',
            'estado.in' => 'Estado inválido',
            'detalles.required' => 'Debe agregar al menos un detalle',
            'detalles.min' => 'Debe agregar al menos un detalle',
            'detalles.*.producto_id.required' => 'El producto es obligatorio en cada detalle',
            'detalles.*.cantidad.required' => 'La cantidad es obligatoria',
            'detalles.*.cantidad.min' => 'La cantidad debe ser mayor a 0',
            'detalles.*.precio_unitario.required' => 'El precio unitario es obligatorio',
        ];
    }
}
