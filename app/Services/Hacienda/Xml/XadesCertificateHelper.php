<?php

declare(strict_types=1);

namespace App\Services\Hacienda\Xml;

/**
 * Utilidades criptográficas/X.509 puras para XAdES-EPES (RFC 4514 DN, serial 160-bit, DER/PEM, UUID v4 — FASE 61.4).
 */
class XadesCertificateHelper
{
    /**
     * Extraer el número de serie X.509 como entero decimal de precisión arbitraria (soporta 128-160 bits).
     *
     * @param array<string, mixed> $certInfo
     */
    public function extractSerialNumberDecimal(array $certInfo): string
    {
        $serialHex = $certInfo['serialNumberHex'] ?? null;
        if (is_string($serialHex) && $serialHex !== '') {
            $cleanHex = ltrim($serialHex, '0xX');
            if ($cleanHex !== '' && ctype_xdigit($cleanHex)) {
                return $this->hexToDecimal($cleanHex);
            }
        }

        $serial = (string) ($certInfo['serialNumber'] ?? '0');
        if (str_starts_with(strtolower($serial), '0x')) {
            $cleanHex = substr($serial, 2);
            if ($cleanHex !== '' && ctype_xdigit($cleanHex)) {
                return $this->hexToDecimal($cleanHex);
            }
        }

        if (ctype_digit($serial)) {
            return $serial;
        }

        if ($serial !== '' && ctype_xdigit($serial)) {
            return $this->hexToDecimal($serial);
        }

        return '0';
    }

    /**
     * Convertir hexadecimal arbitrariamente largo a decimal exacto (sin pérdida de precisión float).
     */
    public function hexToDecimal(string $hex): string
    {
        $hex = ltrim(strtolower($hex), '0');
        if ($hex === '') {
            return '0';
        }

        if (function_exists('gmp_init') && function_exists('gmp_strval')) {
            return gmp_strval(gmp_init($hex, 16), 10);
        }

        $dec = '0';
        $len = strlen($hex);
        for ($i = 0; $i < $len; $i++) {
            $dec = bcadd(bcmul($dec, '16', 0), (string) hexdec($hex[$i]), 0);
        }

        return $dec;
    }

    public function getCertificateDer(string $certificate): string
    {
        $certClean = $this->cleanCertificate($certificate);

        return (string) base64_decode($certClean, true);
    }

    public function cleanCertificate(string $cert): string
    {
        return str_replace(
            ['-----BEGIN CERTIFICATE-----', '-----END CERTIFICATE-----', "\n", "\r", ' '],
            '',
            $cert
        );
    }

    /**
     * Construir DN (Distinguished Name) del emisor del certificado según RFC 4514.
     *
     * @param array<string, mixed> $certInfo
     */
    public function buildIssuerDN(array $certInfo): string
    {
        /** @var array<string, mixed> $issuer */
        $issuer = is_array($certInfo['issuer'] ?? null) ? $certInfo['issuer'] : [];

        $parts = [];

        if (isset($issuer['CN'])) {
            $cn = is_array($issuer['CN']) ? (string) ($issuer['CN'][0] ?? '') : (string) $issuer['CN'];
            $parts[] = 'CN=' . $this->escapeRdn($cn);
        }
        if (isset($issuer['OU'])) {
            $ou = is_array($issuer['OU']) ? (string) ($issuer['OU'][0] ?? '') : (string) $issuer['OU'];
            $parts[] = 'OU=' . $this->escapeRdn($ou);
        }
        if (isset($issuer['O'])) {
            $o = is_array($issuer['O']) ? (string) ($issuer['O'][0] ?? '') : (string) $issuer['O'];
            $parts[] = 'O=' . $this->escapeRdn($o);
        }
        if (isset($issuer['C'])) {
            $c = is_array($issuer['C']) ? (string) ($issuer['C'][0] ?? '') : (string) $issuer['C'];
            $parts[] = 'C=' . $this->escapeRdn($c);
        }
        if (isset($issuer['serialNumber'])) {
            $sn = is_array($issuer['serialNumber']) ? (string) ($issuer['serialNumber'][0] ?? '') : (string) $issuer['serialNumber'];
            $parts[] = '2.5.4.5=#' . bin2hex($sn);
        }

        return implode(',', $parts);
    }

    /**
     * Escapar valor RDN según RFC 4514 en una sola pasada (sin doble escape de \).
     */
    public function escapeRdn(string $value): string
    {
        $escaped = strtr($value, [
            '\\' => '\\\\',
            ',' => '\\,',
            '+' => '\\+',
            '"' => '\\"',
            '<' => '\\<',
            '>' => '\\>',
            ';' => '\\;',
            '=' => '\\=',
        ]);

        if (str_starts_with($escaped, ' ') || str_starts_with($escaped, '#')) {
            $escaped = '\\' . $escaped;
        }

        if (str_ends_with($escaped, ' ') && !str_ends_with($escaped, '\\ ')) {
            $escaped = substr($escaped, 0, -1) . '\\ ';
        }

        return $escaped;
    }

    public function generateUuid(): string
    {
        $data = random_bytes(16);
        $data[6] = chr(ord($data[6]) & 0x0f | 0x40);
        $data[8] = chr(ord($data[8]) & 0x3f | 0x80);

        return vsprintf('%s%s%s%s%s%s%s%s', str_split(bin2hex($data), 4));
    }
}
