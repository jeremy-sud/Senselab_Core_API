<?php

declare(strict_types=1);

namespace App\Services\Auth;

use App\Exceptions\MultiTenancyException;
use App\Models\UserPasskey;
use App\Models\Usuario;
use App\Support\WebAuthn\CborDecoder;
use App\Support\WebAuthn\CoseKeyConverter;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

/**
 * Servicio WebAuthn / Passkeys FIDO2 (FASE 70.3) en PHP 8.4 + OpenSSL puro.
 *
 * Implementa registro (`navigator.credentials.create`), autenticación passwordless
 * (`navigator.credentials.get`) y aserción para Step-Up MFA con verificación criptográfica
 * real (`ES256`/`RS256`), validación estricta de `rpIdHash`, `origin`, reto de un solo uso
 * y detección anti-clonación por `sign_count`.
 */
class WebAuthnService
{
    private const FLAG_USER_PRESENT = 0x01;

    private const FLAG_USER_VERIFIED = 0x04;

    private const FLAG_BACKUP_ELIGIBLE = 0x08;

    private const FLAG_BACKUP_STATE = 0x10;

    private const FLAG_ATTESTED_CREDENTIAL_DATA = 0x40;

    public function __construct(
        private readonly AuthService $authService,
    ) {
    }

    /**
     * Listar las passkeys activas del usuario autenticado.
     *
     * @return Collection<int, UserPasskey>
     */
    public function listForUser(Usuario $usuario): Collection
    {
        return UserPasskey::query()
            ->where('usuario_id', $usuario->getKey())
            ->orderByDesc('last_used_at')
            ->orderByDesc('created_at')
            ->get();
    }

    /**
     * Eliminar una passkey perteneciente al usuario.
     */
    public function deleteForUser(Usuario $usuario, int $passkeyId): bool
    {
        $deleted = UserPasskey::query()
            ->where('id', $passkeyId)
            ->where('usuario_id', $usuario->getKey())
            ->delete();

        return $deleted > 0;
    }

    /**
     * Emitir opciones `PublicKeyCredentialCreationOptions` para registrar una nueva Passkey.
     *
     * @return array<string, mixed>
     */
    public function beginRegistration(Usuario $usuario): array
    {
        $rpId = $this->resolveRpId();
        $rpName = (string) config('security.webauthn.rp_name', 'Senselab ERP');
        $ttl = $this->challengeTtlSeconds();

        $challengeBytes = random_bytes(32);
        $challengeB64Url = self::base64UrlEncode($challengeBytes);
        $challengeId = Str::uuid()->toString();

        Cache::put($this->registrationCacheKey($challengeId), [
            'usuario_id' => (int) $usuario->getKey(),
            'empresa_id' => (int) $usuario->empresa_id,
            'challenge' => $challengeB64Url,
            'rp_id' => $rpId,
        ], $ttl);

        $existingCredentials = UserPasskey::query()
            ->where('usuario_id', $usuario->getKey())
            ->get(['credential_id', 'transports'])
            ->map(static fn (UserPasskey $pk): array => [
                'type' => 'public-key',
                'id' => $pk->credential_id,
                'transports' => $pk->transports ?? [],
            ])
            ->values()
            ->all();

        $displayName = trim(($usuario->nombre ?? '') . ' ' . ($usuario->apellidos ?? ''));
        if ($displayName === '') {
            $displayName = (string) $usuario->email;
        }

        return [
            'challenge_id' => $challengeId,
            'expires_in' => $ttl,
            'publicKey' => [
                'challenge' => $challengeB64Url,
                'rp' => [
                    'id' => $rpId,
                    'name' => $rpName,
                ],
                'user' => [
                    'id' => self::base64UrlEncode((string) $usuario->getKey()),
                    'name' => (string) $usuario->email,
                    'displayName' => $displayName,
                ],
                'pubKeyCredParams' => [
                    ['type' => 'public-key', 'alg' => CoseKeyConverter::ALG_ES256],
                    ['type' => 'public-key', 'alg' => CoseKeyConverter::ALG_RS256],
                ],
                'timeout' => $ttl * 1000,
                'excludeCredentials' => $existingCredentials,
                'authenticatorSelection' => [
                    'residentKey' => 'preferred',
                    'requireResidentKey' => false,
                    'userVerification' => (string) config('security.webauthn.user_verification', 'preferred'),
                ],
                'attestation' => 'none',
            ],
        ];
    }

