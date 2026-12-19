<?php

declare(strict_types=1);

namespace App\Services\AI;

use App\Exceptions\AIServiceException;
use App\Exceptions\DomainException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Http\Client\RequestException;

/**
 * Servicio de integración con OpenAI API
 *
 * Proporciona acceso a GPT-4, Vision, y Embeddings para:
 * - OCR de facturas de proveedores
 * - Chatbot asistente ERP
 * - Predicciones de demanda
 * - Generación de contenido
 *
 * Desarrollado por Senselab
 */
class OpenAIService implements AIServiceInterface
{
    protected string $apiKey;
    protected string $baseUrl = 'https://api.openai.com/v1';
    protected ?string $organization = null;
    /** @var array<string, mixed> */
    protected array $config = [];

    /** @var array<string, mixed> */
    protected array $usageStats = [
        'requests' => 0,
        'tokens_used' => 0,
        'estimated_cost' => 0.0,
    ];
    protected AiPiiRedactor $piiRedactor;
    protected AiQuotaGuardService $quotaGuard;

    public function __construct(
        ?AiPiiRedactor $piiRedactor = null,
        ?AiQuotaGuardService $quotaGuard = null
    ) {
        $this->apiKey = (string) (config('openai.api_key') ?? '');
        $this->organization = config('openai.organization');
        $this->config = config('openai') ?? [];
        $this->piiRedactor = $piiRedactor ?? app(AiPiiRedactor::class);
        $this->quotaGuard = $quotaGuard ?? app(AiQuotaGuardService::class);
    }

    /**
     * Verificar si el servicio está configurado
     */
    public function isConfigured(): bool
    {
        return !empty($this->apiKey);
    }

    /**
     * {@inheritdoc}
     */
    public function chat(string $message, array $context = [], array $options = []): array
    {
        $empresaId = isset($options['empresa_id']) ? (int) $options['empresa_id'] : null;
        $maxTokens = (int) ($options['max_tokens'] ?? config('openai.features.chatbot.max_tokens', 2048));
        $this->quotaGuard->assertAllowed($empresaId, 'openai', $maxTokens);

        $model = $options['model'] ?? config('openai.models.chat', 'gpt-4o');
        $temperature = $options['temperature'] ?? config('openai.features.chatbot.temperature', 0.7);
        $redactPii = (bool) ($options['redact_pii'] ?? config('gemini.pii_redaction_enabled', true));

        $messages = [];

        // Aceptar tanto system_prompt (canónico) como system (alias legado)
        $systemPrompt = $context['system_prompt'] ?? $context['system'] ?? null;
        if (is_string($systemPrompt) && $systemPrompt !== '') {
            $messages[] = [
                'role' => 'system',
                'content' => $redactPii ? $this->piiRedactor->redactText($systemPrompt) : $systemPrompt,
            ];
        }

        // Sanitizar historial estrictamente a user/assistant (previene inyección de rol system/tool)
        if (!empty($context['history']) && is_array($context['history'])) {
            foreach ($this->piiRedactor->sanitizeHistory($context['history'], $redactPii) as $msg) {
                $messages[] = $msg;
            }
        }

        // Mensaje actual del usuario
        $messages[] = [
            'role' => 'user',
            'content' => $redactPii ? $this->piiRedactor->redactText($message) : $message,
        ];

        try {
            $response = $this->makeRequest('chat/completions', [
                'model' => $model,
                'messages' => $messages,
                'temperature' => $temperature,
                'max_tokens' => $maxTokens,
            ]);

            $this->trackUsage($response);
            $totalTokens = (int) ($response['usage']['total_tokens'] ?? 1);
            $this->quotaGuard->recordUsage($empresaId, max(1, $totalTokens), 'openai');

            $text = (string) ($response['choices'][0]['message']['content'] ?? '');

            return [
                'success' => true,
                'content' => $text,
                'message' => $text,
                'model' => $model,
                'provider' => 'openai',
                'usage' => $response['usage'] ?? null,
                'finish_reason' => $response['choices'][0]['finish_reason'] ?? null,
            ];
        } catch (DomainException $e) {
            throw $e;
        } catch (\Exception $e) {
            $this->quotaGuard->recordFailure('openai');
            Log::error('OpenAI chat error', [
                'message' => $e->getMessage(),
                'model' => $model,
            ]);

            return [
                'success' => false,
                'error' => config('app.debug') ? $e->getMessage() : 'Error en la comunicación con el servicio de IA',
                'model' => $model,
            ];
        }
    }

