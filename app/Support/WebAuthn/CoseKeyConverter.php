<?php

declare(strict_types=1);

namespace App\Support\WebAuthn;

use InvalidArgumentException;

/**
 * Conversor de llaves públicas COSE (RFC 8152) a PEM SPKI estándar verificable
 * por `openssl_verify()` sin dependencias externas.
 *
 * Algoritmos soportados:
 * - ES256 (alg = -7): EC2 P-256 (secp256r1 / prime256v1)
 * - RS256 (alg = -257): RSA PKCS#1 v1.5 con SHA-256
 */
final class CoseKeyConverter
{
    public const ALG_ES256 = -7;

    public const ALG_RS256 = -257;

    /**
     * Prefijo DER SPKI estándar para clave pública EC secp256r1 (prime256v1) sin comprimir (65 bytes).
     */
    private const EC_P256_SPKI_PREFIX_HEX = '3059301306072a8648ce3d020106082a8648ce3d030107034200';

    /**
     * AlgorithmIdentifier DER para rsaEncryption (OID 1.2.840.113549.1.1.1 + NULL).
     */
    private const RSA_ALGO_ID_HEX = '300d06092a864886f70d0101010500';

    /**
     * Convierte un mapa COSE decodificado a `['pem' => string, 'algorithm' => int]`.
     *
     * @param  array<int|string, mixed>  $coseKey
     * @return array{pem: string, algorithm: int}
     */
    public static function toPem(array $coseKey): array
    {
        $kty = isset($coseKey[1]) && is_int($coseKey[1]) ? $coseKey[1] : null;
        $alg = isset($coseKey[3]) && is_int($coseKey[3]) ? $coseKey[3] : null;

        if ($kty === 2 && $alg === self::ALG_ES256) {
            return [
                'pem' => self::convertEc2P256ToPem($coseKey),
                'algorithm' => self::ALG_ES256,
            ];
        }

        if ($kty === 3 && $alg === self::ALG_RS256) {
            return [
                'pem' => self::convertRsaToPem($coseKey),
                'algorithm' => self::ALG_RS256,
            ];
        }

        throw new InvalidArgumentException(sprintf(
            'Algoritmo o tipo de clave COSE no soportado (kty=%s, alg=%s). Soportados: ES256 (-7) y RS256 (-257).',
            (string) ($kty ?? 'null'),
            (string) ($alg ?? 'null')
        ));
    }

    /**
     * Envuelve una clave pública DER SubjectPublicKeyInfo (ej. `getPublicKey()`) en PEM validado.
     */
    public static function spkiDerToPem(string $der): string
    {
        $pem = "-----BEGIN PUBLIC KEY-----\n"
            . chunk_split(base64_encode($der), 64, "\n")
            . "-----END PUBLIC KEY-----\n";

        $key = openssl_pkey_get_public($pem);
        if ($key === false) {
            throw new InvalidArgumentException('La clave pública SPKI resultante no es válida para OpenSSL.');
        }

        return $pem;
    }

    /**
     * @param  array<int|string, mixed>  $coseKey
     */
    private static function convertEc2P256ToPem(array $coseKey): string
    {
        $crv = isset($coseKey[-1]) && is_int($coseKey[-1]) ? $coseKey[-1] : null;
        if ($crv !== 1) {
            throw new InvalidArgumentException("Curva EC2 no soportada (crv={$crv}); solo P-256 (1).");
        }

        $x = isset($coseKey[-2]) && is_string($coseKey[-2]) ? $coseKey[-2] : null;
        $y = isset($coseKey[-3]) && is_string($coseKey[-3]) ? $coseKey[-3] : null;

        if ($x === null || $y === null || strlen($x) > 32 || strlen($y) > 32) {
            throw new InvalidArgumentException('Coordenadas X/Y inválidas en clave COSE EC2 P-256.');
        }

        $xPadded = str_pad($x, 32, "\x00", STR_PAD_LEFT);
        $yPadded = str_pad($y, 32, "\x00", STR_PAD_LEFT);

        $prefix = hex2bin(self::EC_P256_SPKI_PREFIX_HEX);
        if ($prefix === false) {
            throw new InvalidArgumentException('Prefijo DER EC P-256 inválido.');
        }

        $der = $prefix . "\x04" . $xPadded . $yPadded;

        return self::spkiDerToPem($der);
    }

    /**
     * @param  array<int|string, mixed>  $coseKey
     */
    private static function convertRsaToPem(array $coseKey): string
    {
        $n = isset($coseKey[-1]) && is_string($coseKey[-1]) ? $coseKey[-1] : null;
        $e = isset($coseKey[-2]) && is_string($coseKey[-2]) ? $coseKey[-2] : null;

        if ($n === null || $e === null || $n === '' || $e === '') {
            throw new InvalidArgumentException('Módulo/exponente inválidos en clave COSE RSA.');
        }

        $rsaPublicKey = self::asn1Sequence(self::asn1Integer($n) . self::asn1Integer($e));
        $bitString = "\x03" . self::asn1Length(strlen($rsaPublicKey) + 1) . "\x00" . $rsaPublicKey;

        $algoId = hex2bin(self::RSA_ALGO_ID_HEX);
        if ($algoId === false) {
            throw new InvalidArgumentException('Prefijo DER RSA inválido.');
        }

        $spki = self::asn1Sequence($algoId . $bitString);

        return self::spkiDerToPem($spki);
    }

    private static function asn1Integer(string $unsignedBytes): string
    {
        $bytes = ltrim($unsignedBytes, "\x00");
        if ($bytes === '') {
            $bytes = "\x00";
        }
        if ((ord($bytes[0]) & 0x80) !== 0) {
            $bytes = "\x00" . $bytes;
        }

        return "\x02" . self::asn1Length(strlen($bytes)) . $bytes;
    }

    private static function asn1Sequence(string $content): string
    {
        return "\x30" . self::asn1Length(strlen($content)) . $content;
    }

    private static function asn1Length(int $length): string
    {
        if ($length < 0x80) {
            return chr($length);
        }

        $hex = dechex($length);
        if (strlen($hex) % 2 !== 0) {
            $hex = '0' . $hex;
        }
        $bytes = hex2bin($hex);
        if ($bytes === false) {
            throw new InvalidArgumentException('Longitud ASN.1 inválida.');
        }

        return chr(0x80 | strlen($bytes)) . $bytes;
    }
}
