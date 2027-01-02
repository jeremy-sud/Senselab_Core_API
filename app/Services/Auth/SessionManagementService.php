<?php

declare(strict_types=1);

namespace App\Services\Auth;

use App\Models\Usuario;
use Carbon\Carbon;
use Laravel\Sanctum\PersonalAccessToken;

/**
 * Servicio de Gestión de Sesiones Multi-Dispositivo (FASE 70.3).
 *
 * Permite a cada usuario listar sus dispositivos/tokens Sanctum activos,
 * revocar selectivamente cualquier sesión y cerrar sesiones en otros dispositivos.
 */
class SessionManagementService
{
    /**
     * Listar todas las sesiones activas (tokens Sanctum) del usuario autenticado.
     *
     * @return list<array<string, mixed>>
     */
    public function listForUser(Usuario $usuario, ?string $fallbackIp = null): array
    {
        /** @var mixed $currentToken */
        $currentToken = $usuario->currentAccessToken();
        $currentTokenId = $currentToken instanceof PersonalAccessToken ? (int) $currentToken->id : null;
        $ttlSeconds = max(60, (int) config('security.step_up.ttl_seconds', 300));

        /** @var \Illuminate\Database\Eloquent\Collection<int, PersonalAccessToken> $tokens */
        $tokens = $usuario->tokens()
            ->orderByDesc('last_used_at')
            ->orderByDesc('created_at')
            ->get();

        $sessions = [];
        foreach ($tokens as $token) {
            $isCurrent = $currentTokenId !== null && (int) $token->id === $currentTokenId;
            $rawStepUp = $token->getAttribute('step_up_verified_at');
            $stepUpUntil = $rawStepUp !== null && $rawStepUp !== ''
                ? Carbon::parse($rawStepUp)->addSeconds($ttlSeconds)
                : null;
            $stepUpActive = $stepUpUntil !== null && $stepUpUntil->isFuture();

            $deviceName = $token->getAttribute('device_name');
            $ipAddress = $token->getAttribute('ip_address');
            $userAgent = $token->getAttribute('user_agent');

            $sessions[] = [
                'id' => (int) $token->id,
                'name' => (string) $token->name,
                'device_name' => is_string($deviceName) && $deviceName !== '' ? $deviceName : (string) ($token->name ?: 'API Device'),
                'ip_address' => is_string($ipAddress) && $ipAddress !== '' ? $ipAddress : ($isCurrent ? $fallbackIp : null),
                'user_agent' => is_string($userAgent) ? $userAgent : null,
                'is_current' => $isCurrent,
                'step_up_active' => $stepUpActive,
                'step_up_verified_until' => $stepUpActive ? $stepUpUntil->toIso8601String() : null,
                'last_used_at' => $token->last_used_at?->toIso8601String(),
                'expires_at' => $token->expires_at?->toIso8601String(),
                'created_at' => $token->created_at?->toIso8601String(),
            ];
        }

        return $sessions;
    }

    /**
     * Revocar una sesión específica perteneciente al usuario autenticado.
     */
    public function revokeSession(Usuario $usuario, int $tokenId): bool
    {
        $deleted = $usuario->tokens()->whereKey($tokenId)->delete();

        return $deleted > 0;
    }

    /**
     * Revocar todas las demás sesiones del usuario (o todas si `$includeCurrent = true`).
     */
    public function revokeOtherSessions(Usuario $usuario, bool $includeCurrent = false): int
    {
        $query = $usuario->tokens();
        /** @var mixed $currentToken */
        $currentToken = $usuario->currentAccessToken();

        if (! $includeCurrent && $currentToken instanceof PersonalAccessToken) {
            $query->where('id', '!=', $currentToken->id);
        }

        return (int) $query->delete();
    }

    /**
     * Derivar una etiqueta legible de dispositivo a partir del User-Agent.
     */
    public static function resolveDeviceName(?string $explicitDeviceName, ?string $userAgent, string $fallback = 'API Token'): string
    {
        if (is_string($explicitDeviceName) && trim($explicitDeviceName) !== '') {
            return mb_substr(trim($explicitDeviceName), 0, 120);
        }

        if (! is_string($userAgent) || trim($userAgent) === '') {
            return mb_substr($fallback, 0, 120);
        }

        $browser = match (true) {
            str_contains($userAgent, 'Edg/') => 'Edge',
            str_contains($userAgent, 'Chrome/') => 'Chrome',
            str_contains($userAgent, 'Firefox/') => 'Firefox',
            str_contains($userAgent, 'Safari/') => 'Safari',
            str_contains($userAgent, 'Senselab') => 'Senselab App',
            default => 'HTTP Client',
        };

        $os = match (true) {
            str_contains($userAgent, 'iPhone'), str_contains($userAgent, 'iPad') => 'iOS',
            str_contains($userAgent, 'Android') => 'Android',
            str_contains($userAgent, 'Mac OS X'), str_contains($userAgent, 'Macintosh') => 'macOS',
            str_contains($userAgent, 'Windows') => 'Windows',
            str_contains($userAgent, 'Linux') => 'Linux',
            default => 'Unknown OS',
        };

        return mb_substr("{$browser} on {$os}", 0, 120);
    }
}