    /**
     * {@inheritdoc}
     */
    public function analyzeImage(string $imagePath, string $prompt, array $options = []): array
    {
        $empresaId = isset($options['empresa_id']) ? (int) $options['empresa_id'] : null;
        $this->quotaGuard->assertAllowed($empresaId, 'openai', 2048);

        $model = $options['model'] ?? config('openai.models.vision', 'gpt-4o');
        $detail = $options['detail'] ?? config('openai.features.ocr.detail', 'high');
        $redactPii = (bool) ($options['redact_pii'] ?? config('gemini.pii_redaction_enabled', true));

        // Preparar contenido de imagen
        $imageContent = $this->prepareImageContent($imagePath, $detail);

        if (!$imageContent) {
            return [
                'success' => false,
                'error' => 'No se pudo procesar la imagen',
            ];
        }

        $messages = [
            [
                'role' => 'user',
                'content' => [
                    [
                        'type' => 'text',
                        'text' => $redactPii ? $this->piiRedactor->redactText($prompt) : $prompt,
                    ],
                    $imageContent,
                ],
            ],
        ];

        try {
            $response = $this->makeRequest('chat/completions', [
                'model' => $model,
                'messages' => $messages,
                'max_tokens' => $options['max_tokens'] ?? 4096,
            ]);

            $this->trackUsage($response);
            $totalTokens = (int) ($response['usage']['total_tokens'] ?? 1000);
            $this->quotaGuard->recordUsage($empresaId, max(1, $totalTokens), 'openai');

            $text = (string) ($response['choices'][0]['message']['content'] ?? '');

            return [
                'success' => true,
                'content' => $text,
                'message' => $text,
                'model' => $model,
                'provider' => 'openai',
                'usage' => $response['usage'] ?? null,
            ];
        } catch (DomainException $e) {
            throw $e;
        } catch (\Exception $e) {
            $this->quotaGuard->recordFailure('openai');
            Log::error('OpenAI vision error', [
                'message' => $e->getMessage(),
                'image' => $imagePath,
            ]);

            return [
                'success' => false,
                'error' => config('app.debug') ? $e->getMessage() : 'Error analizando imagen',
            ];
        }
    }

    /**
     * {@inheritdoc}
     */
    public function embeddings(string|array $text, array $options = []): array
    {
        $model = $options['model'] ?? config('openai.models.embeddings', 'text-embedding-3-small');
        $input = is_array($text) ? $text : [$text];

        try {
            $response = $this->makeRequest('embeddings', [
                'model' => $model,
                'input' => $input,
            ]);

            $this->trackUsage($response);

            $embeddings = array_map(
                fn ($item) => $item['embedding'],
                $response['data'] ?? []
            );

            return [
                'success' => true,
                'embeddings' => is_array($text) ? $embeddings : ($embeddings[0] ?? []),
                'model' => $model,
                'usage' => $response['usage'] ?? null,
            ];
        } catch (\Exception $e) {
            Log::error('OpenAI embeddings error', [
                'message' => $e->getMessage(),
            ]);

            return [
                'success' => false,
                'error' => config('app.debug') ? $e->getMessage() : 'Error generando embeddings',
            ];
        }
    }

