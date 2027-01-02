<?php

declare(strict_types=1);

namespace App\Services\AI;

use App\Exceptions\DomainException;
use App\Support\AI\GeminiMediaLoader;
use App\Support\AI\GeminiPayloadBuilder;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Servicio de integración nativa con Google Gemini API v2 (FASE 71.1).
 *
 * Soporta de forma nativa:
 * - `systemInstruction` oficial (sin inyección artificial en turnos user/model)
 * - Structured Outputs (`responseMimeType: application/json` + `responseSchema`)
 * - Function Calling nativo (`tools[].functionDeclarations` + ciclo `functionCall`/`functionResponse`)
 * - Embeddings reales (`text-embedding-004` vía `:embedContent` / `:batchEmbedContents`)
 * - FinOps durable (`ai_usage_logs`), costo USD `bcmath` y cuotas atómicas (`B-08`)
 */
class GeminiService implements AIServiceInterface
{
    protected string $apiKey;

    protected string $baseUrl;

    /**
     * @var array<string, mixed>
     */
    protected array $config = [];

    protected AiPiiRedactor $piiRedactor;

    protected AiQuotaGuardService $quotaGuard;

    protected AiFinOpsService $finOps;

    public function __construct(
        ?AiPiiRedactor $piiRedactor = null,
        ?AiQuotaGuardService $quotaGuard = null,
        ?AiFinOpsService $finOps = null,
    ) {
        $this->apiKey = (string) config('gemini.api_key', '');
        $this->baseUrl = (string) config('gemini.base_url', 'https://generativelanguage.googleapis.com/v1beta');
        $this->config = config('gemini') ?? [];
        $this->piiRedactor = $piiRedactor ?? app(AiPiiRedactor::class);
        $this->quotaGuard = $quotaGuard ?? app(AiQuotaGuardService::class);
        $this->finOps = $finOps ?? app(AiFinOpsService::class);
    }

    public function isConfigured(): bool
    {
        return ! empty($this->apiKey);
    }

    /**
     * {@inheritdoc}
     */
    public function chat(string $message, array $context = [], array $options = []): array
    {
        $empresaId = isset($options['empresa_id']) ? (int) $options['empresa_id'] : null;
        $module = (string) ($options['module'] ?? 'chatbot');
        $this->quotaGuard->assertAllowed(
            $empresaId,
            'gemini',
            (int) ($options['max_tokens'] ?? config('gemini.generation.max_output_tokens', 2048))
        );

        if (! $this->isConfigured()) {
            return [
                'success' => false,
                'error' => 'Gemini API key no configurada.',
            ];
        }

        $model = (string) ($options['model'] ?? config('gemini.chatbot.model', 'gemini-2.5-flash'));
        $redactPii = (bool) ($options['redact_pii'] ?? config('gemini.pii_redaction_enabled', true));
        $startedAt = microtime(true);

        try {
            $payload = $this->buildGeneratePayload($message, $context, $options, $redactPii);
            $response = $this->makeRequest($model, $payload);

            if (! $response->successful()) {
                $this->quotaGuard->recordFailure('gemini');

                return $this->handleError($response);
            }

            $data = $response->json();
            $text = $this->extractCandidateText($data);
            $usage = $this->extractUsageMetadata($data);
            $latencyMs = (int) round((microtime(true) - $startedAt) * 1000);
            $costUsd = $this->finOps->estimateCostUsd($model, $usage['prompt_tokens'], $usage['completion_tokens']);

            $this->quotaGuard->recordUsage($empresaId, max(1, $usage['total_tokens']), 'gemini', [
                'module' => $module,
                'model' => $model,
                'prompt_tokens' => $usage['prompt_tokens'],
                'completion_tokens' => $usage['completion_tokens'],
                'latency_ms' => $latencyMs,
            ]);

            return [
                'success' => true,
                'content' => $text,
                'message' => $text,
                'model' => $model,
                'provider' => 'gemini',
                'usage' => $usage,
                'cost' => (float) $costUsd,
                'cost_usd' => $costUsd,
                'latency_ms' => $latencyMs,
            ];
        } catch (DomainException $e) {
            throw $e;
        } catch (\Exception $e) {
            $this->quotaGuard->recordFailure('gemini');
            Log::error('Gemini chat error', ['error' => $e->getMessage()]);

            return [
                'success' => false,
                'error' => config('app.debug') ? 'Error en la comunicación con Gemini: ' . $e->getMessage() : 'Error en la comunicación con el servicio de IA',
            ];
        }
    }

