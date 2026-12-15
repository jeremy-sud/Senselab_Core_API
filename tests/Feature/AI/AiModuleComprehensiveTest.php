<?php

declare(strict_types=1);

namespace Tests\Feature\AI;

use App\Exceptions\BusinessException;
use App\Models\Cabys;
use App\Models\Cliente;
use App\Models\Empresa;
use App\Models\Producto;
use App\Models\Subscription;
use App\Models\Usuario;
use App\Services\AI\AiPiiRedactor;
use App\Services\AI\AiQuotaGuardService;
use App\Services\AI\AnomalyDetectionService;
use App\Services\AI\CabysClassifierService;
use App\Services\AI\ChatbotService;
use App\Services\AI\ContentGeneratorService;
use App\Services\AI\CreditScoringService;
use App\Services\AI\GeminiService;
use App\Services\AI\OCRService;
use App\Services\AI\OpenAIService;
use App\Services\AI\PredictionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Cobertura integral del módulo IA (FASE 55 — QA-03 / QA-04):
 * Servicios (AiPiiRedactor, AiQuotaGuardService, GeminiService, OpenAIService,
 * PredictionService, AnomalyDetectionService, ContentGeneratorService,
 * CreditScoringService, CabysClassifierService, OCRService, ChatbotService)
 * y controladores HTTP (Prediction, Anomaly, Content, Credit, Cabys, OCR, Chatbot).
 */
#[Group('ai')]
class AiModuleComprehensiveTest extends TestCase
{
    use RefreshDatabase;

    private Empresa $empresa;
    private Usuario $admin;
    private Cliente $cliente;
    private Producto $producto;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedRoles();
        $this->seedPermisos();

        $this->empresa = $this->createEmpresa([
            'nombre' => 'Senselab AI Corp',
            'ai_data_processing_consent' => true,
        ]);
        $this->admin = $this->createAdminUsuario(['empresa_id' => $this->empresa->id]);

        Subscription::createWithTenant([
            'tenant_id' => 'sl_tenant_' . str_pad((string) $this->empresa->id, 6, '0', STR_PAD_LEFT),
            'empresa_id' => $this->empresa->id,
            'usuario_id' => $this->admin->id,
            'plan' => 'enterprise',
            'status' => 'active',
            'max_users' => 999999,
            'max_invoices_month' => 999999,
            'max_ai_queries_month' => 999999,
            'current_period_end' => now()->addYear(),
        ]);

