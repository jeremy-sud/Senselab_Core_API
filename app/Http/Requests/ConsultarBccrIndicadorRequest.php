<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class ConsultarBccrIndicadorRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $normalized = [];

        foreach (['sub_niveles', 'refresh'] as $field) {
            if ($this->has($field) && is_string($this->input($field))) {
                $parsed = filter_var($this->input($field), FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
                if ($parsed !== null) {
                    $normalized[$field] = $parsed;
                }
            }
        }

        if ($normalized !== []) {
            $this->merge($normalized);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'indicador' => ['required', 'string', 'regex:/^([0-9]{1,8}|tc_compra|tc_venta|tbp|tpm|ipc)$/i'],
            'fecha_inicio' => ['required', 'date'],
            'fecha_fin' => ['required', 'date', 'after_or_equal:fecha_inicio'],
            'sub_niveles' => ['nullable', 'boolean'],
            'refresh' => ['nullable', 'boolean'],
        ];
    }
}
