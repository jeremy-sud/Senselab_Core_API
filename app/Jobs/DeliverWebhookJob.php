<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Models\Notificacion;
use App\Models\Usuario;
use App\Models\Webhook;
use App\Models\WebhookLog;
use App\Services\Http\SafeWebhookHttpClient;
use App\Support\AppVersion;
use App\Support\Webhooks\WebhookSignature;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Spatie\Multitenancy\Jobs\NotTenantAware;

/**
 * Job para entregar un webhook a la URL configurada.
 *
 * FASE 20 + FASE 45 + FASE 68.3: Entrega asíncrona con retry exponencial,
 * firma anti-replay v2 (`X-Webhook-Signature: t=<ts>,v1=HMAC(ts + "." + payload)`),
 * cliente HTTP endurecido SafeWebhookHttpClient (SSRF cero-bypass) y circuit breaker
 * que auto-pausa endpoints tras >= 10 fallos consecutivos notificando a administradores.
 */
class DeliverWebhookJob implements ShouldQueue, NotTenantAware
{
    use Queueable;

    public int $tries = 1;
    public int $maxExceptions = 1;
    public int $timeout = 60;

    /**
     * @param int $webhookId
     * @param string $evento
     * @param array<string, mixed> $payload
     * @param int $empresaId
     * @param int $intento
     * @param int $maxReintentos
     */
    public function __construct(
        public readonly int $webhookId,
        public readonly string $evento,
        public readonly array $payload,
        public readonly int $empresaId,
        public readonly int $intento = 1,
        public readonly int $maxReintentos = 3,
    ) {
        $this->onQueue('webhooks');
    }

    public function handle(?SafeWebhookHttpClient $httpClient = null): void
    {
        $client = $httpClient ?? app(SafeWebhookHttpClient::class);

        /** @var Webhook|null $webhook */
        $webhook = Webhook::withoutGlobalScopes()
            ->where('empresa_id', $this->empresaId)
            ->find($this->webhookId);

        if (! $webhook instanceof Webhook || ! $webhook->getAttribute('activo') || (bool) $webhook->getAttribute('eliminado')) {
            Log::info('DeliverWebhookJob: Webhook no activo o eliminado', [
                'webhook_id' => $this->webhookId,
                'evento' => $this->evento,
            ]);

            return;
        }

        // Validación SSRF previa antes de crear registros o iniciar conexión
        $validation = $client->validateUrl((string) $webhook->url);
        if (! $validation['valid']) {
            Log::warning('DeliverWebhookJob: URL destino bloqueada por validación SSRF', [
                'webhook_id' => $this->webhookId,
                'error_key' => $validation['error_key'],
            ]);

            return;
        }

        $payloadJson = json_encode($this->buildPayload(), JSON_THROW_ON_ERROR);
        $timestamp = time();
        $signatureHeader = $this->generateSignature($payloadJson, (string) $webhook->secret, $timestamp);

        /** @var WebhookLog $log */
        $log = WebhookLog::withoutGlobalScopes()->forceCreate([
            'webhook_id' => $this->webhookId,
            'empresa_id' => $this->empresaId,
            'evento' => $this->evento,
            'estado' => WebhookLog::ESTADO_PENDIENTE,
            'payload' => $this->payload,
            'payload_size' => strlen($payloadJson),
            'intento' => $this->intento,
        ]);

        $result = $client->postJson(
            (string) $webhook->url,
            $payloadJson,
            [
                'Content-Type' => 'application/json',
                'X-Webhook-Signature' => $signatureHeader,
                'X-Webhook-Event' => $this->evento,
                'X-Webhook-Id' => (string) $this->webhookId,
                'X-Webhook-Timestamp' => (string) $timestamp,
                'User-Agent' => AppVersion::userAgent(),
            ],
            (int) ($webhook->timeout_segundos ?: 10)
        );

        if ($result['exitoso']) {
            $log->update([
                'estado' => WebhookLog::ESTADO_EXITOSO,
                'codigo_respuesta' => $result['codigo_respuesta'],
                'latencia_ms' => $result['latencia_ms'],
                'respuesta' => $result['respuesta'],
            ]);

            if ((int) ($webhook->consecutive_failures ?? 0) > 0 || $webhook->last_failure_at !== null) {
                $webhook->forceFill([
                    'consecutive_failures' => 0,
                    'last_failure_at' => null,
                    'last_failure_reason' => null,
                ])->saveQuietly();
            }

            Log::info('DeliverWebhookJob: Entrega exitosa', [
                'webhook_id' => $this->webhookId,
                'evento' => $this->evento,
                'status' => $result['codigo_respuesta'],
                'latencia_ms' => $result['latencia_ms'],
            ]);

            return;
        }

        // Nunca almacenar cuerpos crudos de respuestas no-2xx en webhook_logs
        $this->handleFailure(
            $log,
            $webhook,
            $result['latencia_ms'],
            $result['codigo_respuesta'],
            $result['error'],
            ! $result['bloqueado_ssrf']
        );
    }

