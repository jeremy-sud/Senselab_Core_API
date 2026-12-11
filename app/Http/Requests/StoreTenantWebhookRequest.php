<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Rules\ValidateWebhookUrlRule;
use Illuminate\Foundation\Http\FormRequest;

class StoreTenantWebhookRequest extends FormRequest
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
            'name' => ['nullable', 'string', 'max:100'],
            'url' => ['required', 'string', 'url', 'max:500', new ValidateWebhookUrlRule()],
            'events' => ['required', 'array', 'min:1'],
            'events.*' => ['required', 'string', 'max:100'],
            'active' => ['sometimes', 'boolean'],
        ];
    }
}
