<?php

declare(strict_types=1);

namespace App\Services\Auth;

use App\Exceptions\BusinessException;
use App\Exceptions\MultiTenancyException;
use App\Models\Cargo;
use App\Models\Empresa;
use App\Models\Rol;
use App\Models\Subscription;
use App\Models\TenantUsage;
use App\Models\Usuario;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Servicio centralizado de aprovisionamiento OAuth/SSO y canje seguro por código opaco.
 *
 * - Valida redirect_origin estrictamente contra allowlist (sin Open Redirect).
 * - Provisiona inquilino/usuario atómicamente en DB::transaction().
 * - Emite códigos opacos CSPRNG de un solo uso (TTL 60s) en lugar de exponer Bearer tokens en URL.
 * - Respeta empresa.activo y exige reto MFA durante el canje si el usuario tiene 2FA activo.
 */
class OAuthProvisioningService
{
    public const DEFAULT_REDIRECT_ORIGIN = 'https://scisenselab.com';
    public const EXCHANGE_CODE_TTL_SECONDS = 60;

    public function __construct(
        private readonly AuthService $authService,
        private readonly MfaService $mfaService,
        private readonly MfaChallengeService $mfaChallenges,
    ) {
    }

    /**
     * Valida que redirect_origin pertenezca estrictamente a los orígenes permitidos en CORS.
     *
     * @throws ValidationException
     */
    public function validateRedirectOrigin(?string $origin): string
    {
        if ($origin === null || trim($origin) === '') {
            return self::DEFAULT_REDIRECT_ORIGIN;
        }

        $candidate = trim($origin);
        if (!$this->isAllowedOrigin($candidate)) {
            throw ValidationException::withMessages([
                'redirect_origin' => ['El origen de redirección no está autorizado.'],
            ]);
        }

        return rtrim($candidate, '/');
    }

    /**
     * Devuelve el origen validado o el origen seguro por defecto para callbacks.
     */
    public function safeFallbackOrigin(?string $origin): string
    {
        if ($origin === null || trim($origin) === '') {
            return self::DEFAULT_REDIRECT_ORIGIN;
        }

        $candidate = trim($origin);

        return $this->isAllowedOrigin($candidate)
            ? rtrim($candidate, '/')
            : self::DEFAULT_REDIRECT_ORIGIN;
    }

    /**
     * Verifica si una URL coincide con la allowlist de orígenes autorizados.
     */
    public function isAllowedOrigin(string $candidate): bool
    {
        $parsed = parse_url($candidate);
        if (!is_array($parsed) || empty($parsed['scheme']) || empty($parsed['host'])) {
            return false;
        }

        // Rechazar credenciales embebidas (ej. https://scisenselab.com@evil.com) o fragmentos/queries engañosos
        if (isset($parsed['user']) || isset($parsed['pass']) || isset($parsed['fragment'])) {
            return false;
        }

        $scheme = strtolower((string) $parsed['scheme']);
        if (app()->environment('production') && $scheme !== 'https') {
            return false;
        }
        if (!in_array($scheme, ['http', 'https'], true)) {
            return false;
        }

        $host = strtolower((string) $parsed['host']);
        $port = isset($parsed['port']) ? ':' . (int) $parsed['port'] : '';
        $normalizedOrigin = "{$scheme}://{$host}{$port}";

        $allowedOrigins = array_filter(array_map(
            static fn (mixed $item): string => rtrim(strtolower(trim((string) $item)), '/'),
            (array) config('cors.allowed_origins', [])
        ));

        if (in_array($normalizedOrigin, $allowedOrigins, true)) {
            return true;
        }

        // Soportar wildcards seguros de subdominio único declarados explícitamente en CORS (ej. https://*.scisenselab.com)
        foreach ($allowedOrigins as $allowed) {
            if ($allowed === '*' || !str_contains($allowed, '://*.')) {
                continue;
            }
            [$allowedScheme, $allowedDomain] = explode('://*.', $allowed, 2);
            if ($allowedDomain === '' || str_contains($allowedDomain, '*')) {
                continue;
            }
            $regex = '#^' . preg_quote($allowedScheme, '#')
                . '://[a-z0-9](?:[a-z0-9\-]{0,61}[a-z0-9])?\.'
                . preg_quote($allowedDomain, '#') . '$#';
            if (preg_match($regex, $normalizedOrigin) === 1) {
                return true;
            }
        }

        $patterns = array_filter((array) config('cors.allowed_origins_patterns', []));
        foreach ($patterns as $pattern) {
            if (is_string($pattern) && @preg_match($pattern, $normalizedOrigin) === 1) {
                return true;
            }
        }

        return false;
    }

