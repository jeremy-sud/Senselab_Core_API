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
            'scopes' => ['sometimes', 'array', 'max:20'],
            'scopes.*' => ['string', 'max:50', 'regex:/^[a-z0-9:_*.-]+$/i'],
            'expires_at' => ['sometimes', 'nullable', 'date', 'after:now'],
            'allowed_ips' => ['sometimes', 'nullable', 'array', 'max:50'],
            'allowed_ips.*' => [
                'string',
                'max:64',
                function (string $attribute, mixed $value, \Closure $fail): void {
                    if (! is_string($value) || ! $this->isValidIpOrCidr(trim($value))) {
                        $fail("El valor de {$attribute} debe ser una dirección IPv4/IPv6 o rango CIDR válido.");
                    }
                },
            ],
        ];
    }

    private function isValidIpOrCidr(string $value): bool
    {
        if (! str_contains($value, '/')) {
            return filter_var($value, FILTER_VALIDATE_IP) !== false;
        }

        [$ip, $prefixRaw] = explode('/', $value, 2);
        if (! ctype_digit($prefixRaw)) {
            return false;
        }

        $prefix = (int) $prefixRaw;
        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) !== false) {
            return $prefix >= 0 && $prefix <= 32;
        }

        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6) !== false) {
            return $prefix >= 0 && $prefix <= 128;
        }

        return false;
    }
}
