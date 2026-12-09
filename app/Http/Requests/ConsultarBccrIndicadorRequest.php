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
