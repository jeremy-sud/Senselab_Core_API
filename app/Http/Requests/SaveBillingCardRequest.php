<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class SaveBillingCardRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $brand = $this->input('brand');
        if (is_string($brand)) {
            $this->merge(['brand' => strtolower(trim($brand))]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'brand' => ['required', 'string', 'in:visa,mastercard,amex,discover,generic'],
            'last4' => ['required', 'string', 'regex:/^\d{4}$/'],
            'expDate' => ['required', 'string', 'regex:/^(0[1-9]|1[0-2])\/\d{2}(\d{2})?$/'],
            'holder' => ['required', 'string', 'min:2', 'max:120'],
            'stripe_payment_method_id' => ['sometimes', 'nullable', 'string', 'max:120'],
            // PCI-DSS: rechazar explícitamente datos crudos de tarjeta (PAN/CVC)
            'number' => ['prohibited'],
            'card_number' => ['prohibited'],
            'cvc' => ['prohibited'],
            'cvv' => ['prohibited'],
        ];
    }
}
