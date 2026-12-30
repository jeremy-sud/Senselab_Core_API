<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class CalcularAguinaldoRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'anio' => ['nullable', 'integer', 'min:2000', 'max:2100'],
            'salarios_mensuales' => ['nullable', 'array', 'min:1', 'max:12'],
            'salarios_mensuales.*' => ['numeric', 'min:0'],
            'meses_trabajados' => ['nullable', 'integer', 'min:1', 'max:12'],
        ];
    }
}