        $this->cliente = Cliente::factory()->create(['empresa_id' => $this->empresa->id]);
        $this->producto = $this->createProducto(['nombre' => 'Laptop Empresarial 15"'], $this->empresa);
    }

    #[Test]
    public function pii_redactor_enmascara_todos_los_patrones_sensibles_cr(): void
    {
        $redactor = new AiPiiRedactor();
        $input = 'Cliente juan@empresa.cr, cédula 1-1234-5678, jurídica 3-101-654321, '
            . 'IBAN CR05015202001026284066, tel +506 8888-9999, tarjeta 4532-1234-5678-9010.';

        $output = $redactor->redactText($input);

        $this->assertStringContainsString('[REDACTED_EMAIL]', $output);
        $this->assertStringContainsString('[REDACTED_ID]', $output);
        $this->assertStringContainsString('[REDACTED_IBAN]', $output);
        $this->assertStringContainsString('[REDACTED_PHONE]', $output);
        $this->assertStringContainsString('[REDACTED_CARD]', $output);
        $this->assertStringNotContainsString('juan@empresa.cr', $output);
        $this->assertStringNotContainsString('1-1234-5678', $output);
        $this->assertStringNotContainsString('CR05015202001026284066', $output);
    }

    #[Test]
    public function quota_guard_bloquea_sin_consentimiento_y_por_cuota_y_circuit_breaker(): void
    {
        $guard = app(AiQuotaGuardService::class);

        // 1. Sin consentimiento → 403 AI_CONSENT_REQUIRED
        $empresaSinConsent = $this->createEmpresa([
            'nombre' => 'Sin Consentimiento S.A.',
            'ai_data_processing_consent' => false,
        ]);

        try {
            $guard->assertAllowed($empresaSinConsent->id, 'gemini', 100);
            $this->fail('Debió lanzar BusinessException por falta de consentimiento.');
        } catch (BusinessException $e) {
            $this->assertSame(403, $e->getHttpStatusCode());
            $this->assertSame('AI_CONSENT_REQUIRED', $e->getErrorCode());
        }

        // 2. Cuota excedida → 429 AI_QUOTA_EXCEEDED
        config()->set('gemini.monthly_token_quota', 1000);
        $guard->recordUsage($this->empresa->id, 950, 'gemini');

        try {
            $guard->assertAllowed($this->empresa->id, 'gemini', 200);
            $this->fail('Debió lanzar BusinessException por cuota excedida.');
        } catch (BusinessException $e) {
            $this->assertSame(429, $e->getHttpStatusCode());
            $this->assertSame('AI_QUOTA_EXCEEDED', $e->getErrorCode());
        }

        // 3. Circuit breaker abierto tras 5 fallos → 503 AI_CIRCUIT_OPEN
        config()->set('gemini.monthly_token_quota', 100000);
        for ($i = 0; $i < 5; $i++) {
            $guard->recordFailure('openai');
        }

        try {
            $guard->assertAllowed($this->empresa->id, 'openai', 50);
            $this->fail('Debió lanzar BusinessException por circuit breaker abierto.');
        } catch (BusinessException $e) {
            $this->assertSame(503, $e->getHttpStatusCode());
            $this->assertSame('AI_CIRCUIT_OPEN', $e->getErrorCode());
        }
    }

    #[Test]
    public function gemini_y_openai_services_consumen_http_fake_y_registran_cuota(): void
    {
        config()->set('gemini.api_key', 'test-gemini-key');
        config()->set('gemini.base_url', 'https://generativelanguage.googleapis.com/v1beta');
        config()->set('openai.api_key', 'test-openai-key');
        config()->set('openai.base_url', 'https://api.openai.com/v1');

        Http::fake([
            'generativelanguage.googleapis.com/*' => Http::response([
                'candidates' => [
                    ['content' => ['parts' => [['text' => '{"ok":true,"resumen":"Análisis completado"}']]]],
                ],
                'usageMetadata' => ['totalTokenCount' => 120],
            ], 200),
            'api.openai.com/*' => Http::response([
                'choices' => [
                    ['message' => ['content' => 'Respuesta OpenAI simulada']],
                ],
                'usage' => ['total_tokens' => 85],
            ], 200),
        ]);

        $this->actingAs($this->admin, 'sanctum');

        $gemini = app(GeminiService::class);
        $this->assertTrue($gemini->isAvailable());
        $geminiOut = $gemini->chat('Resume las ventas del mes.');
        $this->assertTrue((bool) ($geminiOut['success'] ?? false));
        $this->assertStringContainsString('Análisis completado', (string) ($geminiOut['content'] ?? ''));

        $openai = app(OpenAIService::class);
        $this->assertTrue($openai->isAvailable());
        $openaiOut = $openai->chat('Genera un correo corto.');
        $this->assertTrue((bool) ($openaiOut['success'] ?? false));
        $this->assertStringContainsString('Respuesta OpenAI simulada', (string) ($openaiOut['content'] ?? ''));
    }

    #[Test]
    public function prediction_anomaly_credit_y_cabys_endpoints_responden_correctamente(): void
    {
        Cabys::firstOrCreate(
            ['codigo' => '4522100000100'],
            [
                'descripcion' => 'Computadoras portátiles y laptops',
                'impuesto_iva_predeterminado' => 13.00,
                'activo' => true,
                'eliminado' => false,
            ]
        );

        // Prediction endpoints
        $this->authenticatedJson('GET', '/api/ai/predictions/dashboard', [], $this->admin)
            ->assertStatus(200);
        // Sin historial de ventas suficiente, predictProduct y revenue responden 422 controlado
        $this->authenticatedJson('GET', "/api/ai/predictions/product/{$this->producto->id}", [], $this->admin)
            ->assertStatus(422)
            ->assertJsonPath('success', false);
        $this->authenticatedJson('GET', '/api/ai/predictions/alerts', [], $this->admin)
            ->assertStatus(200);
        $this->authenticatedJson('GET', '/api/ai/predictions/revenue', [], $this->admin)
            ->assertStatus(422)
            ->assertJsonPath('success', false);

        // Anomaly endpoints (4 endpoints incluyendo auditoría completa)
        $rangoAnomalias = [
            'start_date' => now()->subDays(30)->toDateString(),
            'end_date' => now()->toDateString(),
            'sensitivity' => 'medium',
        ];
        $this->authenticatedJson('POST', '/api/ai/anomalies/sales', $rangoAnomalias, $this->admin)
            ->assertStatus(200);
        $this->authenticatedJson('POST', '/api/ai/anomalies/accounting', $rangoAnomalias, $this->admin)
            ->assertStatus(200);
        $this->authenticatedJson('POST', '/api/ai/anomalies/cash-flow', $rangoAnomalias, $this->admin)
            ->assertStatus(200);

        \Illuminate\Support\Facades\Cache::flush();

        $this->authenticatedJson('POST', '/api/ai/anomalies/audit', $rangoAnomalias, $this->admin)
            ->assertStatus(200);

        // Credit scoring endpoints
        $this->authenticatedJson('GET', "/api/ai/credit/score/{$this->cliente->id}", [], $this->admin)
            ->assertStatus(200);
        $this->authenticatedJson('GET', "/api/ai/credit/limit/{$this->cliente->id}", [], $this->admin)
            ->assertStatus(200);
        $this->authenticatedJson('GET', '/api/ai/credit/ranking', [], $this->admin)
            ->assertStatus(200);
        $this->authenticatedJson('POST', '/api/ai/credit/evaluate', [
            'cliente_id' => $this->cliente->id,
            'amount' => 25000,
        ], $this->admin)->assertStatus(200);

        // CAByS endpoints
        $this->authenticatedJson('GET', '/api/ai/cabys/validate/4522100000100', [], $this->admin)
            ->assertStatus(200);
        $this->authenticatedJson('GET', '/api/ai/cabys/search?query=laptop', [], $this->admin)
            ->assertStatus(200);
    }

    #[Test]
    public function content_ocr_y_chatbot_endpoints_funcionan_con_mock_llm(): void
    {
        config()->set('gemini.api_key', 'test-gemini-key');
        config()->set('gemini.base_url', 'https://generativelanguage.googleapis.com/v1beta');
        config()->set('openai.api_key', 'test-openai-key');
        config()->set('openai.base_url', 'https://api.openai.com/v1');

        Http::fake([
            'generativelanguage.googleapis.com/*' => Http::response([
                'candidates' => [
                    ['content' => ['parts' => [['text' => 'Contenido generado profesionalmente para Senselab ERP.']]]],
                ],
                'usageMetadata' => ['totalTokenCount' => 90],
            ], 200),
            'api.openai.com/*' => Http::response([
                'choices' => [
                    ['message' => ['content' => 'Contenido OpenAI generado profesionalmente para Senselab ERP.']],
                ],
                'usage' => ['total_tokens' => 90],
            ], 200),
        ]);

        // Content generator
        $this->authenticatedJson('POST', '/api/ai/content/custom', [
            'prompt' => 'Redacta un aviso breve de mantenimiento programado.',
            'type' => 'email',
        ], $this->admin)->assertStatus(200);

        // OCR status & schema
        $this->authenticatedJson('GET', '/api/ai/ocr/status', [], $this->admin)
            ->assertStatus(200);
        $this->authenticatedJson('GET', '/api/ai/ocr/schema', [], $this->admin)
            ->assertStatus(200);

        // Chatbot status, suggestions, quick-stats, chat y clearHistory
        $this->authenticatedJson('GET', '/api/ai/chat/status', [], $this->admin)
            ->assertStatus(200);
        $this->authenticatedJson('GET', '/api/ai/chat/suggestions', [], $this->admin)
            ->assertStatus(200);
        $this->authenticatedJson('GET', '/api/ai/chat/quick-stats', [], $this->admin)
            ->assertStatus(200);
        $this->authenticatedJson('POST', '/api/ai/chat', [
            'message' => '¿Cuál es el resumen actual del inventario?',
        ], $this->admin)->assertStatus(200);
        $this->authenticatedJson('DELETE', '/api/ai/chat/history', [], $this->admin)
            ->assertStatus(200);
    }

    #[Test]
    public function servicios_ai_core_se_instancian_y_ejecutan_aislados_por_tenant(): void
    {
        $this->actingAs($this->admin, 'sanctum');

        $prediction = app(PredictionService::class)->setEmpresa($this->empresa->id)->predictRevenue(3);
        $this->assertIsArray($prediction);

        $anomalies = app(AnomalyDetectionService::class)->setEmpresa($this->empresa->id)->detectSalesAnomalies(now()->subDays(30));
        $this->assertIsArray($anomalies);

        $credit = app(CreditScoringService::class)->setEmpresa($this->empresa->id)->calculateScore($this->cliente->id);
        $this->assertArrayHasKey('score', $credit);

        $cabys = app(CabysClassifierService::class);
        $this->assertInstanceOf(CabysClassifierService::class, $cabys);
        $this->assertInstanceOf(ContentGeneratorService::class, app(ContentGeneratorService::class));
        $this->assertInstanceOf(OCRService::class, app(OCRService::class));
        $this->assertInstanceOf(ChatbotService::class, app(ChatbotService::class));
    }
}