    /**
     * Ejecutar conversación con Function Calling nativo de Gemini (`tools[].functionDeclarations`).
     *
     * @param  list<array<string, mixed>>  $toolDeclarations
     * @param  callable(string, array<string, mixed>): array<string, mixed>  $toolExecutor
     * @param  array<string, mixed>  $context
     * @param  array<string, mixed>  $options
     * @return array<string, mixed>
     */
    public function chatWithTools(
        string $message,
        array $toolDeclarations,
        callable $toolExecutor,
        array $context = [],
        array $options = [],
    ): array {
        $empresaId = isset($options['empresa_id']) ? (int) $options['empresa_id'] : null;
        $module = (string) ($options['module'] ?? 'chatbot');
        $this->quotaGuard->assertAllowed(
            $empresaId,
            'gemini',
            (int) ($options['max_tokens'] ?? config('gemini.generation.max_output_tokens', 2048))
        );

        if (! $this->isConfigured()) {
            return [
                'success' => false,
                'error' => 'Gemini API key no configurada.',
            ];
        }

        $model = (string) ($options['model'] ?? config('gemini.chatbot.model', 'gemini-2.5-flash'));
        $redactPii = (bool) ($options['redact_pii'] ?? config('gemini.pii_redaction_enabled', true));
        $maxRounds = max(1, min(5, (int) ($options['max_tool_rounds'] ?? 3)));
        $startedAt = microtime(true);

        try {
            $payload = $this->buildGeneratePayload($message, $context, $options, $redactPii);
            if ($toolDeclarations !== []) {
                $payload['tools'] = [
                    ['functionDeclarations' => $toolDeclarations],
                ];
            }

            $toolsCalled = [];
            $totalPromptTokens = 0;
            $totalCompletionTokens = 0;
            $finalText = '';

            for ($round = 0; $round < $maxRounds; $round++) {
                $response = $this->makeRequest($model, $payload);
                if (! $response->successful()) {
                    $this->quotaGuard->recordFailure('gemini');

                    return $this->handleError($response);
                }

                $data = $response->json();
                $usage = $this->extractUsageMetadata($data);
                $totalPromptTokens += $usage['prompt_tokens'];
                $totalCompletionTokens += $usage['completion_tokens'];

                $parts = $data['candidates'][0]['content']['parts'] ?? [];
                $functionCalls = [];
                if (is_array($parts)) {
                    foreach ($parts as $part) {
                        if (is_array($part) && isset($part['functionCall']) && is_array($part['functionCall'])) {
                            $functionCalls[] = $part['functionCall'];
                        }
                    }
                }

                if ($functionCalls === []) {
                    $finalText = $this->extractCandidateText($data);
                    break;
                }

                // Agregar turno del modelo con los functionCall
                $payload['contents'][] = [
                    'role' => 'model',
                    'parts' => $parts,
                ];

                $responseParts = [];
                foreach ($functionCalls as $call) {
                    $fnName = (string) ($call['name'] ?? '');
                    $fnArgs = is_array($call['args'] ?? null) ? $call['args'] : [];
                    $toolsCalled[] = $fnName;
                    $toolOutput = $toolExecutor($fnName, $fnArgs);
                    $responseParts[] = [
                        'functionResponse' => [
                            'name' => $fnName,
                            'response' => ['result' => $toolOutput],
                        ],
                    ];
                }

                $payload['contents'][] = [
                    'role' => 'user',
                    'parts' => $responseParts,
                ];
            }

            $totalTokens = max(1, $totalPromptTokens + $totalCompletionTokens);
            $latencyMs = (int) round((microtime(true) - $startedAt) * 1000);
            $costUsd = $this->finOps->estimateCostUsd($model, $totalPromptTokens, $totalCompletionTokens);

            $this->quotaGuard->recordUsage($empresaId, $totalTokens, 'gemini', [
                'module' => $module,
                'model' => $model,
                'prompt_tokens' => $totalPromptTokens,
                'completion_tokens' => $totalCompletionTokens,
                'latency_ms' => $latencyMs,
                'metadata' => ['tools_called' => $toolsCalled],
            ]);

            return [
                'success' => true,
                'content' => $finalText,
                'message' => $finalText,
                'model' => $model,
                'provider' => 'gemini',
                'tools_called' => $toolsCalled,
                'usage' => [
                    'prompt_tokens' => $totalPromptTokens,
                    'completion_tokens' => $totalCompletionTokens,
                    'total_tokens' => $totalPromptTokens + $totalCompletionTokens,
                ],
                'cost' => (float) $costUsd,
                'cost_usd' => $costUsd,
                'latency_ms' => $latencyMs,
            ];
        } catch (DomainException $e) {
            throw $e;
        } catch (\Exception $e) {
            $this->quotaGuard->recordFailure('gemini');
            Log::error('Gemini chatWithTools error', ['error' => $e->getMessage()]);

            return [
                'success' => false,
                'error' => config('app.debug') ? 'Error en la comunicación con Gemini: ' . $e->getMessage() : 'Error en la comunicación con el servicio de IA',
            ];
        }
    }

