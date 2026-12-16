<?php

declare(strict_types=1);

namespace App\Services\Hacienda;

use App\Exceptions\HaciendaException;
use App\Models\ConfiguracionApi;
use App\Models\FeOAuthToken;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Gestor de Tokens OAuth 2.0 para API de Hacienda (aislado por tenant y protegido por Cache::lock)
 *
 * Maneja obtención, almacenamiento cifrado y refresco atómico de tokens por (empresa_id, ambiente).
 */
class OAuthTokenManager
{
    /**
     * Ambiente actual (sandbox o production)
     */
    protected string $ambiente;

    /**
     * URL del endpoint OAuth
     */
    protected string $tokenUrl;

    /**
     * URL del endpoint de Logout
     */
    protected string $logoutUrl;

    /**
     * ID de la empresa (Tenant)
     */
    protected ?int $empresaId;

    /**
     * Credenciales OAuth
     *
     * @var array<string, mixed>
     */
    protected array $credentials;

    /**
     * Constructor
     */
    public function __construct(mixed $empresaIdOrAmbiente = null, ?string $ambiente = null)
    {
        $currentUser = auth()->user();
        $defaultEmpresaId = $currentUser !== null ? (int) $currentUser->empresa_id : null;

        if (is_string($empresaIdOrAmbiente) && in_array($empresaIdOrAmbiente, ['sandbox', 'production'], true)) {
            $this->empresaId = $defaultEmpresaId;
            $this->ambiente = $empresaIdOrAmbiente;
        } else {
            $this->empresaId = $empresaIdOrAmbiente !== null ? (int) $empresaIdOrAmbiente : $defaultEmpresaId;
            $this->ambiente = $ambiente ?? (string) ConfiguracionApi::obtener(
                'hacienda_environment',
                $this->empresaId,
                config('hacienda.environment', 'sandbox')
            );
        }

        $this->tokenUrl = (string) config("hacienda.api_urls.{$this->ambiente}.oauth", '');
        $this->logoutUrl = (string) config("hacienda.api_urls.{$this->ambiente}.logout", '');

        if ($this->empresaId !== null && $this->empresaId > 0) {
            $this->credentials = [
                'client_id'     => ConfiguracionApi::obtener('hacienda_oauth_client_id', $this->empresaId, config('hacienda.oauth.client_id', 'api-stag')),
                'client_secret' => ConfiguracionApi::obtener('hacienda_oauth_client_secret', $this->empresaId, config('hacienda.oauth.client_secret', '')),
                'grant_type'    => 'password',
                'username'      => ConfiguracionApi::obtener('hacienda_oauth_username', $this->empresaId, config('hacienda.oauth.username')),
                'password'      => ConfiguracionApi::obtener('hacienda_oauth_password', $this->empresaId, config('hacienda.oauth.password')),
                'scope'         => ConfiguracionApi::obtener('hacienda_oauth_scope', $this->empresaId, config('hacienda.oauth.scope', '')),
            ];
        } else {
            $this->credentials = (array) config('hacienda.oauth', []);
        }
    }

    /**
     * Query base de tokens estrictamente aislada por tenant (empresa_id) y ambiente
     *
     * @return Builder<FeOAuthToken>
     */
    protected function tokenQuery(): Builder
    {
        if ($this->empresaId === null || $this->empresaId <= 0) {
            throw HaciendaException::oauthConfigError(
                'Se requiere un empresa_id válido para gestionar tokens OAuth de Hacienda.'
            );
        }

        return FeOAuthToken::withoutGlobalScopes()
            ->where('empresa_id', $this->empresaId)
            ->where('ambiente', $this->ambiente);
    }

    /**
     * Clave del lock distribuido para evitar stampede de refresh OAuth entre workers
     */
    protected function lockKey(): string
    {
        return "hacienda:oauth:{$this->empresaId}:{$this->ambiente}";
    }

