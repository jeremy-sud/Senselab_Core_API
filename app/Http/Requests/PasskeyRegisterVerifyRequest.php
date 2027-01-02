<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class PasskeyRegisterVerifyRequest extends FormRequest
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
            'challenge_id' => ['required', 'string', 'max:128'],
            'name' => ['required', 'string', 'min:1', 'max:120'],
            'client_data_json' => ['required', 'string', 'max:8192'],
            'attestation_object' => ['required', 'string', 'max:16384'],
            'transports' => ['nullable', 'array', 'max:8'],
            'transports.*' => ['string', 'max:32'],
        ];
    }
}