    /**
     * {@inheritdoc}
     * Analizar imagen usando Gemini Vision con soporte nativo para `responseSchema`.
     */
    public function analyzeImage(string $imagePath, string $prompt, array $options = []): array
    {
        $empresaId = isset($options['empresa_id']) ? (int) $options['empresa_id'] : null;
        $module = (string) ($options['module'] ?? 'ocr');
        $this->quotaGuard->assertAllowed($empresaId, 'gemini', 2048);

        if (! $this->isConfigured()) {
            return [
                'success' => false,
                'error' => 'Gemini API key no configurada',
            ];
        }

        $model = (string) ($options['model'] ?? config('gemini.ocr.model', 'gemini-2.5-flash'));

        // Validar y leer imagen confinada antes de invocar la API (propaga InvalidArgumentException en SSRF/LFI)
        $imageData = $this->prepareImageData($imagePath);
        if (! $imageData) {
            return [
                'success' => false,
                'error' => 'No se pudo leer la imagen',
            ];
        }

        $startedAt = microtime(true);

        try {
            $redactPii = (bool) ($options['redact_pii'] ?? config('gemini.pii_redaction_enabled', true));
            $safePrompt = $redactPii ? $this->piiRedactor->redactText($prompt) : $prompt;

            $generationConfig = [
                'temperature' => $options['temperature'] ?? 0.2,
                'maxOutputTokens' => (int) ($options['max_tokens'] ?? 4096),
            ];
            if (isset($options['response_schema']) && is_array($options['response_schema'])) {
                $generationConfig['responseMimeType'] = 'application/json';
                $generationConfig['responseSchema'] = $options['response_schema'];
            } elseif (isset($options['response_mime_type']) && is_string($options['response_mime_type'])) {
                $generationConfig['responseMimeType'] = $options['response_mime_type'];
            }

            $response = $this->makeRequest($model, [
                'contents' => [
                    [
                        'parts' => [
                            ['text' => $safePrompt],
                            [
                                'inlineData' => [
                                    'mimeType' => $imageData['mime_type'],
                                    'data' => $imageData['base64'],
                                ],
                            ],
                        ],
                    ],
                ],
                'generationConfig' => $generationConfig,
            ]);

            if (! $response->successful()) {
                $this->quotaGuard->recordFailure('gemini');

                return $this->handleError($response);
            }

            $data = $response->json();
            $text = $this->extractCandidateText($data);
            $usage = $this->extractUsageMetadata($data);
            $totalTokens = max(1, $usage['total_tokens'] > 0 ? $usage['total_tokens'] : 1000);
            $latencyMs = (int) round((microtime(true) - $startedAt) * 1000);
            $costUsd = $this->finOps->estimateCostUsd($model, $usage['prompt_tokens'] > 0 ? $usage['prompt_tokens'] : $totalTokens, $usage['completion_tokens']);

            $this->quotaGuard->recordUsage($empresaId, $totalTokens, 'gemini', [
                'module' => $module,
                'model' => $model,
                'prompt_tokens' => $usage['prompt_tokens'] > 0 ? $usage['prompt_tokens'] : $totalTokens,
                'completion_tokens' => $usage['completion_tokens'],
                'latency_ms' => $latencyMs,
            ]);

            return [
                'success' => true,
                'content' => $text,
                'message' => $text,
                'model' => $model,
                'provider' => 'gemini',
                'usage' => $usage,
                'cost' => (float) $costUsd,
                'cost_usd' => $costUsd,
                'latency_ms' => $latencyMs,
            ];
        } catch (DomainException $e) {
            throw $e;
        } catch (\Exception $e) {
            $this->quotaGuard->recordFailure('gemini');
            Log::error('Gemini vision error', ['error' => $e->getMessage()]);

            return [
                'success' => false,
                'error' => config('app.debug') ? 'Error analizando imagen: ' . $e->getMessage() : 'Error analizando imagen',
            ];
        }
    }