    /**
     * Verificar la respuesta de registro WebAuthn y persistir la Passkey del usuario.
     *
     * @param  array<string, mixed>  $payload
     *
     * @throws ValidationException
     */
    public function verifyRegistration(Usuario $usuario, array $payload): UserPasskey
    {
        $challengeId = (string) ($payload['challenge_id'] ?? '');
        /** @var array{usuario_id: int, empresa_id: int, challenge: string, rp_id: string}|null $challengeData */
        $challengeData = Cache::pull($this->registrationCacheKey($challengeId));

        if (! is_array($challengeData) || (int) $challengeData['usuario_id'] !== (int) $usuario->getKey()) {
            throw ValidationException::withMessages([
                'challenge_id' => ['El desafío de registro WebAuthn expiró o es inválido.'],
            ]);
        }

        $clientDataRaw = self::base64UrlDecode((string) ($payload['client_data_json'] ?? ''));
        $this->validateClientData($clientDataRaw, 'webauthn.create', $challengeData['challenge']);

        $attestationRaw = self::base64UrlDecode((string) ($payload['attestation_object'] ?? ''));
        $parsedAttestation = $this->parseAttestationObject($attestationRaw, $challengeData['rp_id']);

        $credentialIdB64 = self::base64UrlEncode($parsedAttestation['credential_id']);
        $credentialHash = UserPasskey::hashCredentialId($credentialIdB64);

        if (UserPasskey::withoutGlobalScopes()->where('credential_id_hash', $credentialHash)->exists()) {
            throw ValidationException::withMessages([
                'attestation_object' => ['Esta credencial Passkey ya se encuentra registrada.'],
            ]);
        }

        $rawTransports = $payload['transports'] ?? [];
        $transports = is_array($rawTransports)
            ? array_values(array_filter(array_map(static fn (mixed $v): string => trim((string) $v), $rawTransports)))
            : [];

        $passkey = new UserPasskey();
        $passkey->fill([
            'usuario_id' => (int) $usuario->getKey(),
            'name' => trim((string) ($payload['name'] ?? 'Passkey')),
            'credential_id' => $credentialIdB64,
            'credential_id_hash' => $credentialHash,
            'public_key_pem' => $parsedAttestation['public_key_pem'],
            'cose_algorithm' => $parsedAttestation['algorithm'],
            'sign_count' => $parsedAttestation['sign_count'],
            'aaguid' => $parsedAttestation['aaguid'],
            'transports' => $transports !== [] ? $transports : null,
            'backup_eligible' => $parsedAttestation['backup_eligible'],
            'backup_state' => $parsedAttestation['backup_state'],
        ]);
        $passkey->setAttribute('empresa_id', (int) $usuario->empresa_id);
        $passkey->save();

        return $passkey;
    }

    /**
     * Emitir opciones `PublicKeyCredentialRequestOptions` para login o Step-Up con Passkey.
     *
     * @return array<string, mixed>
     */
    public function beginAuthentication(?string $email = null, ?Usuario $forUser = null, string $purpose = 'login'): array
    {
        $rpId = $this->resolveRpId();
        $ttl = $this->challengeTtlSeconds();

        $challengeBytes = random_bytes(32);
        $challengeB64Url = self::base64UrlEncode($challengeBytes);
        $challengeId = Str::uuid()->toString();

        $targetUser = $forUser;
        if ($targetUser === null && is_string($email) && trim($email) !== '') {
            $targetUser = Usuario::query()
                ->where('email', strtolower(trim($email)))
                ->where('activo', true)
                ->where('eliminado', false)
                ->first();
        }

        $allowCredentials = [];
        if ($targetUser !== null) {
            $allowCredentials = UserPasskey::withoutGlobalScopes()
                ->where('usuario_id', $targetUser->getKey())
                ->get(['credential_id', 'transports'])
                ->map(static fn (UserPasskey $pk): array => [
                    'type' => 'public-key',
                    'id' => $pk->credential_id,
                    'transports' => $pk->transports ?? [],
                ])
                ->values()
                ->all();
        }

        Cache::put($this->authenticationCacheKey($challengeId), [
            'challenge' => $challengeB64Url,
            'rp_id' => $rpId,
            'purpose' => $purpose,
            'usuario_id' => $targetUser !== null ? (int) $targetUser->getKey() : null,
        ], $ttl);

        return [
            'challenge_id' => $challengeId,
            'expires_in' => $ttl,
            'publicKey' => [
                'challenge' => $challengeB64Url,
                'rpId' => $rpId,
                'timeout' => $ttl * 1000,
                'allowCredentials' => $allowCredentials,
                'userVerification' => (string) config('security.webauthn.user_verification', 'preferred'),
            ],
        ];
    }

