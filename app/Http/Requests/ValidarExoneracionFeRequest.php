<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class ValidarExoneracionFeRequest extends FormRequest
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
            'autorizacion' => 'required|string|min:4|max:40',
            'identificacion_receptor' => 'nullable|string|max:20',
            'codigo_cabys' => 'nullable|string|max:20',
            'refresh' => 'nullable|boolean',
        ];
    }
}
