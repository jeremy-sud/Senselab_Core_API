<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Paso 2 del login: token de desafío + código TOTP (6 dígitos) o de recuperación (XXXXX-XXXXX).
 */
class MfaChallengeRequest extends FormRequest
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
            'mfa_token' => ['required', 'string', 'size:64'],
            'code' => ['required', 'string', 'max:20'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'mfa_token.required' => 'La verificación expiró. Inicie sesión de nuevo.',
            'mfa_token.size' => 'La verificación expiró. Inicie sesión de nuevo.',
            'code.required' => 'Ingrese el código de verificación.',
        ];
    }
}
