<?php

declare(strict_types=1);

namespace App\Http\Requests\AI;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class GeneratePaymentReminderRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $empresaId = $this->user()?->empresa_id;

        return [
            'cliente_id' => [
                'required',
                'integer',
                Rule::exists('clientes', 'id')->where(fn ($q) => $q->where('empresa_id', $empresaId)),
            ],
            'factura_ids' => ['nullable', 'array', 'max:50'],
            'factura_ids.*' => ['integer', 'min:1'],
            'venta_ids' => ['nullable', 'array', 'max:50'],
            'venta_ids.*' => ['integer', 'min:1'],
            'cuenta_cobrar_ids' => ['nullable', 'array', 'max:50'],
            'cuenta_cobrar_ids.*' => ['integer', 'min:1'],
            'tone' => ['nullable', 'in:friendly,formal,urgent'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'cliente_id.required' => 'El ID del cliente es requerido.',
            'cliente_id.exists' => 'El cliente seleccionado no pertenece a esta empresa.',
            'tone.in' => 'El tono debe ser: friendly, formal o urgent.',
        ];
    }
}
