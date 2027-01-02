<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class VerifyStepUpMfaRequest extends FormRequest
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
            'code' => ['nullable', 'string', 'max:32', 'required_without:credential_id'],
            'challenge_id' => ['nullable', 'string', 'max:128', 'required_with:credential_id'],
            'credential_id' => ['nullable', 'string', 'max:512', 'required_without:code'],
            'client_data_json' => ['nullable', 'string', 'max:8192', 'required_with:credential_id'],
            'authenticator_data' => ['nullable', 'string', 'max:8192', 'required_with:credential_id'],
            'signature' => ['nullable', 'string', 'max:4096', 'required_with:credential_id'],
        ];
    }
}
