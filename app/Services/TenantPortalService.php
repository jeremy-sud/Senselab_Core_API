<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\AuditLog;
use App\Models\Configuracion;
use App\Models\SesionUsuario;
use App\Models\Usuario;
use App\Models\Venta;
use App\Models\Webhook;
use Illuminate\Support\Str;
use Laravel\Sanctum\PersonalAccessToken;

/**
 * Servicio centralizado para el Portal B2B del Inquilino (portal.scisenselab.com).
 *
 * Consolida con datos reales (zero mocks) las operaciones de webhooks, sesiones activas,
 * bitácora de seguridad, branding corporativo e historial de facturación del tenant.
 */
class TenantPortalService
{
    public function __construct(
        private readonly WebhookService $webhookService
    ) {
    }

    // =========================================================================
    // WEBHOOKS DEL TENANT (backed by real `webhooks` table + WebhookService)
    // =========================================================================

    /**
     * @return list<array<string, mixed>>
     */
    public function listWebhooks(int $empresaId): array
    {
        return array_values(Webhook::withoutGlobalScopes()
            ->where('empresa_id', $empresaId)
            ->where('eliminado', false)
            ->orderByDesc('creado_en')
            ->get()
            ->map(fn (Webhook $webhook): array => $this->formatWebhook($webhook, false))
            ->all());
    }

    /**
     * @param  array{url: string, events: list<string>, name?: string|null, active?: bool}  $data
     * @return array<string, mixed>
     */
    public function createWebhook(int $empresaId, array $data): array
    {
        $secret = 'whsec_' . bin2hex(random_bytes(24));

        /** @var Webhook $webhook */
        $webhook = $this->webhookService->crear([
            'empresa_id' => $empresaId,
            'nombre' => $data['name'] ?? ('Portal Webhook ' . Str::upper(Str::random(4))),
            'url' => $data['url'],
            'eventos' => $data['events'],
            'secret' => $secret,
            'activo' => $data['active'] ?? true,
            'eliminado' => false,
            'timeout_segundos' => 10,
            'max_reintentos' => 3,
        ]);

        return $this->formatWebhook($webhook, true);
    }

    /**
     * @param  array{url?: string, events?: list<string>, name?: string, active?: bool}  $data
     * @return array<string, mixed>|null
     */
    public function updateWebhook(int $empresaId, int $webhookId, array $data): ?array
    {
        $webhook = $this->findTenantWebhook($empresaId, $webhookId);
        if (! $webhook) {
            return null;
        }

        $payload = [];
        if (array_key_exists('url', $data)) {
            $payload['url'] = $data['url'];
        }
        if (array_key_exists('events', $data)) {
            $payload['eventos'] = $data['events'];
        }
        if (array_key_exists('name', $data)) {
            $payload['nombre'] = $data['name'];
        }
        if (array_key_exists('active', $data)) {
            $payload['activo'] = (bool) $data['active'];
        }

        if ($payload !== []) {
            $webhook->update($payload);
            $webhook->refresh();
        }

        return $this->formatWebhook($webhook, false);
    }

    public function deleteWebhook(int $empresaId, int $webhookId): bool
    {
        $webhook = $this->findTenantWebhook($empresaId, $webhookId);
        if (! $webhook) {
            return false;
        }

        $webhook->delete();

        return true;
    }

    /**
     * @return array{found: bool, result?: array{exitoso: bool, codigo_respuesta: int|null, latencia_ms: int|null, error: string|null}}
     */
    public function testWebhook(int $empresaId, int $webhookId): array
    {
        $webhook = $this->findTenantWebhook($empresaId, $webhookId);
        if (! $webhook) {
            return ['found' => false];
        }

        return [
            'found' => true,
            'result' => $this->webhookService->probar($webhook),
        ];
    }

    // =========================================================================
    // SESIONES ACTIVAS (Sanctum personal_access_tokens + sesiones_usuarios)
    // =========================================================================