    /**
     * Generar embedding semántico real con `text-embedding-004` (`:embedContent`).
     *
     * @param  array<string, mixed>  $options
     * @return array<string, mixed>
     */
    public function generateEmbedding(string $text, array $options = []): array
    {
        $empresaId = isset($options['empresa_id']) ? (int) $options['empresa_id'] : null;
        $this->quotaGuard->assertAllowed($empresaId, 'gemini', 256);

        if (! $this->isConfigured()) {
            return [
                'success' => false,
                'embedding' => [],
                'error' => 'Gemini API key no configurada.',
            ];
        }

        $model = (string) ($options['model'] ?? config('gemini.models.embedding', 'text-embedding-004'));
        $redactPii = (bool) ($options['redact_pii'] ?? config('gemini.pii_redaction_enabled', true));
        $safeText = $redactPii ? $this->piiRedactor->redactText($text) : $text;
        $startedAt = microtime(true);

        try {
            $payload = [
                'model' => "models/{$model}",
                'content' => [
                    'parts' => [['text' => $safeText]],
                ],
            ];
            if (isset($options['task_type']) && is_string($options['task_type'])) {
                $payload['taskType'] = $options['task_type'];
            }

            $response = Http::timeout(30)
                ->withHeaders(['x-goog-api-key' => $this->apiKey])
                ->retry(2, 500)
                ->post("{$this->baseUrl}/models/{$model}:embedContent", $payload);

            if (! $response->successful()) {
                $this->quotaGuard->recordFailure('gemini');

                return $this->handleError($response);
            }

            $data = $response->json();
            $values = $data['embedding']['values'] ?? [];
            $estimatedTokens = max(1, (int) ceil(mb_strlen($safeText) / 4));
            $latencyMs = (int) round((microtime(true) - $startedAt) * 1000);
            $costUsd = $this->finOps->estimateCostUsd($model, $estimatedTokens, 0);

            $this->quotaGuard->recordUsage($empresaId, $estimatedTokens, 'gemini', [
                'module' => (string) ($options['module'] ?? 'embeddings'),
                'model' => $model,
                'prompt_tokens' => $estimatedTokens,
                'completion_tokens' => 0,
                'latency_ms' => $latencyMs,
            ]);

            return [
                'success' => true,
                'embedding' => is_array($values) ? $values : [],
                'dimensions' => is_array($values) ? count($values) : 0,
                'model' => $model,
                'provider' => 'gemini',
                'cost' => (float) $costUsd,
                'cost_usd' => $costUsd,
            ];
        } catch (DomainException $e) {
            throw $e;
        } catch (\Exception $e) {
            $this->quotaGuard->recordFailure('gemini');
            Log::error('Gemini embedding error', ['error' => $e->getMessage()]);

            return [
                'success' => false,
                'embedding' => [],
                'error' => config('app.debug') ? 'Error generando embedding: ' . $e->getMessage() : 'Error generando embedding',
            ];
        }
    }