    /**
     * Obtener un token válido (existente o nuevo bajo Cache::lock por tenant)
     *
     * @return string Access token
     * @throws HaciendaException
     */
    public function getValidToken(): string
    {
        $token = $this->tokenQuery()
            ->activos()
            ->validos()
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->first();

        if ($token && !$token->proximo_expirar) {
            $token->incrementarUso();

            Log::debug('Usando token OAuth existente', [
                'empresa_id' => $this->empresaId,
                'ambiente' => $this->ambiente,
                'token_id' => $token->id,
                'expires_in' => $token->segundos_restantes . 's',
            ]);

            return (string) $token->access_token;
        }

        // Serializar renovación por (empresa_id, ambiente) para evitar tormentas de login contra IdP Hacienda
        return (string) Cache::lock($this->lockKey(), 15)->block(10, function (): string {
            // Double-check dentro del lock: otro worker pudo renovar mientras esperábamos
            $rechecked = $this->tokenQuery()
                ->activos()
                ->validos()
                ->orderByDesc('created_at')
                ->orderByDesc('id')
                ->first();

            if ($rechecked && !$rechecked->proximo_expirar) {
                $rechecked->incrementarUso();
                return (string) $rechecked->access_token;
            }

            if ($rechecked && !empty($rechecked->refresh_token)) {
                return $this->ejecutarRefreshSinLock($rechecked);
            }

            return $this->obtenerNuevoToken();
        });
    }

    /**
     * Obtener un nuevo token desde el servidor OAuth
     *
     * @return string Access token
     * @throws HaciendaException
     */
    public function obtenerNuevoToken(): string
    {
        $this->validateCredentials();

        Log::info('Solicitando nuevo token OAuth a Hacienda', [
            'empresa_id' => $this->empresaId,
            'ambiente' => $this->ambiente,
            'token_url' => $this->tokenUrl,
        ]);

        try {
            $formParams = [
                'grant_type' => $this->credentials['grant_type'] ?? 'password',
                'client_id' => $this->credentials['client_id'],
                'username' => $this->credentials['username'],
                'password' => $this->credentials['password'],
            ];

            if (!empty($this->credentials['client_secret'])) {
                $formParams['client_secret'] = $this->credentials['client_secret'];
            }
            if (!empty($this->credentials['scope'])) {
                $formParams['scope'] = $this->credentials['scope'];
            }

            $response = Http::timeout((int) config('hacienda.http.timeout', 30))
                ->connectTimeout((int) config('hacienda.http.connect_timeout', 10))
                ->asForm()
                ->accept('application/json')
                ->post($this->tokenUrl, $formParams);

            $statusCode = $response->status();
            $data = $response->json() ?? [];

            if ($statusCode !== 200) {
                Log::error('Error al obtener token OAuth', [
                    'empresa_id' => $this->empresaId,
                    'status_code' => $statusCode,
                    'ambiente' => $this->ambiente,
                ]);

                throw HaciendaException::oauthTokenError(
                    (string) ($data['error_description'] ?? $data['error'] ?? 'Error desconocido'),
                    $statusCode
                );
            }

            if (!isset($data['access_token'])) {
                throw HaciendaException::oauthMissingAccessToken();
            }

            $tokenModel = $this->guardarToken($data);

            Log::info('Token OAuth obtenido exitosamente', [
                'empresa_id' => $this->empresaId,
                'ambiente' => $this->ambiente,
                'token_id' => $tokenModel->id,
                'expires_in' => $data['expires_in'] ?? 'unknown',
                'token_type' => $data['token_type'] ?? 'Bearer',
            ]);

            return (string) $tokenModel->access_token;
        } catch (ConnectionException $e) {
            Log::error('Error de red al obtener token OAuth', [
                'empresa_id' => $this->empresaId,
                'ambiente' => $this->ambiente,
                'error' => $e->getMessage(),
            ]);

            throw HaciendaException::oauthTokenError(
                'Error de conexión con servidor OAuth de Hacienda: ' . $e->getMessage(),
                502
            );
        }
    }