    /**
     * Verificar una aserción WebAuthn para inicio de sesión y emitir sesión multi-dispositivo.
     *
     * @param  array<string, mixed>  $payload
     * @return array{mfa_required: false, usuario: Usuario, token: string, permissions: array<int, string>, passkey: UserPasskey, user_verified: bool}
     *
     * @throws ValidationException
     */
    public function verifyAuthenticationAndIssueSession(
        array $payload,
        ?string $deviceName = null,
        ?string $ipAddress = null,
        ?string $userAgent = null,
    ): array {
        $verified = $this->verifyAssertion($payload, 'login');
        $usuario = $verified['usuario'];
        $passkey = $verified['passkey'];

        $usuario->loadMissing('empresa');
        if ((bool) $usuario->getAttribute('activo') === false || (bool) $usuario->getAttribute('eliminado') === true) {
            throw ValidationException::withMessages([
                'credential_id' => ['La cuenta asociada a esta Passkey se encuentra inactiva.'],
            ]);
        }

        if (! $usuario->empresa || (bool) $usuario->empresa->getAttribute('activo') === false) {
            throw MultiTenancyException::empresaInactiva((int) ($usuario->empresa_id ?? 0));
        }

        $session = $this->authService->issueSession(
            usuario: $usuario,
            tokenName: $deviceName !== null && trim($deviceName) !== '' ? trim($deviceName) : ('passkey:' . $passkey->name),
            ipAddress: $ipAddress,
            userAgent: $userAgent,
            markStepUpVerified: $verified['user_verified'],
        );

        return array_merge($session, [
            'passkey' => $passkey,
            'user_verified' => $verified['user_verified'],
        ]);
    }