    /**
     * {@inheritdoc}
     */
    public function isAvailable(): bool
    {
        if (empty($this->apiKey)) {
            return false;
        }

        // Verificar en cache si ya validamos recientemente
        $cacheKey = 'openai_available';
        if (Cache::has($cacheKey)) {
            return Cache::get($cacheKey);
        }

        try {
            $response = Http::withToken($this->apiKey)
                ->timeout(10)
                ->get($this->baseUrl . '/models');

            $available = $response->successful();
            Cache::put($cacheKey, $available, now()->addMinutes(5));

            return $available;
        } catch (\Exception $e) {
            Cache::put($cacheKey, false, now()->addMinute());
            return false;
        }
    }

    /**
     * {@inheritdoc}
     */
    public function getUsageStats(): array
    {
        return $this->usageStats;
    }

    /**
     * Realizar request a OpenAI API
     *
     * @param string $endpoint
     * @param array<string, mixed> $data
     * @return array<string, mixed>
     */
    protected function makeRequest(string $endpoint, array $data): array
    {
        $timeout = config('openai.request.timeout', 60);
        $maxRetries = config('openai.request.max_retries', 3);
        $retryDelay = config('openai.request.retry_delay', 1);

        $headers = [
            'Content-Type' => 'application/json',
        ];

        if ($this->organization) {
            $headers['OpenAI-Organization'] = $this->organization;
        }

        $attempt = 0;
        $lastException = null;

        while ($attempt < $maxRetries) {
            try {
                $response = Http::withToken($this->apiKey)
                    ->withHeaders($headers)
                    ->timeout($timeout)
                    ->post($this->baseUrl . '/' . $endpoint, $data);

                if ($response->successful()) {
                    $this->usageStats['requests']++;

                    if (config('openai.logging.enabled')) {
                        Log::channel(config('openai.logging.channel', 'stack'))->info('OpenAI request', [
                            'endpoint' => $endpoint,
                            'model' => $data['model'] ?? 'unknown',
                            'status' => $response->status(),
                        ]);
                    }

                    return $response->json();
                }

                // Error de rate limit - esperar y reintentar
                if ($response->status() === 429) {
                    $attempt++;
                    sleep($retryDelay * $attempt);
                    continue;
                }

                throw AIServiceException::apiError('OpenAI', $response->json()['error']['message'] ?? $response->body());
            } catch (RequestException $e) {
                $lastException = $e;
                $attempt++;
                sleep($retryDelay * $attempt);
            }
        }

        throw $lastException ?? AIServiceException::apiError('OpenAI', 'Max retries exceeded');
    }

