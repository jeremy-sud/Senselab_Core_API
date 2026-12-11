<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class ExchangeOAuthCodeRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'code' => ['required', 'string', 'size:128', 'regex:/^[a-f0-9]{128}$/i'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'code.required' => 'El código de intercambio OAuth es obligatorio.',
            'code.size' => 'El código de intercambio OAuth tiene un formato inválido.',
            'code.regex' => 'El código de intercambio OAuth tiene un formato inválido.',
        ];
    }
}
