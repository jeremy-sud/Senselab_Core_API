<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class ConsultarCabysPublicoRequest extends FormRequest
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
            'q' => 'required_without:codigo|nullable|string|min:2|max:120',
            'codigo' => 'required_without:q|nullable|string|min:4|max:20',
            'top' => 'nullable|integer|min:1|max:50',
            'sincronizar' => 'nullable|boolean',
        ];
    }
}
