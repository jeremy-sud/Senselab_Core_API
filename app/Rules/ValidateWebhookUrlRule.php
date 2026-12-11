<?php

declare(strict_types=1);

namespace App\Rules;

use App\Services\Http\SafeWebhookHttpClient;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Validación de URL para Webhooks - Prevención de SSRF Cero-Bypass.
 *
 * Delega la validación íntegra a SafeWebhookHttpClient para garantizar
 * paridad exacta entre el registro del webhook y su entrega en runtime:
 * - Allowlist de esquema (https en prod; http/https en dev/test) y puertos ([443] o [80, 443]).
 * - Resolución completa de registros A y AAAA bloqueando rangos privados, reservados,
 *   metadata cloud, CGNAT (100.64.0.0/10), ULA (fc00::/7), link-local (fe80::/10)
 *   e IPv4-mapped IPv6 (::ffff:0:0/96) con máscara CIDR exacta a nivel de bit.
 */
class ValidateWebhookUrlRule implements ValidationRule
{
    private SafeWebhookHttpClient $httpClient;

    public function __construct(?SafeWebhookHttpClient $httpClient = null)
    {
        $this->httpClient = $httpClient ?? app(SafeWebhookHttpClient::class);
    }

    /**
     * Validar URL de webhook.
     */
    public function validate(
        string $attribute,
        mixed $value,
        Closure $fail
    ): void {
        if (! is_string($value)) {
            $fail(__('validation.url', ['attribute' => $attribute]));

            return;
        }

        $result = $this->httpClient->validateUrl($value);

        if ($result['valid']) {
            return;
        }

        $errorKey = $result['error_key'] ?? 'invalid_url';
        $params = $result['error_params'];

        if ($errorKey === 'invalid_url') {
            $fail(__('validation.url', ['attribute' => $attribute]));

            return;
        }

        $fail(__("validation.custom.webhook_url.{$errorKey}", $params));
    }
}
