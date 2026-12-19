<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Models\Webhook;
use App\Models\WebhookLog;
use App\Services\Http\SafeWebhookHttpClient;
use App\Support\AppVersion;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Spatie\Multitenancy\Jobs\NotTenantAware;

/**
 * Job para entregar un webhook a la URL configurada.
 *
 * FASE 20 + FASE 45: Entrega asíncrona con retry exponencial, firma HMAC-SHA256
 * y cliente HTTP endurecido SafeWebhookHttpClient (SSRF cero-bypass, IP pinning,
 * sin redirects y sin persistencia de cuerpos crudos en respuestas no-2xx).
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
        $signature = $this->generateSignature($payloadJson, (string) $webhook->secret);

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
                'X-Webhook-Signature' => $signature,
                'X-Webhook-Event' => $this->evento,
                'X-Webhook-Id' => (string) $this->webhookId,
                'X-Webhook-Timestamp' => (string) time(),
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

        $log->update([
            'estado' => WebhookLog::ESTADO_FALLIDO,
            'codigo_respuesta' => $statusCode,
            'latencia_ms' => $latencia,
            'respuesta' => null,
            'error' => mb_substr($error ?? 'Error desconocido', 0, 500),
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
     * Genera firma HMAC-SHA256 del payload.
     *
     * @internal Usado en pruebas unitarias
     */
    private function generateSignature(string $payloadJson, string $secret): string
    {
        return 'sha256=' . hash_hmac('sha256', $payloadJson, $secret);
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
