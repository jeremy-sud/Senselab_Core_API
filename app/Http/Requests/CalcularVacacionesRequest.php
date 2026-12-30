<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class CalcularVacacionesRequest extends FormRequest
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
            'salario_mensual' => ['nullable', 'numeric', 'min:0'],
            'meses_trabajados' => ['nullable', 'integer', 'min:0', 'max:600'],
            'dias_disfrutados' => ['nullable', 'numeric', 'min:0'],
            'fecha_corte' => ['nullable', 'date'],
        ];
    }
}
