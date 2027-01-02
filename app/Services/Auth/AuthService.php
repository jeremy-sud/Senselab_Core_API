<?php

declare(strict_types=1);

namespace App\Services\Auth;

use App\Exceptions\MultiTenancyException;
use App\Models\Usuario;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

/**
 * Autenticación en dos pasos: credenciales y, si el usuario tiene MFA activo, código.
 * Es la única vía que emite tokens de sesión para el login por contraseña.
 */
class AuthService
{
    public function __construct(
        private readonly MfaService $mfa,
        private readonly MfaChallengeService $challenges,
    ) {
    }

    /**
     * Paso 1: valida email y contraseña.
     *
     * - Sin MFA: devuelve la sesión completa (token incluido).
     * - Con MFA: NO emite token; devuelve un token de desafío para el paso 2.
     *
     * @return array{mfa_required: false, usuario: Usuario, token: string, permissions: array<int, string>}
     *         |array{mfa_required: true, mfa_token: string, expires_in: int}
     *
     * @throws ValidationException Credenciales incorrectas.
     */
    public function attempt(string $email, string $password): array
    {
        $usuario = Usuario::with('empresa')
            ->where('email', $email)
            ->where('activo', true)
            ->where('eliminado', false)
            ->first();

        if (!$usuario || !Hash::check($password, $usuario->password_hash)) {
            throw ValidationException::withMessages([
                'email' => ['Las credenciales son incorrectas.'],
            ]);
        }

        if (!$usuario->empresa || (bool) $usuario->empresa->getAttribute('activo') === false) {
            throw MultiTenancyException::empresaInactiva((int) ($usuario->empresa_id ?? 0));
        }

        if ($this->mfa->isEnabled($usuario)) {
            return [
                'mfa_required' => true,
                'mfa_token' => $this->challenges->issue($usuario),
                'expires_in' => MfaChallengeService::TTL_SECONDS,
            ];
        }

        return $this->issueSession($usuario);
    }

    /**
     * Paso 2: valida el código MFA contra el desafío y emite la sesión.
     *
     * @return array{mfa_required: false, usuario: Usuario, token: string, permissions: array<int, string>}
     *
     * @throws ValidationException Desafío inválido/expirado o código incorrecto.
     */
    public function completeMfaLogin(string $mfaToken, string $code): array
    {
        $usuario = $this->challenges->resolve($mfaToken);

        if (!$usuario) {
            throw ValidationException::withMessages([
                'mfa_token' => ['La verificación expiró. Inicie sesión de nuevo.'],
            ]);
        }

        if (!$this->mfa->verifyCode($usuario, $code)) {
            $this->challenges->registerFailure($mfaToken);

            throw ValidationException::withMessages([
                'code' => ['El código de verificación es incorrecto.'],
            ]);
        }

        $this->challenges->consume($mfaToken);

        return $this->issueSession($usuario);
    }

    /**
     * Emite un nuevo token multi-dispositivo (sin destruir sesiones activas de otros dispositivos),
     * persiste metadatos de dispositivo/IP y aplica tope FIFO de sesiones concurrentes (FASE 70.3).
     *
     * @return array{mfa_required: false, usuario: Usuario, token: string, permissions: array<int, string>}
     */
    public function issueSession(
        Usuario $usuario,
        string $tokenName = 'api-token',
        ?string $ipAddress = null,
        ?string $userAgent = null,
        bool $markStepUpVerified = false,
    ): array {
        $usuario->loadMissing('empresa');
        if (!$usuario->empresa || (bool) $usuario->empresa->getAttribute('activo') === false) {
            throw MultiTenancyException::empresaInactiva((int) ($usuario->empresa_id ?? 0));
        }

        $request = request();
        $resolvedIp = $ipAddress ?? $request->ip();
        $resolvedUa = $userAgent ?? $request->userAgent();
        $deviceName = SessionManagementService::resolveDeviceName(
            $tokenName !== 'api-token' ? $tokenName : null,
            $resolvedUa,
            $tokenName
        );

        $newToken = $usuario->createToken($tokenName);
        $accessToken = $newToken->accessToken;

        if (\App\Support\Database\SchemaColumnCache::hasColumn('personal_access_tokens', 'device_name')) {
            $updates = [
                'device_name' => $deviceName,
                'ip_address' => is_string($resolvedIp) ? mb_substr($resolvedIp, 0, 45) : null,
                'user_agent' => is_string($resolvedUa) ? mb_substr($resolvedUa, 0, 512) : null,
            ];
            if ($markStepUpVerified && \App\Support\Database\SchemaColumnCache::hasColumn('personal_access_tokens', 'step_up_verified_at')) {
                $updates['step_up_verified_at'] = now();
            }
            $accessToken->forceFill($updates)->save();
        }

        $this->enforceSessionLimit($usuario, (int) $accessToken->id);

        $usuario->load(['roles.permisos', 'empresa', 'cargo']);

        return [
            'mfa_required' => false,
            'usuario' => $usuario,
            'token' => $newToken->plainTextToken,
            'permissions' => $usuario->getAllPermissions(),
        ];
    }

    /**
     * Desalojar por FIFO las sesiones más antiguas si el usuario supera el máximo concurrente.
     */
    private function enforceSessionLimit(Usuario $usuario, int $newestTokenId): void
    {
        $maxSessions = max(1, (int) config('security.sessions.max_active_per_user', 10));
        $totalActive = $usuario->tokens()->count();

        if ($totalActive <= $maxSessions) {
            return;
        }

        $excess = $totalActive - $maxSessions;
        $staleIds = $usuario->tokens()
            ->where('id', '!=', $newestTokenId)
            ->orderByRaw('COALESCE(last_used_at, created_at) ASC')
            ->orderBy('id')
            ->limit($excess)
            ->pluck('id')
            ->all();

        if ($staleIds !== []) {
            $usuario->tokens()->whereIn('id', $staleIds)->delete();
        }
    }

    /**
     * Revoca el PersonalAccessToken actual si el usuario usa autenticación por token Bearer.
     */
    public function logout(?Usuario $usuario): void
    {
        $token = $usuario?->currentAccessToken();
        if ($token instanceof \Laravel\Sanctum\PersonalAccessToken) {
            $token->delete();
        }
    }
}
