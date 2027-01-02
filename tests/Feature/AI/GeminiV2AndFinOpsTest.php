<?php

declare(strict_types=1);

namespace Tests\Feature\AI;

use App\Models\AiUsageLog;
use App\Models\Empresa;
use App\Models\Permiso;
use App\Models\Producto;
use App\Models\Rol;
use App\Models\Subscription;
use App\Models\Usuario;
use App\Services\AI\AiQuotaGuardService;
use App\Services\AI\CabysClassifierService;
use App\Services\AI\ChatbotService;
use App\Services\AI\GeminiService;
use App\Services\AI\OCRService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpClientRequest;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class GeminiV2AndFinOpsTest extends TestCase
{
    use RefreshDatabase;

    private Empresa $empresa;

    private Usuario $admin;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'gemini.api_key' => 'test-gemini-key-v2',
            'gemini.base_url' => 'https://generativelanguage.googleapis.com/v1beta',
            'gemini.enterprise_zero_retention' => true,
            'gemini.semantic_cache.enabled' => true,
            'gemini.monthly_token_quota' => 500000,
        ]);

        $this->empresa = Empresa::factory()->create([
            'activo' => true,
            'ai_data_processing_consent' => true,
        ]);

        $this->admin = $this->createAiUser($this->empresa);
    }

    public function test_gemini_sends_native_system_instruction_response_schema_and_persists_finops_usage(): void
    {
        $capturedPayload = null;

        Http::fake([
            'generativelanguage.googleapis.com/*' => function (HttpClientRequest $request) use (&$capturedPayload) {
                $capturedPayload = $request->data();

                return Http::response([
                    'candidates' => [
                        [
                            'content' => [
                                'parts' => [
                                    ['text' => json_encode(['status' => 'ok', 'score' => 98])],
                                ],
                            ],
                        ],
                    ],
                    'usageMetadata' => [
                        'promptTokenCount' => 1000,
                        'candidatesTokenCount' => 500,
                        'totalTokenCount' => 1500,
                    ],
                ], 200);
            },
        ]);

        $gemini = app(GeminiService::class);
        $response = $gemini->chat(
            'Analiza el estado fiscal',
            ['system_prompt' => 'Eres auditor tributario CR.'],
            [
                'empresa_id' => $this->empresa->id,
                'module' => 'reconciliation',
                'response_schema' => [
                    'type' => 'OBJECT',
                    'properties' => [
                        'status' => ['type' => 'STRING'],
                        'score' => ['type' => 'INTEGER'],
                    ],
                ],
            ]
        );

        $this->assertTrue($response['success']);
        $this->assertIsArray($capturedPayload);
        // Nativo systemInstruction (no turnos artificiales "Entendido")
        $this->assertSame('Eres auditor tributario CR.', $capturedPayload['systemInstruction']['parts'][0]['text'] ?? null);
        $this->assertCount(1, $capturedPayload['contents']);
        // Nativo Structured Output
        $this->assertSame('application/json', $capturedPayload['generationConfig']['responseMimeType'] ?? null);
        $this->assertSame('OBJECT', $capturedPayload['generationConfig']['responseSchema']['type'] ?? null);

        // Costo USD real calculado en bcmath (1000 * 0.15/1M + 500 * 0.60/1M = 0.000450)
        $this->assertSame('0.000450', $response['cost_usd']);

        // Registro durable persistido en ai_usage_logs
        $log = AiUsageLog::withoutGlobalScopes()->where('empresa_id', $this->empresa->id)->first();
        $this->assertNotNull($log);
        $this->assertSame('reconciliation', $log->module);
        $this->assertSame(1500, $log->total_tokens);
        $this->assertSame('0.000450', (string) $log->estimated_cost_usd);
        $this->assertFalse($log->cache_hit);

        // B-08: Si Redis se borra, AiQuotaGuardService reconstruye consumo durable desde ai_usage_logs
        Cache::flush();
        $quotaGuard = app(AiQuotaGuardService::class);
        $this->assertSame(1500, $quotaGuard->getMonthlyTokensUsed((int) $this->empresa->id));

        // Consultar endpoint FinOps
        Sanctum::actingAs($this->admin);
        $finopsRes = $this->getJson('/api/ai/finops/usage');
        $finopsRes->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.total_calls', 1)
            ->assertJsonPath('data.total_tokens', 1500)
            ->assertJsonPath('data.estimated_cost_usd', '0.000450');
    }

    public function test_chatbot_executes_native_gemini_function_calling_loop(): void
    {
        Producto::factory()->create([
            'empresa_id' => $this->empresa->id,
            'nombre' => 'Teclado Mecánico Senselab',
            'activo' => true,
            'eliminado' => false,
        ]);

        $callCount = 0;
        Http::fake([
            'generativelanguage.googleapis.com/*' => function (HttpClientRequest $request) use (&$callCount) {
                $callCount++;
                $data = $request->data();

                if ($callCount === 1) {
                    $this->assertNotEmpty($data['tools'][0]['functionDeclarations'] ?? []);

                    return Http::response([
                        'candidates' => [
                            [
                                'content' => [
                                    'role' => 'model',
                                    'parts' => [
                                        [
                                            'functionCall' => [
                                                'name' => 'search_product',
                                                'args' => ['query' => 'Teclado'],
                                            ],
                                        ],
                                    ],
                                ],
                            ],
                        ],
                        'usageMetadata' => ['promptTokenCount' => 120, 'candidatesTokenCount' => 30, 'totalTokenCount' => 150],
                    ], 200);
                }

                // Segundo turno debe incluir functionResponse con los productos reales del tenant
                $lastTurn = end($data['contents']);
                $fnResp = $lastTurn['parts'][0]['functionResponse'] ?? null;
                $this->assertSame('search_product', $fnResp['name'] ?? null);
                $this->assertNotEmpty($fnResp['response']['result']['productos'] ?? []);

                return Http::response([
                    'candidates' => [
                        [
                            'content' => [
                                'parts' => [
                                    ['text' => 'Encontré el producto Teclado Mecánico Senselab en tu catálogo.'],
                                ],
                            ],
                        ],
                    ],
                    'usageMetadata' => ['promptTokenCount' => 200, 'candidatesTokenCount' => 40, 'totalTokenCount' => 240],
                ], 200);
            },
        ]);

        $chatbot = app(ChatbotService::class)->setEmpresa((int) $this->empresa->id);
        $result = $chatbot->processMessage('¿Tenemos algún teclado en catálogo?');

        $this->assertTrue($result['success']);
        $this->assertSame(2, $callCount);
        $this->assertSame(['search_product'], $result['tools_called']);
        $this->assertStringContainsString('Teclado Mecánico Senselab', (string) $result['message']);
    }

    public function test_gemini_generates_real_text_embedding_004_vectors(): void
    {
        Http::fake([
            'generativelanguage.googleapis.com/*text-embedding-004:embedContent' => Http::response([
                'embedding' => [
                    'values' => [0.123, -0.456, 0.789, 0.012],
                ],
            ], 200),
        ]);

        $gemini = app(GeminiService::class);
        $result = $gemini->embeddings('Factura electrónica servicios profesionales', [
            'empresa_id' => $this->empresa->id,
        ]);

        $this->assertTrue($result['success']);
        $this->assertSame([0.123, -0.456, 0.789, 0.012], $result['embedding']);
        $this->assertSame(4, $result['dimensions']);
        $this->assertSame('text-embedding-004', $result['model']);
    }

    public function test_semantic_sha256_cache_avoids_duplicate_llm_calls_for_ocr_and_cabys(): void
    {
        $httpCalls = 0;
        Http::fake([
            'generativelanguage.googleapis.com/*' => function () use (&$httpCalls) {
                $httpCalls++;

                if ($httpCalls === 1) {
                    return Http::response([
                        'candidates' => [
                            [
                                'content' => [
                                    'parts' => [
                                        ['text' => json_encode([
                                            'codigo_sugerido' => '8314100000000',
                                            'descripcion_cabys' => 'Servicios de diseño y desarrollo de software',
                                            'confianza' => 'alta',
                                            'razonamiento' => 'Servicio TI especializado',
                                            'alternativas' => [],
                                        ])],
                                    ],
                                ],
                            ],
                        ],
                        'usageMetadata' => ['promptTokenCount' => 100, 'candidatesTokenCount' => 50, 'totalTokenCount' => 150],
                    ], 200);
                }

                return Http::response([
                    'candidates' => [
                        [
                            'content' => [
                                'parts' => [
                                    ['text' => json_encode([
                                        'proveedor' => ['nombre' => 'Proveedor CR', 'identificacion' => '3101000001'],
                                        'factura' => ['numero' => '00100001010000000001', 'moneda' => 'CRC'],
                                        'totales' => ['subtotal' => 10000, 'descuento' => 0, 'impuesto' => 1300, 'total' => 11300],
                                        'lineas' => [],
                                        'confianza' => 96,
                                    ])],
                                ],
                            ],
                        ],
                    ],
                    'usageMetadata' => ['promptTokenCount' => 300, 'candidatesTokenCount' => 120, 'totalTokenCount' => 420],
                ], 200);
            },
        ]);

        // 1. CABYS: primera llamada consulta Gemini, segunda exactamente igual sirve desde caché SHA-256
        $cabys = app(CabysClassifierService::class);
        $firstCabys = $cabys->classifyProduct(['descripcion' => 'Desarrollo personalizado de APIs SaaS'], (int) $this->empresa->id);
        $secondCabys = $cabys->classifyProduct(['descripcion' => '  desarrollo personalizado de apis saas  '], (int) $this->empresa->id);

        $this->assertTrue($firstCabys['success']);
        $this->assertFalse((bool) ($firstCabys['cache_hit'] ?? false));
        $this->assertTrue((bool) ($secondCabys['cache_hit'] ?? false));
        $this->assertSame(1, $httpCalls);

        // 2. OCR: primera llamada consulta Gemini Vision, segunda sobre el mismo archivo privado sirve desde caché SHA-256
        $tinyPng = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==', true);
        $relativePath = 'test-ocr/sample_' . uniqid() . '.png';
        Storage::disk('private')->put($relativePath, (string) $tinyPng);

        try {
            $ocr = app(OCRService::class);
            $firstOcr = $ocr->scanInvoice($relativePath, (int) $this->empresa->id);
            $secondOcr = $ocr->scanInvoice($relativePath, (int) $this->empresa->id);
        } finally {
            Storage::disk('private')->delete($relativePath);
        }

        $this->assertTrue($firstOcr['success']);
        $this->assertFalse((bool) ($firstOcr['cache_hit'] ?? false));
        $this->assertTrue((bool) ($secondOcr['cache_hit'] ?? false));
        $this->assertSame(2, $httpCalls);

        // Verificar que los 2 cache hits quedaron registrados en ai_usage_logs con costo 0
        $cacheHits = AiUsageLog::withoutGlobalScopes()
            ->where('empresa_id', $this->empresa->id)
            ->where('cache_hit', true)
            ->count();
        $this->assertSame(2, $cacheHits);
    }

    private function createAiUser(Empresa $empresa): Usuario
    {
        $user = Usuario::factory()->create([
            'empresa_id' => $empresa->id,
            'activo' => true,
            'eliminado' => false,
        ]);

        Subscription::createWithTenant([
            'tenant_id' => 'sl_tenant_' . str_pad((string) $empresa->id, 6, '0', STR_PAD_LEFT),
            'empresa_id' => $empresa->id,
            'usuario_id' => $user->id,
            'plan' => 'enterprise',
            'status' => 'active',
            'max_users' => 999999,
            'max_invoices_month' => 999999,
            'max_ai_queries_month' => 999999,
            'current_period_end' => now()->addYear(),
        ]);

        $rol = Rol::firstOrCreate(
            ['nombre' => 'AI FinOps Tester'],
            ['descripcion' => 'Rol pruebas IA', 'activo' => true, 'eliminado' => false]
        );

        foreach (['ver-ia', 'crear-ia'] as $slug) {
            $perm = Permiso::firstOrCreate(
                ['slug' => $slug],
                ['nombre' => $slug, 'descripcion' => $slug, 'modulo' => 'ia']
            );
            $rol->permisos()->syncWithoutDetaching([$perm->id]);
        }

        $user->roles()->syncWithoutDetaching([$rol->id]);

        return $user;
    }
}
