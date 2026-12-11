<?php

declare(strict_types=1);

namespace App\Services\Auth;

use App\Exceptions\BusinessException;
use Firebase\JWT\JWK;
use Firebase\JWT\JWT;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Verificación criptográfica estricta de id_token RS256 emitido por Sign in with Apple.
 *
 * Descarga y cachea el JWKS oficial de Apple (https://appleid.apple.com/auth/keys),
 * valida la firma RS256 y exige claims estándar (iss, aud, exp, email, email_verified).
 */
class AppleOAuthService
{
    public const JWKS_URL = 'https://appleid.apple.com/auth/keys';
    public const EXPECTED_ISSUER = 'https://appleid.apple.com';
    public const JWKS_CACHE_KEY = 'oauth:apple:jwks';
    public const JWKS_TTL_SECONDS = 3600;

    /**
     * Valida criptográficamente el id_token de Apple y retorna los claims verificados.
     *
     * @return array{email: string, sub: string, email_verified: bool}
     *
     * @throws BusinessException
     */
    public function verifyIdToken(string $idToken): array
    {
        $parts = explode('.', trim($idToken));
        if (count($parts) !== 3) {
            throw new BusinessException('El formato del id_token de Apple es inválido.', 401);
        }

        $headerJson = $this->base64UrlDecode($parts[0]);
        $header = json_decode($headerJson, true);
        if (!is_array($header)) {
            throw new BusinessException('Encabezado JWT de Apple inválido.', 401);
        }

        $alg = $header['alg'] ?? null;
        $kid = $header['kid'] ?? null;
        if ($alg !== 'RS256' || !is_string($kid) || trim($kid) === '') {
            throw new BusinessException('Algoritmo o identificador de clave (kid) de Apple no permitido.', 401);
        }

        $clientId = config('services.apple.client_id');
        if (!is_string($clientId) || trim($clientId) === '') {
            throw new BusinessException('APPLE_CLIENT_ID no está configurado en el servidor.', 503);
        }

        $jwks = $this->fetchJwks(false);
        $keys = $this->parseJwks($jwks);

        if (!isset($keys[$kid])) {
            // Reintentar una vez refrescando JWKS en caso de rotación de claves de Apple
            $jwks = $this->fetchJwks(true);
            $keys = $this->parseJwks($jwks);
        }

        if (!isset($keys[$kid])) {
            throw new BusinessException('La clave pública (kid) del token de Apple no es reconocida.', 401);
        }

        try {
            $claims = JWT::decode($idToken, $keys);
        } catch (Throwable $e) {
            Log::warning('Fallo de verificación criptográfica en id_token de Apple', [
                'error' => $e->getMessage(),
            ]);

            throw new BusinessException('La firma o vigencia del id_token de Apple es inválida.', 401);
        }

        $iss = $claims->iss ?? null;
        if (!is_string($iss) || $iss !== self::EXPECTED_ISSUER) {
            throw new BusinessException('El emisor (iss) del token de Apple es inválido.', 401);
        }

        $aud = $claims->aud ?? null;
        $audMatches = is_string($aud)
            ? hash_equals($clientId, $aud)
            : (is_array($aud) && in_array($clientId, $aud, true));

        if (!$audMatches) {
            throw new BusinessException('La audiencia (aud) del token de Apple no coincide con la aplicación.', 401);
        }

        if (!isset($claims->exp) || !is_numeric($claims->exp) || (int) $claims->exp <= time()) {
            throw new BusinessException('El token de Apple ha expirado o carece de expiración.', 401);
        }

        $sub = $claims->sub ?? null;
        $email = $claims->email ?? null;
        if (!is_string($sub) || trim($sub) === '' || !is_string($email) || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new BusinessException('El token de Apple no contiene un email o sujeto válido.', 401);
        }

        $emailVerifiedRaw = $claims->email_verified ?? false;
        $emailVerified = ($emailVerifiedRaw === true || $emailVerifiedRaw === 'true' || $emailVerifiedRaw === 1 || $emailVerifiedRaw === '1');
        if (!$emailVerified) {
            throw new BusinessException('El correo electrónico de Apple no está verificado.', 401);
        }

        return [
            'email' => strtolower(trim($email)),
            'sub' => trim($sub),
            'email_verified' => true,
        ];
    }

    /**
     * Descarga el conjunto de claves públicas JWKS de Apple (con caché de 1 hora).
     *
     * @return array<string, mixed>
     */
    protected function fetchJwks(bool $forceRefresh): array
    {
        if ($forceRefresh) {
            Cache::forget(self::JWKS_CACHE_KEY);
        }

        /** @var array<string, mixed> $jwks */
        $jwks = Cache::remember(self::JWKS_CACHE_KEY, self::JWKS_TTL_SECONDS, function (): array {
            $response = Http::timeout(5)->acceptJson()->get(self::JWKS_URL);

            if (!$response->successful()) {
                throw new BusinessException('No se pudo obtener el catálogo JWKS de Apple.', 503);
            }

            $data = $response->json();
            if (!is_array($data) || !isset($data['keys']) || !is_array($data['keys'])) {
                throw new BusinessException('Respuesta JWKS de Apple malformada.', 503);
            }

            return $data;
        });

        return $jwks;
    }

    /**
     * @param array<string, mixed> $jwks
     * @return array<string, \Firebase\JWT\Key>
     */
    protected function parseJwks(array $jwks): array
    {
        try {
            return JWK::parseKeySet($jwks, 'RS256');
        } catch (Throwable $e) {
            Log::error('Error parseando JWKS de Apple', ['error' => $e->getMessage()]);

            throw new BusinessException('No se pudieron procesar las claves públicas de Apple.', 503);
        }
    }

    private function base64UrlDecode(string $input): string
    {
        $remainder = strlen($input) % 4;
        if ($remainder > 0) {
            $input .= str_repeat('=', 4 - $remainder);
        }

        $decoded = base64_decode(strtr($input, '-_', '+/'), true);

        return $decoded === false ? '' : $decoded;
    }
}
