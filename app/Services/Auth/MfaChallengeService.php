<?php

declare(strict_types=1);

namespace App\Services\Auth;

use App\Models\Usuario;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * Desafío MFA de corta vida que separa los dos pasos del login.
 *
 * Tras validar email y contraseña de un usuario con MFA no se emite ningún token de
 * acceso: se emite un token opaco de desafío que solo sirve para presentar el código.
 * Solo se guarda su hash, expira a los 5 minutos y se invalida tras 5 fallos.
 */
class MfaChallengeService
{
    public const TTL_SECONDS = 300;

    public const MAX_ATTEMPTS = 5;

    public function issue(Usuario $usuario): string
    {
        $token = Str::random(64);

        Cache::put($this->challengeKey($token), $usuario->getKey(), self::TTL_SECONDS);
        Cache::put($this->attemptsKey($token), 0, self::TTL_SECONDS);

        return $token;
    }

    /**
     * Resuelve el usuario del desafío, o null si no existe, expiró o agotó sus intentos.
     */
    public function resolve(string $token): ?Usuario
    {
        $usuarioId = Cache::get($this->challengeKey($token));

        if ($usuarioId === null || (int) Cache::get($this->attemptsKey($token), 0) >= self::MAX_ATTEMPTS) {
            return null;
        }

        return Usuario::query()
            ->whereKey($usuarioId)
            ->where('activo', true)
            ->where('eliminado', false)
            ->whereHas('empresa', static fn ($q) => $q->where('activo', true))
            ->first();
    }

    /**
     * Registra un código incorrecto; al llegar al máximo el desafío queda invalidado.
     */
    public function registerFailure(string $token): void
    {
        $attempts = Cache::increment($this->attemptsKey($token));

        if ($attempts !== false && $attempts >= self::MAX_ATTEMPTS) {
            $this->consume($token);
        }
    }

    /**
     * Invalida el desafío (uso único).
     */
    public function consume(string $token): void
    {
        Cache::forget($this->challengeKey($token));
        Cache::forget($this->attemptsKey($token));
    }

    private function challengeKey(string $token): string
    {
        return 'mfa_challenge:' . hash('sha256', $token);
    }

    private function attemptsKey(string $token): string
    {
        return 'mfa_challenge_attempts:' . hash('sha256', $token);
    }
}