    /**
     * @return list<array<string, mixed>>
     */
    public function listSessions(Usuario $user, ?int $currentTokenId, ?string $requestIp): array
    {
        $sessions = [];

        // 1. Tokens Sanctum activos del usuario
        $tokens = $user->tokens()->orderByDesc('last_used_at')->orderByDesc('created_at')->get();
        $stepUpTtl = max(60, (int) config('security.step_up.ttl_seconds', 300));
        foreach ($tokens as $token) {
            $isCurrent = $currentTokenId !== null && (int) $token->id === $currentTokenId;
            $deviceName = $token->getAttribute('device_name');
            $storedIp = $token->getAttribute('ip_address');
            $storedUa = $token->getAttribute('user_agent');
            $rawStepUp = $token->getAttribute('step_up_verified_at');
            $stepUpActive = $rawStepUp !== null && $rawStepUp !== ''
                && \Carbon\Carbon::parse($rawStepUp)->addSeconds($stepUpTtl)->isFuture();

            $sessions[] = [
                'id' => 'token_' . $token->id,
                'device' => is_string($deviceName) && $deviceName !== '' ? $deviceName : ($token->name ?: 'API Token'),
                'ip' => is_string($storedIp) && $storedIp !== '' ? $storedIp : ($isCurrent ? $requestIp : null),
                'user_agent' => is_string($storedUa) ? $storedUa : null,
                'current' => $isCurrent,
                'step_up_active' => $stepUpActive,
                'last_used_at' => $token->last_used_at?->toISOString(),
                'date' => ($token->last_used_at ?? $token->created_at)?->toISOString(),
            ];
        }

        // 2. Registros explícitos en sesiones_usuarios
        $dbSessions = SesionUsuario::query()
            ->where('usuario_id', $user->id)
            ->where('activo', true)
            ->orderByDesc('ultimo_acceso')
            ->get();

        foreach ($dbSessions as $session) {
            $sessions[] = [
                'id' => 'sess_' . $session->id,
                'device' => trim($session->navegador . ' on ' . $session->sistema_operativo),
                'ip' => $session->ip_address,
                'current' => false,
                'last_used_at' => $session->ultimo_acceso?->toISOString(),
                'date' => ($session->ultimo_acceso ?? $session->creado_en)?->toISOString(),
            ];
        }

        return $sessions;
    }

    public function revokeSession(Usuario $user, string $sessionIdentifier): bool
    {
        if (str_starts_with($sessionIdentifier, 'token_')) {
            $tokenId = (int) substr($sessionIdentifier, 6);
            if ($tokenId <= 0) {
                return false;
            }

            $deleted = PersonalAccessToken::query()
                ->where('id', $tokenId)
                ->where('tokenable_id', $user->id)
                ->where('tokenable_type', Usuario::class)
                ->delete();

            return $deleted > 0;
        }

        $numericId = str_starts_with($sessionIdentifier, 'sess_')
            ? (int) substr($sessionIdentifier, 5)
            : (int) $sessionIdentifier;

        if ($numericId <= 0) {
            return false;
        }

        $session = SesionUsuario::query()
            ->where('id', $numericId)
            ->where('usuario_id', $user->id)
            ->first();

        if ($session) {
            $session->update(['activo' => false]);

            return true;
        }

        // Fallback: intentar revocar por ID numérico directo de token Sanctum
        $deleted = PersonalAccessToken::query()
            ->where('id', $numericId)
            ->where('tokenable_id', $user->id)
            ->where('tokenable_type', Usuario::class)
            ->delete();

        return $deleted > 0;
    }

    // =========================================================================
    // LOGS DE SEGURIDAD Y AUDITORÍA DEL TENANT
    // =========================================================================