    /**
     * Verificar únicamente la aserción criptográfica WebAuthn (reutilizable en login y Step-Up).
     *
     * @param  array<string, mixed>  $payload
     * @return array{usuario: Usuario, passkey: UserPasskey, user_verified: bool}
     *
     * @throws ValidationException
     */
    public function verifyAssertion(array $payload, string $expectedPurpose = 'login', ?Usuario $expectedUser = null): array
    {
        $challengeId = (string) ($payload['challenge_id'] ?? '');
        /** @var array{challenge: string, rp_id: string, purpose: string, usuario_id: int|null}|null $challengeData */
        $challengeData = Cache::pull($this->authenticationCacheKey($challengeId));

        if (! is_array($challengeData) || $challengeData['purpose'] !== $expectedPurpose) {
            throw ValidationException::withMessages([
                'challenge_id' => ['El desafío WebAuthn expiró o es inválido.'],
            ]);
        }

        $credentialId = trim((string) ($payload['credential_id'] ?? ''));
        if ($credentialId === '') {
            throw ValidationException::withMessages([
                'credential_id' => ['El identificador de credencial es obligatorio.'],
            ]);
        }

        $passkey = UserPasskey::withoutGlobalScopes()
            ->with('usuario.empresa')
            ->where('credential_id_hash', UserPasskey::hashCredentialId($credentialId))
            ->first();

        $usuario = $passkey?->usuario;
        if (! $passkey || ! $usuario instanceof Usuario) {
            throw ValidationException::withMessages([
                'credential_id' => ['No se encontró una Passkey válida para esta credencial.'],
            ]);
        }

        if ($expectedUser !== null && (int) $passkey->usuario_id !== (int) $expectedUser->getKey()) {
            throw ValidationException::withMessages([
                'credential_id' => ['La Passkey no pertenece al usuario autenticado.'],
            ]);
        }

        if ($challengeData['usuario_id'] !== null && (int) $passkey->usuario_id !== (int) $challengeData['usuario_id']) {
            throw ValidationException::withMessages([
                'credential_id' => ['La Passkey no corresponde al desafío emitido.'],
            ]);
        }

        $clientDataRaw = self::base64UrlDecode((string) ($payload['client_data_json'] ?? ''));
        $this->validateClientData($clientDataRaw, 'webauthn.get', $challengeData['challenge']);

        $authDataRaw = self::base64UrlDecode((string) ($payload['authenticator_data'] ?? ''));
        if (strlen($authDataRaw) < 37) {
            throw ValidationException::withMessages([
                'authenticator_data' => ['authenticatorData WebAuthn inválido o truncado.'],
            ]);
        }

        $rpIdHash = substr($authDataRaw, 0, 32);
        $expectedRpIdHash = hash('sha256', $challengeData['rp_id'], true);
        if (! hash_equals($expectedRpIdHash, $rpIdHash)) {
            throw ValidationException::withMessages([
                'authenticator_data' => ['El rpIdHash de la Passkey no coincide con este dominio.'],
            ]);
        }

        $flags = ord($authDataRaw[32]);
        if (($flags & self::FLAG_USER_PRESENT) === 0) {
            throw ValidationException::withMessages([
                'authenticator_data' => ['La presencia del usuario (UP) no fue confirmada por el autenticador.'],
            ]);
        }

        $unpackedCount = unpack('Ncount', substr($authDataRaw, 33, 4));
        $newSignCount = is_array($unpackedCount) ? (int) $unpackedCount['count'] : 0;

        $signatureRaw = self::base64UrlDecode((string) ($payload['signature'] ?? ''));
        $signedData = $authDataRaw . hash('sha256', $clientDataRaw, true);

        $publicKey = openssl_pkey_get_public($passkey->public_key_pem);
        if ($publicKey === false) {
            throw ValidationException::withMessages([
                'signature' => ['La clave pública almacenada de la Passkey es inválida.'],
            ]);
        }

        $opensslAlgo = match ($passkey->cose_algorithm) {
            CoseKeyConverter::ALG_ES256, CoseKeyConverter::ALG_RS256 => OPENSSL_ALGO_SHA256,
            default => OPENSSL_ALGO_SHA256,
        };

        $verifiedSig = openssl_verify($signedData, $signatureRaw, $publicKey, $opensslAlgo);
        if ($verifiedSig !== 1) {
            throw ValidationException::withMessages([
                'signature' => ['La firma criptográfica WebAuthn es inválida.'],
            ]);
        }

        // Protección anti-clonación WebAuthn §7.2 paso 21
        $storedSignCount = (int) $passkey->sign_count;
        if (($newSignCount > 0 || $storedSignCount > 0) && $newSignCount <= $storedSignCount) {
            Log::channel('security')->warning('Posible clonación de Passkey detectada (sign_count regresivo)', [
                'passkey_id' => $passkey->id,
                'usuario_id' => $passkey->usuario_id,
                'empresa_id' => $passkey->empresa_id,
                'stored_sign_count' => $storedSignCount,
                'received_sign_count' => $newSignCount,
            ]);

            throw ValidationException::withMessages([
                'authenticator_data' => ['Contador de firma WebAuthn inconsistente (posible credencial clonada).'],
            ]);
        }

        $passkey->forceFill([
            'sign_count' => $newSignCount,
            'backup_state' => ($flags & self::FLAG_BACKUP_STATE) !== 0,
            'last_used_at' => now(),
        ])->save();

        return [
            'usuario' => $usuario,
            'passkey' => $passkey,
            'user_verified' => ($flags & self::FLAG_USER_VERIFIED) !== 0,
        ];
    }