    /**
     * Preparar contenido de imagen para Vision API de forma segura (sin SSRF ni LFI).
     *
     * Acepta únicamente data-URI base64 validada o rutas relativas confinadas dentro
     * de `Storage::disk('private')` sin traversal (`..`).
     *
     * @param string $imagePath
     * @param string $detail
     * @return array<string, mixed>|null
     * @throws \InvalidArgumentException
     */
    protected function prepareImageContent(string $imagePath, string $detail = 'auto'): ?array
    {
        $trimmed = trim($imagePath);

        // 1. Si ya es data-URI base64 de un MIME permitido
        if (preg_match('/^data:(image\/(?:jpeg|jpg|png|webp|gif)|application\/pdf);base64,([A-Za-z0-9+\/=\r\n]+)$/', $trimmed) === 1) {
            return [
                'type' => 'image_url',
                'image_url' => [
                    'url' => $trimmed,
                    'detail' => $detail,
                ],
            ];
        }

        // 2. Bloquear URLs remotas (SSRF), rutas absolutas y path traversal (LFI)
        if (
            $trimmed === ''
            || str_contains($trimmed, "\0")
            || str_contains($trimmed, '://')
            || filter_var($trimmed, FILTER_VALIDATE_URL) !== false
            || str_starts_with($trimmed, '/')
            || str_starts_with($trimmed, '\\')
            || preg_match('/^[a-zA-Z]:/', $trimmed) === 1
            || str_contains($trimmed, '..')
            || str_contains($trimmed, '\\')
        ) {
            throw new \InvalidArgumentException(
                'Origen de imagen no permitido: se prohíben URLs remotas, rutas absolutas y secuencias de traversal.'
            );
        }

        // 3. Confinar estrictamente la lectura dentro de Storage::disk('private')
        $disk = Storage::disk('private');
        $privateRoot = realpath($disk->path(''));

        if ($privateRoot === false || ! $disk->exists($trimmed)) {
            throw new \InvalidArgumentException('El archivo de imagen no existe en el almacenamiento privado.');
        }

        $resolvedPath = realpath($disk->path($trimmed));
        $normalizedRoot = rtrim($privateRoot, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR;

        if ($resolvedPath === false || ! str_starts_with($resolvedPath, $normalizedRoot) || ! is_file($resolvedPath)) {
            throw new \InvalidArgumentException('Acceso denegado fuera del almacenamiento privado.');
        }

        $mimeType = mime_content_type($resolvedPath) ?: '';
        $allowedMimes = ['image/jpeg', 'image/png', 'image/webp', 'image/gif', 'application/pdf'];
        if (! in_array($mimeType, $allowedMimes, true)) {
            throw new \InvalidArgumentException("Tipo MIME no permitido para Vision API: {$mimeType}.");
        }

        $contents = file_get_contents($resolvedPath);
        if ($contents === false) {
            return null;
        }

        $base64 = base64_encode($contents);

        return [
            'type' => 'image_url',
            'image_url' => [
                'url' => "data:{$mimeType};base64,{$base64}",
                'detail' => $detail,
            ],
        ];
    }

    /**
     * Trackear uso para estadísticas
     *
     * @param array<string, mixed> $response
     */
    protected function trackUsage(array $response): void
    {
        if (isset($response['usage'])) {
            $usage = $response['usage'];
            $model = $response['model'] ?? 'gpt-4o';

            $this->usageStats['tokens_used'] += ($usage['total_tokens'] ?? 0);

            // Calcular costo estimado
            $costs = config('openai.costs.' . $model, [
                'input' => 0.005,
                'output' => 0.015,
            ]);

            $inputCost = (($usage['prompt_tokens'] ?? 0) / 1000) * ($costs['input'] ?? 0);
            $outputCost = (($usage['completion_tokens'] ?? 0) / 1000) * ($costs['output'] ?? 0);

            $this->usageStats['estimated_cost'] += ($inputCost + $outputCost);
        }
    }

    /**
     * Generar JSON estructurado a partir de texto
     *
     * @param string $text
     * @param array<string, mixed> $schema
     * @param array<string, mixed> $options
     * @return array<string, mixed>
     */
    public function parseToJson(string $text, array $schema, array $options = []): array
    {
        $model = $options['model'] ?? config('openai.models.mini', 'gpt-4o-mini');

        $systemPrompt = "Eres un asistente que extrae información estructurada.
        Responde ÚNICAMENTE con JSON válido siguiendo exactamente este schema:
        " . json_encode($schema, JSON_PRETTY_PRINT);

        return $this->chat($text, ['system' => $systemPrompt], [
            'model' => $model,
            'temperature' => 0.1, // Más determinístico
        ]);
    }

    /**
     * Clasificar texto en categorías predefinidas
     *
     * @param string $text
     * @param array<int, string> $categories
     * @param array<string, mixed> $options
     * @return array<string, mixed>
     */
    public function classify(string $text, array $categories, array $options = []): array
    {
        $model = $options['model'] ?? config('openai.models.mini', 'gpt-4o-mini');

        $prompt = "Clasifica el siguiente texto en una de estas categorías: " .
            implode(', ', $categories) . "\n\nTexto: " . $text .
            "\n\nResponde ÚNICAMENTE con el nombre de la categoría.";

        $result = $this->chat($prompt, [], [
            'model' => $model,
            'temperature' => 0,
            'max_tokens' => 50,
        ]);

        if ($result['success']) {
            $category = trim($result['message']);
            return [
                'success' => true,
                'category' => $category,
                'confidence' => in_array($category, $categories) ? 1.0 : 0.5,
            ];
        }

        return $result;
    }
}