    /**
     * Extraer datos estructurados usando `responseSchema` nativo cuando se provee esquema estructurado.
     *
     * @param  string|array<string, mixed>  $schema
     * @param  array<string, mixed>  $options
     * @return array<string, mixed>
     */
    public function extractData(string $content, string|array $schema, array $options = []): array
    {
        $schemaText = is_array($schema)
            ? (string) json_encode($schema, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)
            : $schema;

        $prompt = <<<PROMPT
Extrae la información del siguiente contenido y devuélvela estrictamente en formato JSON válido.

Esquema esperado:
{$schemaText}

Contenido a analizar:
{$content}
PROMPT;

        $chatOptions = array_merge([
            'temperature' => 0.1,
            'max_tokens' => 4096,
            'response_mime_type' => 'application/json',
            'module' => 'extract_data',
        ], $options);

        if (is_array($schema)) {
            $chatOptions['response_schema'] = $schema;
        }

        $response = $this->chat($prompt, [], $chatOptions);

        if (! $response['success']) {
            return $response;
        }

        $jsonText = (string) $response['content'];
        $jsonText = (string) preg_replace('/^```json\s*/i', '', $jsonText);
        $jsonText = (string) preg_replace('/\s*```$/i', '', $jsonText);
        $parsed = json_decode(trim($jsonText), true);

        if (json_last_error() !== JSON_ERROR_NONE) {
            return [
                'success' => false,
                'error' => 'No se pudo parsear la respuesta como JSON',
                'raw_response' => $response['content'],
            ];
        }

        return [
            'success' => true,
            'data' => $parsed,
            'model' => $response['model'],
            'cost' => $response['cost'] ?? 0.00,
            'cost_usd' => $response['cost_usd'] ?? '0.000000',
        ];
    }

    public function estimateCost(string $model, int $tokens): float
    {
        return (float) $this->finOps->estimateCostUsd($model, $tokens, 0);
    }

    public function isAvailable(): bool
    {
        if (! $this->isConfigured()) {
            return false;
        }

        try {
            $response = Http::timeout(5)
                ->withHeaders(['x-goog-api-key' => $this->apiKey])
                ->get("{$this->baseUrl}/models");

            return $response->successful();
        } catch (\Exception $e) {
            return false;
        }
    }

    /**
     * @return array<int, mixed>
     */
    public function listModels(): array
    {
        if (! $this->isConfigured()) {
            return [];
        }

        try {
            $response = Http::timeout(10)
                ->withHeaders(['x-goog-api-key' => $this->apiKey])
                ->get("{$this->baseUrl}/models");

            if ($response->successful()) {
                $models = $response->json()['models'] ?? [];

                return array_map(fn ($m) => [
                    'name' => $m['name'] ?? '',
                    'displayName' => $m['displayName'] ?? '',
                    'description' => $m['description'] ?? '',
                    'inputTokenLimit' => $m['inputTokenLimit'] ?? 0,
                    'outputTokenLimit' => $m['outputTokenLimit'] ?? 0,
                ], $models);
            }

            return [];
        } catch (\Exception $e) {
            Log::error('Error listing Gemini models', ['error' => $e->getMessage()]);

            return [];
        }
    }

