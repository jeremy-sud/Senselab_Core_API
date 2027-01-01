<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class UpdateUserPreferencesRequest extends FormRequest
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
            'newsletter' => ['required_without:subscribe_newsletter', 'boolean'],
            'subscribe_newsletter' => ['required_without:newsletter', 'boolean'],
        ];
    }
}
