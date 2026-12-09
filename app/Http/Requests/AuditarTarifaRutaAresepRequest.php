<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class AuditarTarifaRutaAresepRequest extends FormRequest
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
            'codigo_ruta_aresep' => ['nullable', 'string', 'max:120'],
            'refresh' => ['nullable', 'boolean'],
        ];
    }
}