    /**
     * Validar `clientDataJSON` según W3C WebAuthn Level 2.
     *
     * @throws ValidationException
     */
    private function validateClientData(string $rawJson, string $expectedType, string $expectedChallenge): void
    {
        $decoded = json_decode($rawJson, true);
        if (! is_array($decoded)) {
            throw ValidationException::withMessages([
                'client_data_json' => ['clientDataJSON no es un JSON válido.'],
            ]);
        }

        if (($decoded['type'] ?? null) !== $expectedType) {
            throw ValidationException::withMessages([
                'client_data_json' => ["Tipo WebAuthn inesperado; se esperaba '{$expectedType}'."],
            ]);
        }

        $challenge = is_string($decoded['challenge'] ?? null) ? $decoded['challenge'] : '';
        if ($challenge === '' || ! hash_equals($expectedChallenge, $challenge)) {
            throw ValidationException::withMessages([
                'client_data_json' => ['El desafío WebAuthn no coincide o fue reutilizado.'],
            ]);
        }

        $origin = is_string($decoded['origin'] ?? null) ? rtrim(strtolower(trim($decoded['origin'])), '/') : '';
        if ($origin === '' || ! $this->isOriginAllowed($origin)) {
            throw ValidationException::withMessages([
                'client_data_json' => ["El origen WebAuthn '{$origin}' no está autorizado."],
            ]);
        }
    }

    /**
     * Decodificar `attestationObject` CBOR y extraer `authData`, `credentialId`, `aaguid`, `signCount` y PEM.
     *
     * @return array{
     *     credential_id: string,
     *     public_key_pem: string,
     *     algorithm: int,
     *     sign_count: int,
     *     aaguid: string,
     *     backup_eligible: bool,
     *     backup_state: bool
     * }
     *
     * @throws ValidationException
     */
    private function parseAttestationObject(string $attestationRaw, string $expectedRpId): array
    {
        try {
            $decoded = CborDecoder::decode($attestationRaw);
        } catch (InvalidArgumentException $e) {
            throw ValidationException::withMessages([
                'attestation_object' => ['attestationObject CBOR inválido: ' . $e->getMessage()],
            ]);
        }

        if (! is_array($decoded) || ! isset($decoded['authData']) || ! is_string($decoded['authData'])) {
            throw ValidationException::withMessages([
                'attestation_object' => ['attestationObject no contiene authData binario válido.'],
            ]);
        }

        $authData = $decoded['authData'];
        if (strlen($authData) < 55) {
            throw ValidationException::withMessages([
                'attestation_object' => ['authData demasiado corto para contener credencial atestiguada.'],
            ]);
        }

        $rpIdHash = substr($authData, 0, 32);
        if (! hash_equals(hash('sha256', $expectedRpId, true), $rpIdHash)) {
            throw ValidationException::withMessages([
                'attestation_object' => ['El rpIdHash del registro no coincide con el Relying Party.'],
            ]);
        }

        $flags = ord($authData[32]);
        if (($flags & self::FLAG_USER_PRESENT) === 0 || ($flags & self::FLAG_ATTESTED_CREDENTIAL_DATA) === 0) {
            throw ValidationException::withMessages([
                'attestation_object' => ['Flags WebAuthn inválidos (se requiere UP y AT).'],
            ]);
        }

        $unpackedCount = unpack('Ncount', substr($authData, 33, 4));
        $signCount = is_array($unpackedCount) ? (int) $unpackedCount['count'] : 0;

        $aaguidRaw = substr($authData, 37, 16);
        $aaguidHex = bin2hex($aaguidRaw);
        $aaguid = sprintf(
            '%s-%s-%s-%s-%s',
            substr($aaguidHex, 0, 8),
            substr($aaguidHex, 8, 4),
            substr($aaguidHex, 12, 4),
            substr($aaguidHex, 16, 4),
            substr($aaguidHex, 20, 12)
        );

        $unpackedCredLen = unpack('nlen', substr($authData, 53, 2));
        $credIdLen = is_array($unpackedCredLen) ? (int) $unpackedCredLen['len'] : 0;
        if ($credIdLen <= 0 || 55 + $credIdLen >= strlen($authData)) {
            throw ValidationException::withMessages([
                'attestation_object' => ['Longitud de credentialId fuera de límites en authData.'],
            ]);
        }

        $credentialId = substr($authData, 55, $credIdLen);
        $coseOffset = 55 + $credIdLen;

        try {
            $coseKey = CborDecoder::decodeAt($authData, $coseOffset);
            if (! is_array($coseKey)) {
                throw new InvalidArgumentException('La clave pública COSE debe ser un mapa CBOR.');
            }
            $converted = CoseKeyConverter::toPem($coseKey);
        } catch (InvalidArgumentException $e) {
            throw ValidationException::withMessages([
                'attestation_object' => ['Clave pública COSE inválida: ' . $e->getMessage()],
            ]);
        }

        return [
            'credential_id' => $credentialId,
            'public_key_pem' => $converted['pem'],
            'algorithm' => $converted['algorithm'],
            'sign_count' => $signCount,
            'aaguid' => $aaguid,
            'backup_eligible' => ($flags & self::FLAG_BACKUP_ELIGIBLE) !== 0,
            'backup_state' => ($flags & self::FLAG_BACKUP_STATE) !== 0,
        ];
    }

