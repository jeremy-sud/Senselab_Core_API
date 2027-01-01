<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Webhook;
use App\Models\WebhookLog;
use App\Services\Http\SafeWebhookHttpClient;
use App\Support\AppVersion;
use App\Support\Webhooks\WebhookSignature;
use Illuminate\Contracts\Pagination\CursorPaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Str;

/**
 * Servicio para gestionar Webhooks (CRUD, logs, firma v2 y circuit breaker).
 *
 * @extends BaseService<Webhook>
 */
class WebhookService extends BaseService
{
    protected string $modelClass = Webhook::class;

    /** @var string[] */
    protected array $searchFields = ['nombre', 'url', 'descripcion'];

    /** @var array<int, string> */
    protected array $defaultRelations = ['empresa'];

    /**
     * @param Builder<Webhook> $query
     * @param array<string, mixed> $filtros
     */
    protected function applyFilters(Builder $query, array $filtros): void
    {
        $query->where('eliminado', false);

        if (!empty($filtros['empresa_id'])) {
            $query->where('empresa_id', $filtros['empresa_id']);
        }

        if (isset($filtros['activo'])) {
            $query->where('activo', (bool) $filtros['activo']);
        }

        if (!empty($filtros['evento'])) {
            $query->whereJsonContains('eventos', $filtros['evento']);
        }
    }

    /**
     * @param array<string, mixed> $data
     */
    protected function beforeCreate(array &$data): void
    {
        if (empty($data['secret'])) {
            $data['secret'] = Str::random(64);
        }
    }

    /**
     * @param Webhook $model
     * @param array<string, mixed> $data
     */
    protected function beforeUpdate(Model $model, array &$data): void
    {
        if (array_key_exists('activo', $data) && (bool) $data['activo'] === true && ! $model->activo) {
            $data['consecutive_failures'] = 0;
            $data['auto_paused_at'] = null;
            $data['last_failure_reason'] = null;
        }
    }

    /**
     * Obtiene los logs de un webhook específico (paginación offset).
     *
     * @return LengthAwarePaginator<int, WebhookLog>
     */
    public function obtenerLogs(int $webhookId, int $perPage = 20): LengthAwarePaginator
    {
        return WebhookLog::where('webhook_id', $webhookId)
            ->orderByDesc('creado_en')
            ->orderByDesc('id')
            ->paginate($perPage);
    }

    /**
     * Obtiene los logs de un webhook con paginación por cursor (FASE 69.3).
     *
     * @return CursorPaginator<int, WebhookLog>
     */
    public function obtenerLogsCursor(int $webhookId, int $perPage = 20, ?string $cursor = null): CursorPaginator
    {
        return WebhookLog::where('webhook_id', $webhookId)
            ->orderByDesc('creado_en')
            ->orderByDesc('id')
            ->cursorPaginate($perPage, ['*'], 'cursor', $cursor);
    }

    /**
     * Reactiva manualmente un webhook auto-pausado por el circuit breaker.
     */
    public function reactivar(Webhook $webhook): Webhook
    {
        $webhook->update([
            'activo' => true,
            'consecutive_failures' => 0,
            'auto_paused_at' => null,
            'last_failure_at' => null,
            'last_failure_reason' => null,
        ]);

        return $webhook->fresh(['empresa']) ?? $webhook;
    }

    /**
     * Regenera el secret de un webhook y lo retorna.
     */
    public function regenerarSecret(Webhook $webhook): string
    {
        $nuevoSecret = Str::random(64);
        $webhook->update(['secret' => $nuevoSecret]);

        return $nuevoSecret;
    }

    /**
     * Prueba la conectividad de un webhook enviando un evento de test mediante cliente SSRF-safe
     * con firma anti-replay v2 (`X-Webhook-Signature: t=<ts>,v1=<hmac>`).
     *
     * @return array{exitoso: bool, codigo_respuesta: int|null, latencia_ms: int|null, error: string|null}
     */
    public function probar(Webhook $webhook, ?SafeWebhookHttpClient $httpClient = null): array
    {
        $client = $httpClient ?? app(SafeWebhookHttpClient::class);

        $payload = json_encode([
            'evento' => 'webhook.test',
            'timestamp' => now()->toIso8601String(),
            'datos' => ['mensaje' => 'Prueba de conectividad'],
        ], JSON_THROW_ON_ERROR);

        $signed = WebhookSignature::sign($payload, (string) $webhook->secret);

        $result = $client->postJson(
            (string) $webhook->url,
            $payload,
            [
                'Content-Type' => 'application/json',
                'X-Webhook-Signature' => $signed['header'],
                'X-Webhook-Timestamp' => $signed['timestamp'],
                'X-Webhook-Event' => 'webhook.test',
                'X-Webhook-Id' => (string) $webhook->id,
                'User-Agent' => AppVersion::userAgent(),
            ],
            (int) ($webhook->timeout_segundos ?: 10)
        );

        return [
            'exitoso' => $result['exitoso'],
            'codigo_respuesta' => $result['codigo_respuesta'],
            'latencia_ms' => $result['latencia_ms'],
            'error' => $result['error'],
        ];
    }
}
