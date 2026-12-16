<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class EstimarCombustibleRutaRequest extends FormRequest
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
            'rendimiento_km_litro' => 'nullable|numeric|min:0.5|max:50',
            'tipo_combustible' => 'nullable|string|in:diesel,super,regular,gasolina_super,gasolina_regular',
            'refresh' => 'nullable|boolean',
        ];
    }
}
