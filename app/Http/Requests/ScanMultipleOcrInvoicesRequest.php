<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class ScanMultipleOcrInvoicesRequest extends FormRequest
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
            'files' => 'required|array|max:5',
            'files.*' => [
                'file',
                'mimes:jpeg,jpg,png,webp,pdf',
                'max:20480',
            ],
            'async' => ['nullable', 'boolean'],
            'webhook_url' => ['nullable', 'url', 'max:500'],
        ];
    }
}