    /**
     * Busca o aprovisiona un usuario OAuth de forma atómica y verifica que tanto usuario como empresa estén activos.
     *
     * @throws BusinessException
     * @throws MultiTenancyException
     */
    public function provisionOrResolveUser(
        string $email,
        string $nombre,
        string $apellidos,
        string $provider
    ): Usuario {
        $normalizedEmail = strtolower(trim($email));
        $cleanNombre = trim($nombre) !== '' ? trim($nombre) : 'Usuario';
        $cleanApellidos = trim($apellidos) !== '' ? trim($apellidos) : ucfirst($provider);

        /** @var Usuario|null $usuario */
        $usuario = Usuario::with('empresa')->where('email', $normalizedEmail)->first();

        if (!$usuario) {
            /** @var Usuario $usuario */
            $usuario = DB::transaction(function () use ($normalizedEmail, $cleanNombre, $cleanApellidos): Usuario {
                $fullName = trim("{$cleanNombre} {$cleanApellidos}");
                $empresaNombre = $fullName . ' Labs S.A.';

                $empresa = Empresa::create([
                    'nombre' => $empresaNombre,
                    'nombre_comercial' => $fullName . ' Labs',
                    'razon_social' => $empresaNombre,
                    'num_identificacion_dgt' => '3-101-' . str_pad((string) random_int(100000, 999999), 6, '0', STR_PAD_LEFT),
                    'tipo_identificacion' => '02',
                    'activo' => true,
                    'eliminado' => false,
                ]);

                $cargo = Cargo::where('nombre', 'Administrador')->first()
                    ?: Cargo::where('nombre', 'like', '%Admin%')->first()
                    ?: Cargo::first();

                $createdUser = Usuario::create([
                    'nombre' => $cleanNombre,
                    'apellidos' => $cleanApellidos,
                    'email' => $normalizedEmail,
                    'password_hash' => Hash::make(Str::random(32)),
                    'empresa_id' => $empresa->id,
                    'cargo_id' => $cargo?->id,
                    'activo' => true,
                    'eliminado' => false,
                ]);

                // Solo asignar rol operativo de tenant (nunca Super Administrador)
                $rol = Rol::where('nombre', 'Administrador')->first()
                    ?: Rol::where('nombre', 'Usuario')->first();
                if ($rol) {
                    $createdUser->assignRoles([$rol->id]);
                    $createdUser->clearPermissionCache();
                }

                $tenantId = 'sl_tenant_' . str_pad((string) $empresa->id, 6, '0', STR_PAD_LEFT);
                Subscription::withoutGlobalScopes()->forceCreate([
                    'tenant_id' => $tenantId,
                    'empresa_id' => $empresa->id,
                    'usuario_id' => $createdUser->id,
                    'plan' => 'free',
                    'status' => 'active',
                    'max_users' => 1,
                    'max_invoices_month' => 10,
                    'max_ai_queries_month' => 5,
                    'current_period_end' => now()->addYear(),
                ]);

                TenantUsage::create([
                    'tenant_id' => $tenantId,
                    'active_users_count' => 1,
                    'invoices_count_current_month' => 0,
                    'ai_queries_count_current_month' => 0,
                ]);

                $createdUser->setRelation('empresa', $empresa);

                return $createdUser;
            });
        }

        if ((bool) $usuario->getAttribute('activo') === false || (bool) $usuario->getAttribute('eliminado') === true) {
            throw new AuthorizationException('La cuenta de usuario se encuentra inactiva o eliminada.');
        }

        $empresa = $usuario->empresa;
        if (!$empresa || (bool) $empresa->getAttribute('activo') === false) {
            throw MultiTenancyException::empresaInactiva((int) ($usuario->empresa_id ?? 0));
        }

        return $usuario;
    }

    /**
     * Emite un código opaco CSPRNG de 128 caracteres hex (64 bytes) almacenado por hash SHA-256 con TTL 60s.
     */
    public function issueExchangeCode(Usuario $usuario, string $provider): string
    {
        $code = bin2hex(random_bytes(64));

        Cache::put(
            $this->exchangeCacheKey($code),
            [
                'usuario_id' => $usuario->id,
                'provider' => $provider,
            ],
            self::EXCHANGE_CODE_TTL_SECONDS
        );

        return $code;
    }

    /**
     * Canjea un código opaco de un solo uso por una sesión Sanctum o un reto MFA.
     *
     * @return array{mfa_required: true, mfa_token: string, expires_in: int}
     *         |array{mfa_required: false, usuario: Usuario, token: string, permissions: array<int, string>, plan: string}
     *
     * @throws BusinessException
     * @throws MultiTenancyException
     */
    public function exchangeCode(string $code): array
    {
        $payload = Cache::pull($this->exchangeCacheKey($code));

        if (!is_array($payload) || empty($payload['usuario_id'])) {
            throw new AuthenticationException('El código de intercambio OAuth es inválido o ha expirado.');
        }

        /** @var Usuario|null $usuario */
        $usuario = Usuario::with('empresa')
            ->whereKey((int) $payload['usuario_id'])
            ->where('activo', true)
            ->where('eliminado', false)
            ->first();

        if (!$usuario) {
            throw new AuthenticationException('Usuario no encontrado o inactivo.');
        }

        if (!$usuario->empresa || (bool) $usuario->empresa->getAttribute('activo') === false) {
            throw MultiTenancyException::empresaInactiva((int) ($usuario->empresa_id ?? 0));
        }

        if ($this->mfaService->isEnabled($usuario)) {
            return [
                'mfa_required' => true,
                'mfa_token' => $this->mfaChallenges->issue($usuario),
                'expires_in' => MfaChallengeService::TTL_SECONDS,
            ];
        }

        $provider = is_string($payload['provider'] ?? null) ? $payload['provider'] : 'oauth';
        $session = $this->authService->issueSession($usuario, $provider . '-sso');

        $subscription = Subscription::where('empresa_id', $usuario->empresa_id)->first();
        $plan = $subscription ? (string) $subscription->plan : 'free';

        return array_merge($session, ['plan' => $plan]);
    }

    /**
     * Construye una URL de redirección segura añadiendo query params al origen validado.
     *
     * @param array<string, string> $queryParams
     */
    public function buildRedirectUrl(string $origin, array $queryParams): string
    {
        $safeOrigin = $this->safeFallbackOrigin($origin);
        $separator = str_contains($safeOrigin, '?') ? '&' : '?';

        return $safeOrigin . $separator . http_build_query($queryParams);
    }

    private function exchangeCacheKey(string $code): string
    {
        return 'oauth_exchange:' . hash('sha256', $code);
    }
}