    /**
     * @return list<array<string, mixed>>
     */
    public function listSecurityLogs(int $empresaId, int $limit = 50): array
    {
        $tenantUserIds = Usuario::query()
            ->where('empresa_id', $empresaId)
            ->pluck('id');

        if ($tenantUserIds->isEmpty()) {
            return [];
        }

        return array_values(AuditLog::query()
            ->whereIn('user_id', $tenantUserIds)
            ->orderByDesc('created_at')
            ->limit(min(max($limit, 1), 200))
            ->get()
            ->map(function (AuditLog $log): array {
                $action = (string) $log->action;

                return [
                    'id' => 'aud_' . $log->id,
                    'event' => $action,
                    'user' => $log->user_email ?? $log->user_name,
                    'ip' => $log->ip_address,
                    'method' => $log->request_method,
                    'path' => $log->request_path,
                    'date' => $log->created_at?->toISOString(),
                    'severity' => $this->resolveLogSeverity($action),
                    'category' => $this->resolveLogCategory($action, (string) $log->auditable_type),
                ];
            })
            ->all());
    }

    // =========================================================================
    // BRANDING & CONFIGURACIÓN CORPORATIVA DEL TENANT
    // =========================================================================

    /**
     * @return array<string, mixed>
     */
    public function getBranding(Usuario $user): array
    {
        $empresa = $user->empresa;

        if (! $empresa) {
            return [
                'logo_url' => null,
                'primary_color' => '#6366f1',
                'company_name' => null,
                'identificacion' => null,
                'actividad_economica' => null,
                'direccion' => null,
            ];
        }

        $isConfigured = ! empty($empresa->nombre)
            && ! in_array($empresa->nombre, ['Nueva Empresa', 'Senselab HQ', 'Mi Empresa'], true)
            && ! empty($empresa->num_identificacion_dgt)
            && ! empty($empresa->actividad_economica_principal)
            && ! empty($empresa->direccion);

        $primaryColor = Configuracion::obtenerPorClave($empresa->id, 'branding_primary_color', '#6366f1');
        $logoUrl = Configuracion::obtenerPorClave($empresa->id, 'branding_logo_url', null);

        return [
            'logo_url' => $logoUrl,
            'primary_color' => $primaryColor,
            'company_name' => $isConfigured ? $empresa->nombre : null,
            'identificacion' => $empresa->num_identificacion_dgt,
            'actividad_economica' => $empresa->actividad_economica_principal,
            'direccion' => $empresa->direccion,
        ];
    }

    /**
     * @param  array{company_name: string, identificacion: string, actividad_economica: string, direccion: string, primary_color?: string|null, logo_url?: string|null}  $data
     * @return array<string, mixed>
     */
    public function updateBranding(Usuario $user, array $data): array
    {
        $empresa = $user->empresa;

        if (! $empresa) {
            throw new \App\Exceptions\MultiTenancyException('El usuario no tiene una empresa asociada.');
        }

        $empresa->update([
            'nombre' => $data['company_name'],
            'num_identificacion_dgt' => $data['identificacion'],
            'actividad_economica_principal' => $data['actividad_economica'],
            'direccion' => $data['direccion'],
        ]);

        if (array_key_exists('primary_color', $data) && $data['primary_color'] !== null) {
            Configuracion::updateOrCreate(
                ['empresa_id' => $empresa->id, 'clave' => 'branding_primary_color'],
                ['valor' => $data['primary_color'], 'tipo_dato' => 'string']
            );
        }

        if (array_key_exists('logo_url', $data)) {
            Configuracion::updateOrCreate(
                ['empresa_id' => $empresa->id, 'clave' => 'branding_logo_url'],
                ['valor' => (string) ($data['logo_url'] ?? ''), 'tipo_dato' => 'string']
            );
        }

        $primaryColor = Configuracion::obtenerPorClave($empresa->id, 'branding_primary_color', $data['primary_color'] ?? '#6366f1');
        $logoUrl = Configuracion::obtenerPorClave($empresa->id, 'branding_logo_url', $data['logo_url'] ?? null);

        return [
            'success' => true,
            'company_name' => $empresa->nombre,
            'identificacion' => $empresa->num_identificacion_dgt,
            'actividad_economica' => $empresa->actividad_economica_principal,
            'direccion' => $empresa->direccion,
            'logo_url' => $logoUrl !== '' ? $logoUrl : null,
            'primary_color' => $primaryColor,
        ];
    }

