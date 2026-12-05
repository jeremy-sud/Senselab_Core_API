<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class D151ReportRequest extends FormRequest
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
            'anio' => ['nullable', 'integer', 'min:2020', 'max:2100'],
            'umbral' => ['nullable', 'numeric', 'min:0'],
            'formato' => ['nullable', 'in:json,csv'],
        ];
    }
}