    /**
     * Guardar token cifrado y aislado por tenant en la base de datos
     *
     * @param array<string, mixed> $data
     */
    protected function guardarToken(array $data): FeOAuthToken
    {
        $this->tokenQuery()
            ->where('activo', true)
            ->update(['activo' => false]);

        $expiresIn = (int) ($data['expires_in'] ?? 300);
        $expiresAt = Carbon::now()->addSeconds($expiresIn);

        return FeOAuthToken::createForTenant($this->empresaId, [
            'ambiente' => $this->ambiente,
            'access_token' => (string) $data['access_token'],
            'token_type' => (string) ($data['token_type'] ?? 'Bearer'),
            'expires_in' => $expiresIn,
            'expires_at' => $expiresAt,
            'refresh_token' => isset($data['refresh_token']) ? (string) $data['refresh_token'] : null,
            'scope' => isset($data['scope']) ? (string) $data['scope'] : null,
            'activo' => true,
            'uso_contador' => 0,
            'metadata' => [
                'issued_at' => Carbon::now()->toIso8601String(),
                'token_url' => $this->tokenUrl,
            ],
        ]);
    }

    /**
     * Refrescar token bajo Cache::lock por tenant
     *
     * @return string Nuevo access token
     * @throws HaciendaException
     */
    public function refreshToken(): string
    {
        return (string) Cache::lock($this->lockKey(), 15)->block(10, function (): string {
            $tokenActual = $this->tokenQuery()
                ->activos()
                ->orderByDesc('created_at')
                ->orderByDesc('id')
                ->first();

            return $this->ejecutarRefreshSinLock($tokenActual);
        });
    }

    /**
     * Ejecuta el flujo refresh_token → fallback a nueva sesión (invocado dentro de Cache::lock)
     */
    protected function ejecutarRefreshSinLock(?FeOAuthToken $tokenActual): string
    {
        Log::info('Refrescando token OAuth', [
            'empresa_id' => $this->empresaId,
            'ambiente' => $this->ambiente,
        ]);

        if ($tokenActual && !empty($tokenActual->refresh_token)) {
            try {
                $response = Http::timeout((int) config('hacienda.http.timeout', 30))
                    ->connectTimeout((int) config('hacienda.http.connect_timeout', 10))
                    ->asForm()
                    ->accept('application/json')
                    ->post($this->tokenUrl, [
                        'grant_type' => 'refresh_token',
                        'client_id' => $this->credentials['client_id'] ?? config('hacienda.oauth.client_id', 'api-stag'),
                        'refresh_token' => $tokenActual->refresh_token,
                    ]);

                $statusCode = $response->status();
                $data = $response->json() ?? [];

                if ($statusCode === 200 && isset($data['access_token'])) {
                    $tokenActual->update(['activo' => false]);
                    $nuevoToken = $this->guardarToken($data);

                    Log::info('Token OAuth refrescado exitosamente', [
                        'empresa_id' => $this->empresaId,
                        'ambiente' => $this->ambiente,
                        'token_id' => $nuevoToken->id,
                        'expires_in' => $data['expires_in'] ?? 'unknown',
                    ]);

                    return (string) $nuevoToken->access_token;
                }

                Log::warning('Refresh token inválido o expirado, iniciando nueva sesión', [
                    'empresa_id' => $this->empresaId,
                    'ambiente' => $this->ambiente,
                    'status_code' => $statusCode,
                ]);
            } catch (ConnectionException $e) {
                Log::warning('Error al refrescar token, iniciando nueva sesión', [
                    'empresa_id' => $this->empresaId,
                    'ambiente' => $this->ambiente,
                    'error' => $e->getMessage(),
                ]);
            }
        }

        $this->tokenQuery()
            ->where('activo', true)
            ->update(['activo' => false]);

        return $this->obtenerNuevoToken();
    }