    public function resolveRpId(): string
    {
        $configured = config('security.webauthn.rp_id');
        if (is_string($configured) && trim($configured) !== '') {
            return strtolower(trim($configured));
        }

        $appHost = parse_url((string) config('app.url', 'http://localhost'), PHP_URL_HOST);

        return is_string($appHost) && $appHost !== '' ? strtolower($appHost) : 'localhost';
    }

    private function isOriginAllowed(string $origin): bool
    {
        $rpId = $this->resolveRpId();
        $candidates = array_merge(
            (array) config('security.webauthn.allowed_origins', []),
            (array) config('cors.allowed_origins', []),
            [
                rtrim((string) config('app.url', 'http://localhost'), '/'),
                "https://{$rpId}",
                "http://{$rpId}",
            ]
        );

        $normalizedList = array_values(array_unique(array_filter(array_map(
            static fn (mixed $item): string => rtrim(strtolower(trim((string) $item)), '/'),
            $candidates
        ))));

        if (in_array($origin, $normalizedList, true)) {
            return true;
        }

        foreach ($normalizedList as $allowed) {
            if ($allowed === '*' || ! str_contains($allowed, '://*.')) {
                continue;
            }
            [$scheme, $domain] = explode('://*.', $allowed, 2);
            if ($domain === '' || str_contains($domain, '*')) {
                continue;
            }
            $regex = '#^' . preg_quote($scheme, '#')
                . '://[a-z0-9](?:[a-z0-9\-]{0,61}[a-z0-9])?\.'
                . preg_quote($domain, '#') . '(?::\d+)?$#';
            if (preg_match($regex, $origin) === 1) {
                return true;
            }
        }

        return false;
    }

    private function challengeTtlSeconds(): int
    {
        return max(60, (int) config('security.webauthn.challenge_ttl_seconds', 300));
    }

    private function registrationCacheKey(string $challengeId): string
    {
        return 'webauthn:register:' . hash('sha256', $challengeId);
    }

    private function authenticationCacheKey(string $challengeId): string
    {
        return 'webauthn:auth:' . hash('sha256', $challengeId);
    }

    public static function base64UrlEncode(string $binary): string
    {
        return rtrim(strtr(base64_encode($binary), '+/', '-_'), '=');
    }

    public static function base64UrlDecode(string $encoded): string
    {
        $normalized = strtr(trim($encoded), '-_', '+/');
        $pad = strlen($normalized) % 4;
        if ($pad > 0) {
            $normalized .= str_repeat('=', 4 - $pad);
        }

        $decoded = base64_decode($normalized, true);
        if ($decoded === false) {
            throw ValidationException::withMessages([
                'webauthn' => ['Codificación base64url inválida en payload WebAuthn.'],
            ]);
        }

        return $decoded;
    }
}
