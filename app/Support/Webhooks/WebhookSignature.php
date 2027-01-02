<?php

declare(strict_types=1);

namespace App\Support\Webhooks;

/**
 * Firma y verificación criptográfica anti-replay para Webhooks v2 (FASE 68.3).
 *
 * Formato de cabecera `X-Webhook-Signature`: `t=<unix_timestamp>,v1=<hmac_sha256_hex>`
 * Mensaje firmado: `<unix_timestamp>.<raw_json_payload>`
 */
final class WebhookSignature
{
    public const VERSION = 'v1';

    /**
     * Genera la firma v2 con timestamp anti-replay.
     *
     * @return array{timestamp: string, signature: string, header: string}
     */
    public static function sign(string $payloadJson, string $secret, ?int $timestamp = null): array
    {
        $ts = (string) ($timestamp ?? time());
        $signedPayload = "{$ts}.{$payloadJson}";
        $hmac = hash_hmac('sha256', $signedPayload, $secret);

        return [
            'timestamp' => $ts,
            'signature' => $hmac,
            'header' => sprintf('t=%s,%s=%s', $ts, self::VERSION, $hmac),
        ];
    }

    /**
     * Verifica la firma `X-Webhook-Signature` validando integridad HMAC en tiempo constante
     * y ventana temporal anti-replay (`toleranceSeconds`, por defecto 300s).
     */
    public static function verify(
        string $payloadJson,
        string $signatureHeader,
        string $secret,
        int $toleranceSeconds = 300,
        ?int $now = null
    ): bool {
        $parsed = self::parseHeader($signatureHeader);
        if ($parsed === null) {
            return false;
        }

        $currentTs = $now ?? time();
        if ($toleranceSeconds > 0 && abs($currentTs - $parsed['timestamp']) > $toleranceSeconds) {
            return false;
        }

        $expected = hash_hmac('sha256', "{$parsed['timestamp']}.{$payloadJson}", $secret);

        return hash_equals($expected, $parsed['v1']);
    }

    /**
     * @return array{timestamp: int, v1: string}|null
     */
    public static function parseHeader(string $header): ?array
    {
        $parts = array_filter(array_map('trim', explode(',', $header)));
        $timestamp = null;
        $v1 = null;

        foreach ($parts as $part) {
            if (str_starts_with($part, 't=')) {
                $rawTs = substr($part, 2);
                if (ctype_digit($rawTs)) {
                    $timestamp = (int) $rawTs;
                }
            } elseif (str_starts_with($part, 'v1=')) {
                $rawSig = substr($part, 3);
                if ($rawSig !== '' && ctype_xdigit($rawSig)) {
                    $v1 = strtolower($rawSig);
                }
            }
        }

        if ($timestamp === null || $v1 === null) {
            return null;
        }

        return [
            'timestamp' => $timestamp,
            'v1' => $v1,
        ];
    }
}
