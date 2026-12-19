<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Request de validación para actualizar órdenes de compra
 *
 * @author Jeremy Arias Solano <deadmooncr@gmail.com>
 * @copyright 2025 Senselab
 */
class UpdateOrdenCompraRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'fecha_orden' => ['sometimes', 'required', 'date'],
            'fecha_entrega_esperada' => ['nullable', 'date', 'after_or_equal:fecha_orden'],
            'estado' => ['sometimes', 'required', 'in:borrador,pendiente,aprobada,recibida,cancelada'],
            'observaciones' => ['nullable', 'string', 'max:2000'],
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
            'fecha_orden.required' => 'La fecha de orden es obligatoria',
            'fecha_entrega_esperada.after_or_equal' => 'La fecha de entrega debe ser igual o posterior a la fecha de orden',
            'estado.in' => 'Estado inválido (borrador, pendiente, aprobada, recibida, cancelada)',
        ];
    }

    /**
     * Validación adicional: solo permitir editar en estado borrador o pendiente
     */
    /**
     * @param \Illuminate\Validation\Validator $validator
     */
    /**
     * Configure the validator instance.
     *
     * @param \Illuminate\Validation\Validator $validator
     * @return void
     */
    public function withValidator(\Illuminate\Validation\Validator $validator): void
    {
        $validator->after(function ($validator) {
            $routeOrden = $this->route('ordenes_compra');
            $orden = $routeOrden instanceof \App\Models\OrdenCompra
                ? $routeOrden
                : \App\Models\OrdenCompra::find((int) $routeOrden);

            if ($orden instanceof \App\Models\OrdenCompra && !in_array($orden->estado, ['borrador', 'pendiente'])) {
                $validator->errors()->add(
                    'estado',
                    'Solo se pueden editar órdenes en estado borrador o pendiente'
                );
            }
        });
    }
}
