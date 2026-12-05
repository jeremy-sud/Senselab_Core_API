<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class RetryFailedJobsRequest extends FormRequest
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
            'uuid' => ['required_without:all', 'nullable', 'string', 'max:64'],
            'all' => ['required_without:uuid', 'nullable', 'boolean'],
        ];
    }
}