    // =========================================================================
    // FACTURAS / VENTAS DEL TENANT
    // =========================================================================

    /**
     * @return array{data: list<array<string, mixed>>, pagination: array<string, int>}
     */
    public function listInvoices(int $empresaId, int $perPage = 15): array
    {
        $paginator = Venta::withoutGlobalScopes()
            ->with(['cliente:id,nombre,apellidos'])
            ->where('empresa_id', $empresaId)
            ->where('eliminado', false)
            ->orderByDesc('fecha_venta')
            ->orderByDesc('id')
            ->paginate(min(max($perPage, 1), 100));

        $items = [];
        foreach ($paginator->items() as $venta) {
            /** @var Venta $venta */
            $clienteNombre = $venta->cliente
                ? trim(((string) $venta->cliente->nombre) . ' ' . ((string) ($venta->cliente->apellidos ?? '')))
                : 'Cliente Contado';

            $items[] = [
                'id' => $venta->consecutivo_hacienda
                    ?: ($venta->numero_comprobante ?: ('INV-' . $venta->id)),
                'venta_id' => $venta->id,
                'client_name' => $clienteNombre,
                'total' => (float) ($venta->monto_total_venta ?? 0),
                'currency' => $venta->moneda ?? 'CRC',
                'status' => strtolower((string) ($venta->estado_hacienda ?: ($venta->estado_venta ?? 'emitida'))),
                'date' => $venta->getAttribute('fecha_venta') !== null ? (string) $venta->fecha_venta : null,
            ];
        }

        return [
            'data' => $items,
            'pagination' => [
                'current_page' => $paginator->currentPage(),
                'total_pages' => $paginator->lastPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
            ],
        ];
    }

    // =========================================================================
    // HELPERS PRIVADOS
    // =========================================================================

    private function findTenantWebhook(int $empresaId, int $webhookId): ?Webhook
    {
        return Webhook::withoutGlobalScopes()
            ->where('empresa_id', $empresaId)
            ->where('eliminado', false)
            ->find($webhookId);
    }

    /**
     * @return array<string, mixed>
     */
    private function formatWebhook(Webhook $webhook, bool $exposeSecret): array
    {
        $secret = (string) ($webhook->secret ?? '');

        return [
            'id' => (string) $webhook->id,
            'name' => $webhook->nombre,
            'url' => $webhook->url,
            'events' => $webhook->eventos ?? [],
            'active' => (bool) $webhook->activo,
            'secret' => $exposeSecret ? $secret : ($secret !== '' ? substr($secret, 0, 10) . '••••••••' : null),
            'created_at' => $webhook->creado_en->toISOString(),
        ];
    }

    private function resolveLogSeverity(string $action): string
    {
        $normalized = strtolower($action);

        if (str_contains($normalized, 'delete') || str_contains($normalized, 'revoke') || str_contains($normalized, 'fail')) {
            return 'warning';
        }
        if (str_contains($normalized, 'login') || str_contains($normalized, 'create')) {
            return 'success';
        }

        return 'info';
    }

    private function resolveLogCategory(string $action, string $auditableType): string
    {
        $normalized = strtolower($action . ' ' . $auditableType);

        if (str_contains($normalized, 'auth') || str_contains($normalized, 'login') || str_contains($normalized, 'mfa')) {
            return 'Auth';
        }
        if (str_contains($normalized, 'subscription') || str_contains($normalized, 'billing') || str_contains($normalized, 'pago')) {
            return 'Billing';
        }
        if (str_contains($normalized, 'api') || str_contains($normalized, 'security') || str_contains($normalized, 'rol')) {
            return 'Security';
        }

        return 'Audit';
    }
}
