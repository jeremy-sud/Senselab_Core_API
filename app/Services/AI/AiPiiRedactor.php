<?php

declare(strict_types=1);

namespace App\Services\AI;

/**
 * Redactor y tokenizador de PII (Personally Identifiable Information)
 * y constructor de delimitadores anti-prompt-injection antes de enviar
 * contexto a proveedores externos de LLM (Gemini / OpenAI).
 */
class AiPiiRedactor
{
    /**
     * Redacta correos electrónicos, IBANs de Costa Rica, cédulas con guiones,
     * teléfonos y números de tarjeta de crédito/débito.
     */
    public function redactText(string $text): string
    {
        if ($text === '') {
            return '';
        }

        // 1. Correos electrónicos
        $redacted = (string) preg_replace(
            '/[A-Z0-9._%+\-]+@[A-Z0-9.\-]+\.[A-Z]{2,}/i',
            '[REDACTED_EMAIL]',
            $text
        );

        // 2. IBAN Costa Rica (CR + 20 dígitos, con o sin espacios)
        $redacted = (string) preg_replace(
            '/\bCR\d{2}(?:\s?\d{4}){4}\s?\d{2}\b/i',
            '[REDACTED_IBAN]',
            $redacted
        );

        // 3. Tarjetas de pago (13 a 19 dígitos con espacios/guiones opcionales)
        $redacted = (string) preg_replace(
            '/\b(?:4\d{3}|5[1-5]\d{2}|3[47]\d{2}|6(?:011|5\d{2}))(?:[\s\-]?\d{4}){2,3}(?:[\s\-]?\d{1,3})?\b/',
            '[REDACTED_CARD]',
            $redacted
        );

        // 4. Cédula física (1-1234-5678) y cédula jurídica (3-101-123456) de Costa Rica
        $redacted = (string) preg_replace(
            '/\b(?:[1-9]-\d{4}-\d{4}|3-\d{3}-\d{6})\b/',
            '[REDACTED_ID]',
            $redacted
        );

        // 5. Teléfonos Costa Rica (+506 8888-8888, 506-2222-3333, 8888-9999)
        $redacted = (string) preg_replace(
            '/(?<!\d)(?:\+?506[\s\-]?[245678]\d{3}[\s\-]?\d{4}|[245678]\d{3}-\d{4})(?!\d)/',
            '[REDACTED_PHONE]',
            $redacted
        );

        return $redacted;
    }

    /**
     * Redacta recursivamente valores string de un arreglo de contexto.
     *
     * @param array<string|int, mixed> $payload
     * @return array<string|int, mixed>
     */
    public function redactPayload(array $payload): array
    {
        $sanitized = [];

        foreach ($payload as $key => $value) {
            if (is_string($value)) {
                $sanitized[$key] = $this->redactText($value);
            } elseif (is_array($value)) {
                $sanitized[$key] = $this->redactPayload($value);
            } else {
                $sanitized[$key] = $value;
            }
        }

        return $sanitized;
    }

    /**
     * Sanitiza un historial de chat eliminando cualquier rol distinto a user/assistant
     * (previniendo inyección de rol system/tool desde el cliente).
     *
     * @param array<int, mixed> $history
     * @param bool $redactPii
     * @return array<int, array{role: 'user'|'assistant', content: string}>
     */
    public function sanitizeHistory(array $history, bool $redactPii = true): array
    {
        $clean = [];

        foreach ($history as $item) {
            if (!is_array($item)) {
                continue;
            }

            $role = isset($item['role']) && is_string($item['role']) ? strtolower(trim($item['role'])) : '';
            $content = isset($item['content']) && is_string($item['content']) ? trim($item['content']) : '';

            if (!in_array($role, ['user', 'assistant'], true) || $content === '') {
                continue;
            }

            /** @var 'user'|'assistant' $safeRole */
            $safeRole = $role;

            $clean[] = [
                'role' => $safeRole,
                'content' => $redactPii ? $this->redactText($content) : $content,
            ];
        }

        return array_slice($clean, -20);
    }

    /**
     * Envuelve datos provenientes del ERP o del usuario con delimitadores explícitos
     * que neutralizan intentos de prompt injection.
     */
    public function wrapUntrustedData(string $tag, string $content): string
    {
        $safeTag = preg_replace('/[^A-Z0-9_]/', '', strtoupper($tag)) ?: 'DATA';
        $escapedContent = str_replace(["<{$safeTag}>", "</{$safeTag}>"], '', $content);

        return "<{$safeTag}>\n{$escapedContent}\n</{$safeTag}>";
    }
}
