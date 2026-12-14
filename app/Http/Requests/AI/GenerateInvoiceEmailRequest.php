<?php

declare(strict_types=1);

namespace App\Http\Requests\AI;

use Illuminate\Foundation\Http\FormRequest;

class GenerateInvoiceEmailRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'factura_id' => ['required_without:venta_id', 'nullable', 'integer', 'min:1'],
            'venta_id' => ['required_without:factura_id', 'nullable', 'integer', 'min:1'],
            'include_details' => ['nullable', 'boolean'],
        ];
    }
}
