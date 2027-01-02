<?php

declare(strict_types=1);

namespace App\Services\Auth;

use InvalidArgumentException;

/**
 * Implementación de TOTP (RFC 6238) sobre HOTP (RFC 4226) con SHA-1, 6 dígitos y
 * intervalos de 30 s: el perfil que usan Google Authenticator, Authy, 1Password, etc.
 *
 * No depende de librerías externas ni de servicios de terceros: el secreto jamás
 * sale del servidor salvo en la respuesta de enrolamiento al propio usuario.
 */
class TotpService
{
    public const PERIOD = 30;

    public const DIGITS = 6;

    /** Intervalos de tolerancia hacia atrás y adelante por desfase de reloj (±30 s). */
    public const WINDOW = 1;

    private const BASE32_ALPHABET = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';

    /**
     * Genera un secreto aleatorio de 160 bits (recomendación de la RFC 4226) en base32.
     */
    public function generateSecret(): string
    {
        return $this->base32Encode(random_bytes(20));
    }

    /**
     * URI estándar "otpauth://" que las apps autenticadoras importan (manual o por QR).
     */
    public function provisioningUri(string $secret, string $accountName, string $issuer = 'Senselab'): string
    {
        $label = rawurlencode($issuer) . ':' . rawurlencode($accountName);

        return sprintf(
            'otpauth://totp/%s?secret=%s&issuer=%s&algorithm=SHA1&digits=%d&period=%d',
            $label,
            $secret,
            rawurlencode($issuer),
            self::DIGITS,
            self::PERIOD
        );
    }

    /**
     * Código TOTP vigente para un instante dado.
     */
    public function codeAt(string $secret, int $timestamp): string
    {
        return $this->hotp($secret, intdiv($timestamp, self::PERIOD));
    }

    /**
     * Verifica un código dentro de la ventana de tolerancia.
     *
     * @param  int|null  $afterStep  Último intervalo ya consumido. Solo se aceptan intervalos
     *                               estrictamente posteriores, lo que impide reutilizar un código.
     * @return int|null  Intervalo (time step) que coincidió, o null si el código no es válido.
     */
    public function verify(string $secret, string $code, ?int $afterStep = null, ?int $now = null): ?int
    {
        if (!preg_match('/^\d{' . self::DIGITS . '}$/', $code)) {
            return null;
        }

        $currentStep = intdiv($now ?? \Carbon\Carbon::now()->getTimestamp(), self::PERIOD);
        $matchedStep = null;

        // Se recorren todos los intervalos sin cortar al primer acierto para que el
        // tiempo de respuesta no dependa de la posición del acierto.
        for ($offset = -self::WINDOW; $offset <= self::WINDOW; $offset++) {
            $step = $currentStep + $offset;

            if ($step < 0 || ($afterStep !== null && $step <= $afterStep)) {
                continue;
            }

            if (hash_equals($this->hotp($secret, $step), $code)) {
                $matchedStep = $step;
            }
        }

        return $matchedStep;
    }

    private function hotp(string $secret, int $counter): string
    {
        $key = $this->base32Decode($secret);

        // Contador como entero de 64 bits big-endian.
        $hash = hash_hmac('sha1', pack('J', $counter), $key, true);

        $offset = ord($hash[19]) & 0x0F;
        $unpacked = unpack('N', substr($hash, $offset, 4));
        $binary = (is_array($unpacked) ? (int) $unpacked[1] : 0) & 0x7FFFFFFF;

        return str_pad((string) ($binary % (10 ** self::DIGITS)), self::DIGITS, '0', STR_PAD_LEFT);
    }

    private function base32Encode(string $data): string
    {
        $bits = '';
        foreach (str_split($data) as $char) {
            $bits .= str_pad(decbin(ord($char)), 8, '0', STR_PAD_LEFT);
        }

        $encoded = '';
        foreach (str_split($bits, 5) as $chunk) {
            $index = (int) bindec(str_pad($chunk, 5, '0', STR_PAD_RIGHT));
            $encoded .= self::BASE32_ALPHABET[$index];
        }

        return $encoded;
    }

    private function base32Decode(string $secret): string
    {
        $secret = strtoupper(rtrim(str_replace(' ', '', $secret), '='));

        $bits = '';
        foreach (str_split($secret) as $char) {
            $position = strpos(self::BASE32_ALPHABET, $char);
            if ($position === false) {
                throw new InvalidArgumentException('El secreto TOTP contiene caracteres que no son base32.');
            }
            $bits .= str_pad(decbin($position), 5, '0', STR_PAD_LEFT);
        }

        $decoded = '';
        foreach (str_split($bits, 8) as $byte) {
            if (strlen($byte) === 8) {
                $decoded .= chr((int) bindec($byte));
            }
        }

        return $decoded;
    }
}