    /**
     * {@inheritdoc}
     */
    public function embeddings(string|array $text, array $options = []): array
    {
        if (is_array($text)) {
            $results = [];
            foreach ($text as $t) {
                $results[] = $this->generateEmbedding($t, $options);
            }

            return [
                'success' => ! in_array(false, array_column($results, 'success'), true),
                'embeddings' => $results,
                'model' => (string) ($options['model'] ?? config('gemini.models.embedding', 'text-embedding-004')),
                'provider' => 'gemini',
            ];
        }

        return $this->generateEmbedding($text, $options);
    }

    /**
     * {@inheritdoc}
     */
    public function getUsageStats(): array
    {
        return [
            'requests_per_minute' => 10,
            'requests_per_day' => 500,
            'tokens_per_minute' => 250000,
            'model' => $this->config['models']['chat'] ?? 'gemini-2.5-flash',
            'embedding_model' => $this->config['models']['embedding'] ?? 'text-embedding-004',
            'tier' => (bool) config('gemini.enterprise_zero_retention', false) ? 'enterprise' : 'standard',
            'documentation' => 'https://ai.google.dev/pricing',
        ];
    }

    // ========== MÉTODOS PROTEGIDOS ==========

    /**
     * @param  array<string, mixed>  $context
     * @param  array<string, mixed>  $options
     * @return array<string, mixed>
     */
    protected function buildGeneratePayload(string $message, array $context, array $options, bool $redactPii): array
    {
        return GeminiPayloadBuilder::buildGeneratePayload($message, $context, $options, $redactPii, $this->piiRedactor);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    protected function extractCandidateText(array $data): string
    {
        return GeminiPayloadBuilder::extractCandidateText($data);
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{prompt_tokens: int, completion_tokens: int, total_tokens: int}
     */
    protected function extractUsageMetadata(array $data): array
    {
        return GeminiPayloadBuilder::extractUsageMetadata($data);
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    protected function makeRequest(string $model, array $payload): \Illuminate\Http\Client\Response
    {
        $url = "{$this->baseUrl}/models/{$model}:generateContent";

        return Http::timeout(60)
            ->withHeaders(['x-goog-api-key' => $this->apiKey])
            ->retry(2, 1000)
            ->post($url, $payload);
    }

    /**
     * @return array<string, mixed>|null
     *
     * @throws \InvalidArgumentException
     */
    protected function prepareImageData(string $imagePath): ?array
    {
        return GeminiMediaLoader::prepareImageData($imagePath);
    }

    /**
     * @return array<string, mixed>|null
     */
    protected function convertPdfToImage(string $pdfPath): ?array
    {
        return GeminiMediaLoader::convertPdfToImage($pdfPath);
    }

    /**
     * @return array<string, mixed>
     */
    protected function handleError(\Illuminate\Http\Client\Response $response): array
    {
        $body = $response->json();
        $errorMessage = $body['error']['message'] ?? $response->body();
        $errorCode = $body['error']['code'] ?? $response->status();

        $friendlyMessages = [
            400 => 'Solicitud inválida. Verifica los parámetros.',
            401 => 'API key inválida. Verifica tu GEMINI_API_KEY.',
            403 => 'Acceso denegado. La API key no tiene permisos.',
            429 => 'Límite de rate excedido. Espera un momento e intenta de nuevo.',
            500 => 'Error interno de Gemini. Intenta más tarde.',
            503 => 'Servicio no disponible temporalmente.',
        ];

        $message = $friendlyMessages[$errorCode] ?? $errorMessage;

        Log::warning('Gemini API error', [
            'code' => $errorCode,
            'message' => $errorMessage,
        ]);

        return [
            'success' => false,
            'error' => $message,
            'error_code' => $errorCode,
        ];
    }
}
