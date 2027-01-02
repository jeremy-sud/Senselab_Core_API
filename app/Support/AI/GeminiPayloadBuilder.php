<?php

declare(strict_types=1);

namespace App\Support\AI;

use App\Services\AI\AiPiiRedactor;

/**
 * Constructor y extractor de payloads nativos de Google Gemini API v2 (FASE 71.1):
 * `systemInstruction`, `contents`, `generationConfig` (`responseMimeType` + `responseSchema`)
 * y metadatos de uso de tokens.
 */
final class GeminiPayloadBuilder
{
    /**
     * @param  array<string, mixed>  $context
     * @param  array<string, mixed>  $options
     * @return array<string, mixed>
     */
    public static function buildGeneratePayload(
        string $message,
        array $context,
        array $options,
        bool $redactPii,
        AiPiiRedactor $piiRedactor,
    ): array {
        $contents = [];

        if (! empty($context['history']) && is_array($context['history'])) {
            foreach ($piiRedactor->sanitizeHistory($context['history'], $redactPii) as $msg) {
                $role = $msg['role'] === 'assistant' ? 'model' : 'user';
                $contents[] = [
                    'role' => $role,
                    'parts' => [['text' => $msg['content']]],
                ];
            }
        }

        $safeMessage = $redactPii ? $piiRedactor->redactText($message) : $message;
        $contents[] = [
            'role' => 'user',
            'parts' => [['text' => $safeMessage]],
        ];

        $generationConfig = [
            'temperature' => $options['temperature'] ?? config('gemini.generation.temperature', 0.7),
            'topP' => config('gemini.generation.top_p', 0.95),
            'topK' => config('gemini.generation.top_k', 40),
            'maxOutputTokens' => $options['max_tokens'] ?? config('gemini.generation.max_output_tokens', 2048),
        ];

        if (isset($options['response_schema']) && is_array($options['response_schema'])) {
            $generationConfig['responseMimeType'] = 'application/json';
            $generationConfig['responseSchema'] = $options['response_schema'];
        } elseif (isset($options['response_mime_type']) && is_string($options['response_mime_type'])) {
            $generationConfig['responseMimeType'] = $options['response_mime_type'];
        }

        $payload = [
            'contents' => $contents,
            'generationConfig' => $generationConfig,
            'safetySettings' => config('gemini.safety_settings', []),
        ];

        // Campo nativo systemInstruction (FASE 71.1 — reemplaza turnos artificiales)
        $systemPrompt = $context['system_prompt'] ?? $context['system'] ?? null;
        if (is_string($systemPrompt) && trim($systemPrompt) !== '') {
            $safeSystem = $redactPii ? $piiRedactor->redactText($systemPrompt) : $systemPrompt;
            $payload['systemInstruction'] = [
                'parts' => [['text' => $safeSystem]],
            ];
        }

        return $payload;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public static function extractCandidateText(array $data): string
    {
        $parts = $data['candidates'][0]['content']['parts'] ?? [];
        if (! is_array($parts)) {
            return '';
        }

        $chunks = [];
        foreach ($parts as $part) {
            if (is_array($part) && isset($part['text']) && is_string($part['text'])) {
                $chunks[] = $part['text'];
            }
        }

        return implode("\n", $chunks);
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{prompt_tokens: int, completion_tokens: int, total_tokens: int}
     */
    public static function extractUsageMetadata(array $data): array
    {
        $prompt = (int) ($data['usageMetadata']['promptTokenCount'] ?? 0);
        $completion = (int) ($data['usageMetadata']['candidatesTokenCount'] ?? 0);
        $total = (int) ($data['usageMetadata']['totalTokenCount'] ?? ($prompt + $completion));

        return [
            'prompt_tokens' => $prompt,
            'completion_tokens' => $completion,
            'total_tokens' => $total,
        ];
    }
}
