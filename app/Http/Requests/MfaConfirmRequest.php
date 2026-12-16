<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Confirmación del enrolamiento. Acepta el código en "code" o en "token" (nombre usado
 * por clientes anteriores) y ignora cualquier "secret" enviado: el secreto de referencia
 * es siempre el guardado en servidor.
 */
class MfaConfirmRequest extends FormRequest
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
            'code' => ['required_without:token', 'nullable', 'digits:6'],
            'token' => ['required_without:code', 'nullable', 'digits:6'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'code.required_without' => 'Ingrese el código de 6 dígitos.',
            'code.digits' => 'El código debe tener 6 dígitos.',
            'token.digits' => 'El código debe tener 6 dígitos.',
        ];
    }

    public function verificationCode(): string
    {
        return (string) ($this->input('code') ?? $this->input('token'));
    }
}
