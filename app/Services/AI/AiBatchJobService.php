<?php

declare(strict_types=1);

namespace App\Services\AI;

use App\Jobs\ProcessAiBatchJob;
use App\Models\AiBatchJob;
use App\Services\Http\SafeWebhookHttpClient;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Servicio de Orquestación de Lotes Asíncronos IA (FASE 71.3 — cola `ai`).
 *
 * Persiste el trabajo en `ai_batch_jobs`, valida SSRF en `webhook_url`,
 * guarda archivos OCR temporalmente en `Storage::disk('private')` y despacha
 * `ProcessAiBatchJob` en la cola dedicada `ai`.
 */
class AiBatchJobService
{
    public function __construct(
        private readonly SafeWebhookHttpClient $safeHttpClient,
    ) {
    }

    /**
     * Encolar un lote de escaneo OCR de facturas.
     *
     * @param  array<int|string, UploadedFile>  $files
     *
     * @throws ValidationException
     */
    public function enqueueOcrBatch(
        int $empresaId,
        ?int $usuarioId,
        array $files,
        ?string $webhookUrl = null,
    ): AiBatchJob {
        $validatedWebhook = $this->validateOptionalWebhook($webhookUrl);
        $jobUuid = Str::uuid()->toString();
        $storedPaths = [];

        foreach (array_values($files) as $idx => $file) {
            $ext = strtolower($file->getClientOriginalExtension() ?: $file->extension() ?: 'bin');
            $filename = sprintf('file_%02d_%s.%s', $idx, Str::random(8), preg_replace('/[^a-z0-9]/', '', $ext) ?: 'bin');
            $relativePath = "ai-batches/{$jobUuid}/{$filename}";
            $content = file_get_contents((string) $file->getRealPath());
            if ($content !== false) {
                Storage::disk('private')->put($relativePath, $content);
                $storedPaths[] = [
                    'path' => $relativePath,
                    'original_name' => $file->getClientOriginalName(),
                ];
            }
        }

        $job = new AiBatchJob();
        $job->fill([
            'usuario_id' => $usuarioId,
            'job_uuid' => $jobUuid,
            'type' => AiBatchJob::TYPE_OCR_BATCH,
            'status' => AiBatchJob::STATUS_QUEUED,
            'total_items' => count($storedPaths),
            'processed_items' => 0,
            'failed_items' => 0,
            'payload' => ['files' => $storedPaths],
            'webhook_url' => $validatedWebhook,
        ]);
        $job->setAttribute('empresa_id', $empresaId);
        $job->save();

        ProcessAiBatchJob::dispatch((int) $job->id, $empresaId)->onQueue('ai');

        return $job;
    }

    /**
     * Encolar un lote de clasificación CABYS.
     *
     * @param  list<array<string, mixed>>  $products
     *
     * @throws ValidationException
     */
    public function enqueueCabysBatch(
        int $empresaId,
        ?int $usuarioId,
        array $products,
        ?string $webhookUrl = null,
    ): AiBatchJob {
        $validatedWebhook = $this->validateOptionalWebhook($webhookUrl);
        $jobUuid = Str::uuid()->toString();

        $job = new AiBatchJob();
        $job->fill([
            'usuario_id' => $usuarioId,
            'job_uuid' => $jobUuid,
            'type' => AiBatchJob::TYPE_CABYS_BATCH,
            'status' => AiBatchJob::STATUS_QUEUED,
            'total_items' => count($products),
            'processed_items' => 0,
            'failed_items' => 0,
            'payload' => ['products' => $products],
            'webhook_url' => $validatedWebhook,
        ]);
        $job->setAttribute('empresa_id', $empresaId);
        $job->save();

        ProcessAiBatchJob::dispatch((int) $job->id, $empresaId)->onQueue('ai');

        return $job;
    }

    /**
     * Consultar el estado de un trabajo por UUID estrictamente aislado por inquilino.
     */
    public function findForTenant(int $empresaId, string $jobUuid): ?AiBatchJob
    {
        return AiBatchJob::withoutGlobalScopes()
            ->where('empresa_id', $empresaId)
            ->where('job_uuid', $jobUuid)
            ->first();
    }

    /**
     * @throws ValidationException
     */
    private function validateOptionalWebhook(?string $webhookUrl): ?string
    {
        if ($webhookUrl === null || trim($webhookUrl) === '') {
            return null;
        }

        $trimmed = trim($webhookUrl);
        $check = $this->safeHttpClient->validateUrl($trimmed);
        if (! $check['valid']) {
            throw ValidationException::withMessages([
                'webhook_url' => [$check['error_message'] ?? 'La URL de webhook fue bloqueada por política SSRF.'],
            ]);
        }

        return $trimmed;
    }
}