    /**
     * @internal Usado en pruebas unitarias
     */
    private function handleFailure(
        WebhookLog $log,
        Webhook $webhook,
        int $latencia,
        ?int $statusCode,
        ?string $error,
        bool $allowRetry = true
    ): void {
        $puedeReintentar = $allowRetry && $this->intento < $this->maxReintentos;
        $proximoReintento = $puedeReintentar
            ? now()->addSeconds($this->calcularBackoff())
            : null;
        $sanitizedError = mb_substr($error ?? 'Error desconocido', 0, 500);

        $log->update([
            'estado' => WebhookLog::ESTADO_FALLIDO,
            'codigo_respuesta' => $statusCode,
            'latencia_ms' => $latencia,
            'respuesta' => null,
            'error' => $sanitizedError,
            'proximo_reintento_en' => $proximoReintento,
        ]);

        Log::warning('DeliverWebhookJob: Entrega fallida', [
            'webhook_id' => $this->webhookId,
            'evento' => $this->evento,
            'intento' => $this->intento,
            'max_reintentos' => $this->maxReintentos,
            'status' => $statusCode,
            'puede_reintentar' => $puedeReintentar,
        ]);

        if ($puedeReintentar) {
            self::dispatch(
                $this->webhookId,
                $this->evento,
                $this->payload,
                $this->empresaId,
                $this->intento + 1,
                $this->maxReintentos,
            )->delay($this->calcularBackoff());

            return;
        }

        $this->recordTerminalFailureAndTripCircuitBreaker($webhook, $sanitizedError);
    }

    /**
     * Incrementa fallos consecutivos y auto-pausa el webhook al alcanzar el umbral
     * del circuit breaker (>= 10), notificando a los administradores del inquilino.
     */
    private function recordTerminalFailureAndTripCircuitBreaker(Webhook $webhook, string $reason): void
    {
        $threshold = max(1, (int) config('webhooks.circuit_breaker_threshold', 10));
        $newFailures = (int) ($webhook->consecutive_failures ?? 0) + 1;
        $shouldAutoPause = $newFailures >= $threshold;

        $updates = [
            'consecutive_failures' => $newFailures,
            'last_failure_at' => now(),
            'last_failure_reason' => $reason,
        ];

        if ($shouldAutoPause) {
            $updates['activo'] = false;
            $updates['auto_paused_at'] = now();
        }

        $webhook->forceFill($updates)->saveQuietly();

        if (! $shouldAutoPause) {
            return;
        }

        Log::error('DeliverWebhookJob: Circuit breaker disparado — webhook auto-pausado', [
            'webhook_id' => $webhook->id,
            'empresa_id' => $this->empresaId,
            'consecutive_failures' => $newFailures,
            'threshold' => $threshold,
        ]);

        $this->notifyTenantAdminsAutoPaused($webhook, $newFailures, $reason);
    }

    private function notifyTenantAdminsAutoPaused(Webhook $webhook, int $failures, string $reason): void
    {
        try {
            $admins = Usuario::withoutGlobalScopes()
                ->where('empresa_id', $this->empresaId)
                ->where('activo', true)
                ->whereHas('roles', static function ($q): void {
                    $q->whereIn('nombre', ['Administrador', 'Super Administrador']);
                })
                ->limit(10)
                ->get(['id']);

            if ($admins->isEmpty()) {
                $admins = Usuario::withoutGlobalScopes()
                    ->where('empresa_id', $this->empresaId)
                    ->where('activo', true)
                    ->limit(3)
                    ->get(['id']);
            }

            foreach ($admins as $admin) {
                Notificacion::createForTenant($this->empresaId, [
                    'usuario_id' => $admin->id,
                    'tipo' => Notificacion::TIPO_WARNING,
                    'titulo' => "Webhook auto-pausado: {$webhook->nombre}",
                    'mensaje' => mb_substr(
                        "El webhook #{$webhook->id} ({$webhook->url}) fue pausado automáticamente tras {$failures} fallos consecutivos. Último error: {$reason}",
                        0,
                        500
                    ),
                    'datos' => [
                        'webhook_id' => $webhook->id,
                        'evento' => $this->evento,
                        'consecutive_failures' => $failures,
                    ],
                    'url' => "/configuracion/webhooks/{$webhook->id}",
                    'prioridad' => Notificacion::PRIORIDAD_ALTA,
                    'leida' => false,
                ]);
            }
        } catch (\Throwable $e) {
            Log::warning('DeliverWebhookJob: Error al notificar auto-pausa a administradores', [
                'webhook_id' => $webhook->id,
                'error' => $e->getMessage(),
            ]);
        }
    }

    /**
     * Calcula el backoff exponencial en segundos: 30, 120, 480...
     *
     * @internal Usado en pruebas unitarias
     */
    private function calcularBackoff(): int
    {
        return (int) (30 * pow(4, $this->intento - 1));
    }

    /**
     * Genera firma v2 anti-replay HMAC-SHA256 (`t=<ts>,v1=<hmac>`).
     *
     * @internal Usado en pruebas unitarias
     */
    private function generateSignature(string $payloadJson, string $secret, ?int $timestamp = null): string
    {
        return WebhookSignature::sign($payloadJson, $secret, $timestamp)['header'];
    }

    /**
     * Construye el payload completo del webhook.
     *
     * @internal Usado en pruebas unitarias
     * @return array{evento: string, timestamp: string, datos: array<string, mixed>}
     */
    private function buildPayload(): array
    {
        return [
            'evento' => $this->evento,
            'timestamp' => now()->toIso8601String(),
            'datos' => $this->payload,
        ];
    }

    public function failed(\Throwable $exception): void
    {
        Log::error('DeliverWebhookJob: Job falló permanentemente', [
            'webhook_id' => $this->webhookId,
            'empresa_id' => $this->empresaId,
            'evento' => $this->evento,
            'intento' => $this->intento,
            'error' => $exception->getMessage(),
        ]);
    }
}
