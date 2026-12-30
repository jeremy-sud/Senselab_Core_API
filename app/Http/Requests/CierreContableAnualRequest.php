<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class CierreContableAnualRequest extends FormRequest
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
            'anio' => ['required', 'integer', 'min:2000', 'max:2100'],
            'cuenta_resultados_acumulados_id' => ['nullable', 'integer', 'exists:cuentas_contables,id'],
            'cerrar_periodo' => ['nullable', 'boolean'],
            'preview' => ['nullable', 'boolean'],
        ];
    }
}