    /**
     * Cerrar sesión (Logout) con el servidor OAuth para el tenant actual
     */
    public function logout(): bool
    {
        if ($this->logoutUrl === '') {
            Log::warning('URL de logout no configurada', [
                'empresa_id' => $this->empresaId,
                'ambiente' => $this->ambiente,
            ]);
            return false;
        }

        $tokenActual = $this->tokenQuery()
            ->activos()
            ->orderByDesc('created_at')
            ->first();

        if (!$tokenActual || empty($tokenActual->refresh_token)) {
            Log::debug('No hay sesión activa para cerrar', [
                'empresa_id' => $this->empresaId,
                'ambiente' => $this->ambiente,
            ]);
            return false;
        }

        try {
            $response = Http::timeout((int) config('hacienda.http.timeout', 30))
                ->connectTimeout((int) config('hacienda.http.connect_timeout', 10))
                ->asForm()
                ->post($this->logoutUrl, [
                    'client_id' => $this->credentials['client_id'] ?? config('hacienda.oauth.client_id', 'api-stag'),
                    'refresh_token' => $tokenActual->refresh_token,
                ]);

            $tokenActual->update(['activo' => false]);

            Log::info('Logout OAuth exitoso', [
                'empresa_id' => $this->empresaId,
                'ambiente' => $this->ambiente,
                'status_code' => $response->status(),
            ]);

            return $response->successful();
        } catch (ConnectionException $e) {
            Log::error('Error al cerrar sesión OAuth', [
                'empresa_id' => $this->empresaId,
                'ambiente' => $this->ambiente,
                'error' => $e->getMessage(),
            ]);

            $tokenActual->update(['activo' => false]);

            return false;
        }
    }

    /**
     * Validar que las credenciales OAuth y el tenant estén configurados
     *
     * @throws HaciendaException
     */
    protected function validateCredentials(): void
    {
        if ($this->empresaId === null || $this->empresaId <= 0) {
            throw HaciendaException::oauthConfigError(
                'Se requiere un empresa_id válido para solicitar un token OAuth de Hacienda.'
            );
        }

        if (empty($this->credentials['client_id'])) {
            throw HaciendaException::oauthConfigError(
                'HACIENDA_OAUTH_CLIENT_ID no está configurado en .env. ' .
                'Debe ser "api-stag" para Sandbox o "api-prod" para Producción.'
            );
        }

        if (empty($this->credentials['username'])) {
            throw HaciendaException::oauthConfigError(
                'HACIENDA_OAUTH_USERNAME no está configurado en .env.'
            );
        }

        if (empty($this->credentials['password'])) {
            throw HaciendaException::oauthConfigError(
                'HACIENDA_OAUTH_PASSWORD no está configurado en .env.'
            );
        }

        if ($this->tokenUrl === '') {
            throw HaciendaException::oauthConfigError(
                "URL de OAuth para ambiente {$this->ambiente} no está configurada."
            );
        }
    }

    /**
     * Limpiar tokens expirados del tenant y ambiente actuales
     */
    public function limpiarTokensExpirados(): int
    {
        $count = $this->tokenQuery()
            ->where('expires_at', '<', Carbon::now()->subDays(7))
            ->delete();

        if ($count > 0) {
            Log::info('Tokens expirados limpiados', [
                'empresa_id' => $this->empresaId,
                'ambiente' => $this->ambiente,
                'count' => $count,
            ]);
        }

        return $count;
    }

    /**
     * Obtener estadísticas de uso de tokens del tenant y ambiente actuales
     *
     * @return array<string, mixed>
     */
    public function getEstadisticas(): array
    {
        $tokenActual = $this->tokenQuery()
            ->activos()
            ->orderByDesc('created_at')
            ->first();

        $totalTokens = $this->tokenQuery()->count();
        $tokensActivos = $this->tokenQuery()->activos()->count();
        $tokensValidos = $this->tokenQuery()->validos()->count();

        return [
            'empresa_id' => $this->empresaId,
            'ambiente' => $this->ambiente,
            'token_actual' => $tokenActual ? [
                'id' => $tokenActual->id,
                'expires_at' => $tokenActual->expires_at->toIso8601String(),
                'segundos_restantes' => $tokenActual->segundos_restantes,
                'uso_contador' => $tokenActual->uso_contador,
                'ultimo_uso' => $tokenActual->ultimo_uso?->toIso8601String(),
            ] : null,
            'total_tokens_historico' => $totalTokens,
            'tokens_activos' => $tokensActivos,
            'tokens_validos' => $tokensValidos,
        ];
    }

    public function getEmpresaId(): ?int
    {
        return $this->empresaId;
    }

    public function getAmbiente(): string
    {
        return $this->ambiente;
    }
}
