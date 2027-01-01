<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StoreTenantApiKeyRequest extends FormRequest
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
            'name' => ['required', 'string', 'max:100'],
            'environment' => ['sometimes', 'nullable', 'in:live,sandbox'],
            'scopes' => ['sometimes', 'array', 'max:10'],
            'scopes.*' => ['string', 'max:50', 'regex:/^[a-z0-9:_-]+$/i'],
        ];
    }
}
