<?php

declare(strict_types=1);

namespace App\Services\Auth;

use App\Models\UserPasskey;
use App\Models\Usuario;
use App\Support\Database\SchemaColumnCache;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\PersonalAccessToken;

/**
 * Servicio de Autenticación Step-Up (FASE 70.3 — Zero-Trust).
 *
 * Exige re-verificación reciente (< 5 min por defecto) vía TOTP o Passkey WebAuthn
 * antes de ejecutar operaciones críticas de negocio o seguridad.
 */
class StepUpAuthService
{
    public function __construct(
        private readonly MfaService $mfaService,
        private readonly WebAuthnService $webAuthnService,
    ) {
    }

    public function ttlSeconds(): int
    {
        return max(60, (int) config('security.step_up.ttl_seconds', 300));
    }

    /**
     * Métodos de segundo factor disponibles para este usuario.
     *
     * @return list<string>
     */
    public function availableMethods(Usuario $usuario): array
    {
        $methods = [];

        if ($this->mfaService->isEnabled($usuario)) {
            $methods[] = 'totp';
        }

        $hasPasskeys = UserPasskey::withoutGlobalScopes()
            ->where('usuario_id', $usuario->getKey())
            ->exists();

        if ($hasPasskeys) {
            $methods[] = 'passkey';
        }

        return $methods;
    }

    public function hasAnySecondFactor(Usuario $usuario): bool
    {
        return $this->availableMethods($usuario) !== [];
    }

    /**
     * Obtener timestamp límite de vigencia Step-Up para el token/sesión actual, o null si expiró.
     */
    public function verifiedUntil(Usuario $usuario): ?Carbon
    {
        $ttl = $this->ttlSeconds();
        /** @var mixed $token */
        $token = $usuario->currentAccessToken();

        if ($token instanceof PersonalAccessToken) {
            $verifiedAt = $this->readTokenVerifiedAt($token);
            if ($verifiedAt !== null) {
                $until = $verifiedAt->copy()->addSeconds($ttl);

                return $until->isFuture() ? $until : null;
            }
        }

        $cacheKey = $this->cacheKey($usuario);
        $cachedTs = Cache::get($cacheKey);
        if (is_numeric($cachedTs)) {
            $until = Carbon::createFromTimestamp((int) $cachedTs)->addSeconds($ttl);

            return $until->isFuture() ? $until : null;
        }

        return null;
    }

    public function isVerified(Usuario $usuario): bool
    {
        return $this->verifiedUntil($usuario) !== null;
    }

    /**
     * Estado detallado de Step-Up para el cliente.
     *
     * @return array{step_up_active: bool, verified_until: string|null, ttl_seconds: int, methods: list<string>, require_enrollment: bool}
     */
    public function status(Usuario $usuario): array
    {
        $until = $this->verifiedUntil($usuario);

        return [
            'step_up_active' => $until !== null,
            'verified_until' => $until?->toIso8601String(),
            'ttl_seconds' => $this->ttlSeconds(),
            'methods' => $this->availableMethods($usuario),
            'require_enrollment' => (bool) config('security.step_up.require_enrollment', false),
        ];
    }

    /**
     * Verificar Step-Up con código TOTP/recuperación o con aserción Passkey WebAuthn.
     *
     * @param  array<string, mixed>  $payload
     * @return array{verified_until: string, ttl_seconds: int, method: string}
     *
     * @throws ValidationException
     */
    public function verify(Usuario $usuario, array $payload): array
    {
        $method = null;

        if (isset($payload['code']) && is_string($payload['code']) && trim($payload['code']) !== '') {
            if (! $this->mfaService->isEnabled($usuario)) {
                throw ValidationException::withMessages([
                    'code' => ['El usuario no tiene TOTP/2FA configurado.'],
                ]);
            }

            if (! $this->mfaService->verifyCode($usuario, trim($payload['code']))) {
                throw ValidationException::withMessages([
                    'code' => ['El código de verificación es inválido o expiró.'],
                ]);
            }

            $method = 'totp';
        } elseif (isset($payload['challenge_id'], $payload['credential_id'], $payload['client_data_json'], $payload['authenticator_data'], $payload['signature'])) {
            $this->webAuthnService->verifyAssertion($payload, 'step_up', $usuario);
            $method = 'passkey';
        } else {
            throw ValidationException::withMessages([
                'code' => ['Debe enviar un código TOTP (`code`) o una aserción Passkey válida para completar Step-Up MFA.'],
            ]);
        }

        $verifiedUntil = $this->markVerified($usuario);

        return [
            'verified_until' => $verifiedUntil->toIso8601String(),
            'ttl_seconds' => $this->ttlSeconds(),
            'method' => $method,
        ];
    }

    /**
     * Sellar `step_up_verified_at` en el token Sanctum activo y en caché espejo.
     */
    public function markVerified(Usuario $usuario): Carbon
    {
        $now = now();
        $ttl = $this->ttlSeconds();
        /** @var mixed $token */
        $token = $usuario->currentAccessToken();

        if ($token instanceof PersonalAccessToken && SchemaColumnCache::hasColumn('personal_access_tokens', 'step_up_verified_at')) {
            DB::table('personal_access_tokens')
                ->where('id', $token->id)
                ->update(['step_up_verified_at' => $now]);
            $token->setAttribute('step_up_verified_at', $now);
        }

        Cache::put($this->cacheKey($usuario), $now->getTimestamp(), $ttl);

        return $now->copy()->addSeconds($ttl);
    }

    /**
     * Limpiar verificación Step-Up del token actual.
     */
    public function clearVerification(Usuario $usuario): void
    {
        /** @var mixed $token */
        $token = $usuario->currentAccessToken();
        if ($token instanceof PersonalAccessToken && SchemaColumnCache::hasColumn('personal_access_tokens', 'step_up_verified_at')) {
            DB::table('personal_access_tokens')
                ->where('id', $token->id)
                ->update(['step_up_verified_at' => null]);
            $token->setAttribute('step_up_verified_at', null);
        }

        Cache::forget($this->cacheKey($usuario));
    }

    private function readTokenVerifiedAt(PersonalAccessToken $token): ?Carbon
    {
        $raw = $token->getAttribute('step_up_verified_at');
        if ($raw === null && SchemaColumnCache::hasColumn('personal_access_tokens', 'step_up_verified_at')) {
            $raw = DB::table('personal_access_tokens')->where('id', $token->id)->value('step_up_verified_at');
        }

        if ($raw === null || $raw === '') {
            return null;
        }

        return Carbon::parse($raw);
    }

    private function cacheKey(Usuario $usuario): string
    {
        /** @var mixed $token */
        $token = $usuario->currentAccessToken();
        if ($token instanceof PersonalAccessToken) {
            return 'step_up:token:' . $token->id;
        }

        return 'step_up:user:' . $usuario->getKey();
    }
}
