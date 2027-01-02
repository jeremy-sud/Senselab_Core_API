<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Models\AiBatchJob;
use App\Services\AI\CabysClassifierService;
use App\Services\AI\OCRService;
use App\Services\Http\SafeWebhookHttpClient;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Spatie\Multitenancy\Jobs\NotTenantAware;
use Throwable;

/**
 * Job asíncrono para lotes OCR y CABYS en cola dedicada `ai` (FASE 71.3).
 */
class ProcessAiBatchJob implements ShouldQueue, NotTenantAware
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public int $tries = 3;

    public int $timeout = 300;

    /**
     * @var list<int>
     */
    public array $backoff = [15, 60, 180];

    public function __construct(
        public readonly int $batchJobId,
        public readonly int $empresaId,
    ) {
        $this->onQueue('ai');
    }

    public function handle(
        OCRService $ocrService,
        CabysClassifierService $cabysService,
        SafeWebhookHttpClient $safeHttpClient,
    ): void {
        $job = AiBatchJob::withoutGlobalScopes()
            ->where('id', $this->batchJobId)
            ->where('empresa_id', $this->empresaId)
            ->first();

        if (! $job instanceof AiBatchJob) {
            return;
        }

        $job->forceFill([
            'status' => AiBatchJob::STATUS_PROCESSING,
            'started_at' => now(),
            'error_message' => null,
        ])->save();

        try {
            $payload = $job->payload;

            if ($job->type === AiBatchJob::TYPE_OCR_BATCH) {
                $filesMeta = is_array($payload['files'] ?? null) ? $payload['files'] : [];
                $paths = [];
                foreach ($filesMeta as $item) {
                    if (is_array($item) && isset($item['path']) && is_string($item['path'])) {
                        $paths[] = $item['path'];
                    }
                }

                $result = $ocrService->scanMultiple($paths, $this->empresaId);
                $processed = (int) ($result['processed'] ?? 0);
                $total = (int) ($result['total'] ?? count($paths));
                $failed = max(0, $total - $processed);

                // Limpiar archivos temporales del lote tras completar
                foreach ($paths as $relPath) {
                    Storage::disk('private')->delete($relPath);
                }
            } else {
                $products = is_array($payload['products'] ?? null) ? $payload['products'] : [];
                $result = $cabysService->classifyBatch($products, $this->empresaId);
                $processed = (int) ($result['exitosos'] ?? 0);
                $failed = (int) ($result['fallidos'] ?? 0);
            }

            $job->forceFill([
                'status' => AiBatchJob::STATUS_COMPLETED,
                'processed_items' => $processed,
                'failed_items' => $failed,
                'results' => $result,
                'completed_at' => now(),
            ])->save();

            $this->dispatchOptionalCallback($job, $safeHttpClient);
        } catch (Throwable $e) {
            $job->forceFill([
                'status' => AiBatchJob::STATUS_FAILED,
                'error_message' => mb_substr($e->getMessage(), 0, 1000),
                'completed_at' => now(),
            ])->save();

            Log::error('ProcessAiBatchJob falló', [
                'batch_job_id' => $this->batchJobId,
                'empresa_id' => $this->empresaId,
                'type' => $job->type,
                'error' => $e->getMessage(),
            ]);

            $this->dispatchOptionalCallback($job, $safeHttpClient);

            throw $e;
        }
    }

    private function dispatchOptionalCallback(AiBatchJob $job, SafeWebhookHttpClient $safeHttpClient): void
    {
        $webhookUrl = $job->webhook_url;
        if (! is_string($webhookUrl) || trim($webhookUrl) === '') {
            return;
        }

        $body = json_encode([
            'event' => 'ai.batch.' . $job->status,
            'job_uuid' => $job->job_uuid,
            'type' => $job->type,
            'status' => $job->status,
            'total_items' => $job->total_items,
            'processed_items' => $job->processed_items,
            'failed_items' => $job->failed_items,
            'completed_at' => $job->completed_at?->toIso8601String(),
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        if (! is_string($body)) {
            return;
        }

        try {
            $safeHttpClient->postJson($webhookUrl, $body, [
                'X-Senselab-Event' => 'ai.batch.' . $job->status,
                'X-Senselab-Job-Uuid' => $job->job_uuid,
            ]);
        } catch (Throwable $e) {
            Log::warning('Error enviando webhook de finalización ProcessAiBatchJob: ' . $e->getMessage(), [
                'job_uuid' => $job->job_uuid,
            ]);
        }
    }
}
