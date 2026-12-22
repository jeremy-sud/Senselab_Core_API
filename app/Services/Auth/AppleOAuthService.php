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
 * Verificación criptográfica estricta de id_token emitido por Sign in with Apple.
 *
 * Descarga y cachea el JWKS oficial de Apple (https://appleid.apple.com/auth/keys),
 * valida la firma contra la lista blanca configurable de algoritmos asimétricos
 * (config('services.apple.allowed_algorithms')) respetando el `alg` de cada JWK,
 * y exige claims estándar (iss, aud, exp, email, email_verified).
 */
class AppleOAuthService
{
    public const JWKS_URL = 'https://appleid.apple.com/auth/keys';
    public const EXPECTED_ISSUER = 'https://appleid.apple.com';
    public const JWKS_CACHE_KEY = 'oauth:apple:jwks';
    public const JWKS_TTL_SECONDS = 3600;

    /**
     * Algoritmos asimétricos permitidos por defecto si no se configuran explícitamente.
     *
     * @var list<string>
     */
    public const DEFAULT_ALLOWED_ALGORITHMS = ['RS256', 'ES256'];

    /**
     * Alias retrocompatible de DEFAULT_ALLOWED_ALGORITHMS.
     *
     * @var list<string>
     */
    public const DEFAULT_ALLOWED_ALGS = self::DEFAULT_ALLOWED_ALGORITHMS;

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
        $allowedAlgs = $this->getAllowedAlgorithms();

        if (!is_string($alg) || !in_array($alg, $allowedAlgs, true) || !is_string($kid) || trim($kid) === '') {
            throw new BusinessException('Algoritmo o identificador de clave (kid) de Apple no permitido.', 401);
        }

        $clientId = config('services.apple.client_id');
        if (!is_string($clientId) || trim($clientId) === '') {
            throw new BusinessException('APPLE_CLIENT_ID no está configurado en el servidor.', 503);
        }

        $jwks = $this->fetchJwks(false);
        $keys = $this->parseJwks($jwks, $allowedAlgs);

        if (!isset($keys[$kid])) {
            // Reintentar una vez refrescando JWKS en caso de rotación de claves de Apple
            $jwks = $this->fetchJwks(true);
            $keys = $this->parseJwks($jwks, $allowedAlgs);
        }

        if (!isset($keys[$kid])) {
            throw new BusinessException('La clave pública (kid) del token de Apple no es reconocida.', 401);
        }

        if ($keys[$kid]->getAlgorithm() !== $alg) {
            throw new BusinessException('El algoritmo del token de Apple no coincide con la clave pública (kid).', 401);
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
     * Obtiene la lista blanca efectiva de algoritmos asimétricos permitidos para tokens de Apple.
     *
     * Lee la clave canónica `services.apple.allowed_algorithms` (con fallback retrocompatible
     * a `services.apple.allowed_algs` si la primera es null) y rechaza explícitamente 'none',
     * algoritmos simétricos HMAC (HS256/HS384/HS512) y envolturas simétricas para prevenir
     * ataques de confusión de algoritmo incluso ante mala configuración.
     *
     * @return list<string>
     */
    public function getAllowedAlgorithms(): array
    {
        $configured = config('services.apple.allowed_algorithms');

        if ($configured === null) {
            $configured = config('services.apple.allowed_algs');
        }

        if ($configured === null) {
            $raw = self::DEFAULT_ALLOWED_ALGORITHMS;
        } elseif (is_string($configured)) {
            $raw = explode(',', $configured);
        } elseif (is_array($configured)) {
            $raw = $configured;
        } else {
            return [];
        }

        $allowed = [];
        foreach ($raw as $alg) {
            if (!is_string($alg)) {
                continue;
            }

            $normalized = trim($alg);
            if ($normalized === '' || $this->isForbiddenAlgorithm($normalized)) {
                continue;
            }

            $allowed[] = $normalized;
        }

        return array_values(array_unique($allowed));
    }

    /**
     * Determina si un identificador JWA corresponde a un algoritmo prohibido
     * ('none', simétricos HMAC o key-wrap simétricos).
     */
    private function isForbiddenAlgorithm(string $alg): bool
    {
        return preg_match('/^(none|hs\d+|hmac.*|dir|a\d+(gcm)?kw)$/i', $alg) === 1;
    }

    /**
     * Parsea las claves públicas del JWKS respetando el `alg` declarado en cada JWK.
     *
     * Filtra claves fuera de la lista blanca y claves simétricas (`kty=oct`), y omite
     * de forma aislada claves futuras no soportadas aún por la librería para no romper
     * la verificación del resto del conjunto durante rotaciones de Apple.
     *
     * @param array<string, mixed> $jwks
     * @param list<string>|null $allowedAlgs
     * @return array<string, \Firebase\JWT\Key>
     */
    protected function parseJwks(array $jwks, ?array $allowedAlgs = null): array
    {
        $allowedAlgs = $allowedAlgs ?? $this->getAllowedAlgorithms();

        if (!isset($jwks['keys']) || !is_array($jwks['keys']) || $jwks['keys'] === []) {
            Log::error('Error parseando JWKS de Apple: conjunto de claves vacío o inválido');

            throw new BusinessException('No se pudieron procesar las claves públicas de Apple.', 503);
        }

        $keys = [];

        foreach ($jwks['keys'] as $index => $jwk) {
            if (!is_array($jwk)) {
                continue;
            }

            $jwkAlg = $jwk['alg'] ?? null;
            $jwkKty = $jwk['kty'] ?? null;

            if (!is_string($jwkAlg) || !in_array($jwkAlg, $allowedAlgs, true)) {
                continue;
            }

            if (is_string($jwkKty) && strtolower($jwkKty) === 'oct') {
                continue;
            }

            $jwkKid = (isset($jwk['kid']) && is_string($jwk['kid']) && trim($jwk['kid']) !== '')
                ? $jwk['kid']
                : (string) $index;

            try {
                $parsedKey = JWK::parseKey($jwk, null);
                if ($parsedKey !== null && in_array($parsedKey->getAlgorithm(), $allowedAlgs, true)) {
                    $keys[$jwkKid] = $parsedKey;
                }
            } catch (Throwable $e) {
                Log::warning('Clave JWK de Apple omitida por error o algoritmo aún no soportado', [
                    'kid' => $jwkKid,
                    'alg' => $jwkAlg,
                    'error' => $e->getMessage(),
                ]);
            }
        }

        if ($keys === []) {
            Log::error('Error parseando JWKS de Apple: ninguna clave pública compatible con los algoritmos permitidos', [
                'allowed_algorithms' => $allowedAlgs,
            ]);

            throw new BusinessException('No se pudieron procesar las claves públicas de Apple.', 503);
        }

        return $keys;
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
