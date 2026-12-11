<?php

declare(strict_types=1);

namespace Tests\Feature\Security;

use App\Exceptions\MultiTenancyException;
use App\Jobs\DeliverWebhookJob;
use App\Models\Almacen;
use App\Models\Cliente;
use App\Models\CuentaBancaria;
use App\Models\Empresa;
use App\Models\Producto;
use App\Models\Webhook;
use App\Models\WebhookLog;
use App\Multitenancy\TenantFinder\HeaderSubdomainTenantFinder;
use App\Services\AI\GeminiService;
use App\Services\AI\OCRService;
use App\Services\AI\OpenAIService;
use App\Services\Http\SafeWebhookHttpClient;
use App\Services\TenantApiKeyService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class TenantSpoofingAndSsrfTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->seedRoles();
        $this->seedPermisos();
    }

    #[Test]
    public function post_clientes_productos_almacenes_ignora_empresa_id_ajena_y_asigna_empresa_propia(): void
    {
        $empresaA = $this->createEmpresa(['nombre' => 'Tenant Propio S.A.']);
        $empresaB = $this->createEmpresa(['nombre' => 'Tenant Ajeno S.A.']);

        $userA = $this->createAdminUsuario(['empresa_id' => $empresaA->id]);
        $sucursalA = $this->createSucursal($empresaA, ['nombre' => 'Sucursal A']);
        $sucursalB = $this->createSucursal($empresaB, ['nombre' => 'Sucursal B']);
        $categoria = $this->getCategoriaProducto($empresaA);
        $unidad = $this->getUnidadMedida();

        // 1. POST /api/clientes con empresa_id = $empresaB->id → se crea en $empresaA->id
        $clienteRes = $this->authenticatedJson('POST', '/api/clientes', [
            'empresa_id' => $empresaB->id,
            'tipo_identificacion' => '01',
            'numero_identificacion' => '1-1234-5678',
            'nombre' => 'Cliente Anti Spoof',
            'apellidos' => 'Test',
            'email' => 'cliente-antispoof@test.com',
        ], $userA);

        $clienteRes->assertStatus(201);
        $clienteId = (int) ($clienteRes->json('data.id') ?? $clienteRes->json('id'));
        $cliente = Cliente::withoutGlobalScopes()->findOrFail($clienteId);
        $this->assertSame($empresaA->id, (int) $cliente->empresa_id);

        // 2. POST /api/productos con empresa_id = $empresaB->id → se crea en $empresaA->id
        $productoRes = $this->authenticatedJson('POST', '/api/productos', [
            'empresa_id' => $empresaB->id,
            'categoria_id' => $categoria->id,
            'unidad_medida_id' => $unidad->id,
            'nombre' => 'Producto Anti Spoof',
            'codigo' => 'ANTISPOOF-001',
            'tipo' => 'producto',
            'precio_venta' => 2500.00,
        ], $userA);

        $productoRes->assertStatus(201);
        $productoId = (int) ($productoRes->json('data.id') ?? $productoRes->json('id'));
        $producto = Producto::withoutGlobalScopes()->findOrFail($productoId);
        $this->assertSame($empresaA->id, (int) $producto->empresa_id);

        // 3. POST /api/almacenes con empresa_id = $empresaB->id y sucursal propia → se crea en $empresaA->id
        $almacenRes = $this->authenticatedJson('POST', '/api/almacenes', [
            'empresa_id' => $empresaB->id,
            'sucursal_id' => $sucursalA->id,
            'nombre' => 'Almacén Anti Spoof',
        ], $userA);

        $almacenRes->assertStatus(201);
        $almacenId = (int) ($almacenRes->json('data.id') ?? $almacenRes->json('id'));
        $almacen = Almacen::withoutGlobalScopes()->findOrFail($almacenId);
        $this->assertSame($empresaA->id, (int) $almacen->empresa_id);

        // 4. Oráculo cross-tenant: usar sucursal_id de empresaB debe fallar con 422
        $crossFkRes = $this->authenticatedJson('POST', '/api/almacenes', [
            'sucursal_id' => $sucursalB->id,
            'nombre' => 'Almacén Cross FK',
        ], $userA);

        $crossFkRes->assertStatus(422)->assertJsonValidationErrors(['sucursal_id']);
    }

    #[Test]
    public function put_cuenta_bancaria_no_permite_mutar_empresa_id_y_modelo_bloquea_reasignacion_directa(): void
    {
        $empresaA = $this->createEmpresa(['nombre' => 'Banco Tenant A']);
        $empresaB = $this->createEmpresa(['nombre' => 'Banco Tenant B']);
        $userA = $this->createAdminUsuario(['empresa_id' => $empresaA->id]);

        $cuenta = CuentaBancaria::createForTenant($empresaA->id, [
            'banco' => 'BAC Credomatic',
            'numero_cuenta' => '100-200-300',
            'tipo_cuenta' => 'corriente',
            'moneda' => 'CRC',
            'saldo_actual' => 50000,
            'activa' => true,
        ]);

        // 1. Intento vía HTTP PUT /api/cuentas-bancarias/{id} enviando empresa_id ajeno
        $res = $this->authenticatedJson('PUT', "/api/cuentas-bancarias/{$cuenta->id}", [
            'empresa_id' => $empresaB->id,
            'banco' => 'Banco Nacional',
        ], $userA);

        $this->assertContains($res->status(), [200, 403, 422]);
        $cuenta->refresh();
        $this->assertSame($empresaA->id, (int) $cuenta->empresa_id);

        // 2. Intento directo en Eloquent de mutar empresa_id lanza MultiTenancyException
        $this->expectException(MultiTenancyException::class);
        $cuenta->empresa_id = $empresaB->id;
        $cuenta->save();
    }

    #[Test]
    public function belongs_to_tenant_es_fail_closed_sin_inquilino_en_contexto_http(): void
    {
        $empresaA = $this->createEmpresa(['nombre' => 'Empresa FailClosed']);
        Cliente::createForTenant($empresaA->id, [
            'tipo_identificacion' => '01',
            'numero_identificacion' => '1-9876-5432',
            'nombre' => 'Cliente Confidencial',
            'apellidos' => 'Confidencial',
        ]);

        Auth::forgetGuards();
        Empresa::forgetCurrent();

        config()->set('multitenancy.fail_closed_in_console', true);
        try {
            $this->assertCount(0, Cliente::all());

            $this->expectException(MultiTenancyException::class);
            Cliente::create([
                'tipo_identificacion' => '01',
                'numero_identificacion' => '1-2222-3333',
                'nombre' => 'Cliente Sin Tenant',
                'apellidos' => 'Sin Tenant',
            ]);
        } finally {
            config()->set('multitenancy.fail_closed_in_console', false);
        }
    }

    #[Test]
    public function webhooks_portal_rechaza_ssrf_metadata_ipv4_mapped_cgnat_ula_y_puertos_prohibidos(): void
    {
        $user = $this->createAdminUsuario();

        $maliciousUrls = [
            'AWS metadata IPv4' => 'http://169.254.169.254/latest/meta-data/',
            'IPv4-mapped IPv6 loopback' => 'http://[::ffff:127.0.0.1]/',
            'Puerto admin Caddy 2019' => 'http://example.com:2019/config/',
            'CGNAT 100.64.0.0/10' => 'http://100.64.0.1/hook',
            'IPv6 ULA fc00::/7' => 'http://[fc00::1]/hook',
            'IPv6 link-local fe80::/10' => 'http://[fe80::1]/hook',
            'Credenciales embebidas' => 'https://public@127.0.0.1/hook',
        ];

        foreach ($maliciousUrls as $label => $url) {
            $res = $this->authenticatedJson('POST', '/api/v5/tenant/webhooks', [
                'name' => "Evil {$label}",
                'url' => $url,
                'events' => ['venta.creada'],
            ], $user);

            $res->assertStatus(422, "URL SSRF debió ser rechazada ({$label}): {$url}")
                ->assertJsonValidationErrors(['url']);
        }
    }

    #[Test]
    public function safe_webhook_http_client_no_sigue_redirecciones_y_no_guarda_cuerpo_en_no_2xx(): void
    {
        $empresa = $this->createEmpresa(['nombre' => 'Empresa Webhook SSRF']);
        $webhook = Webhook::createForTenant($empresa->id, [
            'nombre' => 'Hook Redirect Test',
            'url' => 'https://hooks.public-partner.test/receiver',
            'eventos' => ['venta.creada'],
            'secret' => Str::random(64),
            'activo' => true,
            'eliminado' => false,
            'timeout_segundos' => 10,
            'max_reintentos' => 1,
        ]);

        // Resolver determinista con IP pública legítima (93.184.216.34)
        $client = new SafeWebhookHttpClient(static fn (string $host): array => ['93.184.216.34']);

        // 1. Respuesta 307 apuntando a AWS metadata: no debe seguir redirect ni filtrar body interno
        Http::fake([
            'https://hooks.public-partner.test/receiver' => Http::response(
                'SECRET_INTERNAL_BODY_LEAK',
                307,
                ['Location' => 'http://169.254.169.254/latest/meta-data/iam/security-credentials/']
            ),
            'http://169.254.169.254/*' => Http::response('AWS_IAM_CREDENTIALS_LEAK', 200),
        ]);

        $job = new DeliverWebhookJob($webhook->id, 'venta.creada', ['venta_id' => 99], $empresa->id, 1, 1);
        $job->handle($client);

        // Solo 1 petición saliente (nunca se siguió el 307 hacia 169.254.169.254)
        Http::assertSentCount(1);
        Http::assertNotSent(static fn ($request): bool => str_contains($request->url(), '169.254.169.254'));

        $log = WebhookLog::withoutGlobalScopes()->where('webhook_id', $webhook->id)->latest('id')->firstOrFail();
        $this->assertSame(WebhookLog::ESTADO_FALLIDO, $log->estado);
        $this->assertSame(307, $log->codigo_respuesta);
        $this->assertNull($log->respuesta);
        $this->assertStringNotContainsString('SECRET_INTERNAL_BODY_LEAK', (string) $log->error);
        $this->assertStringNotContainsString('AWS_IAM_CREDENTIALS_LEAK', (string) $log->error);

        // 2. Dual-stack DNS con 1 IP pública + 1 IP privada → rechazado completamente
        $dualStackClient = new SafeWebhookHttpClient(static fn (string $host): array => ['93.184.216.34', '10.0.0.5']);
        $validation = $dualStackClient->validateUrl('https://dualstack.evil.test/hook');
        $this->assertFalse($validation['valid']);
        $this->assertSame('private_network', $validation['error_key']);
    }

    #[Test]
    public function ocr_y_servicios_ia_rechazan_lfi_y_ssrf_y_gemini_envia_key_en_cabecera(): void
    {
        config()->set('openai.features.ocr.enabled', true);
        config()->set('gemini.api_key', 'test-gemini-secret-key');
        config()->set('openai.api_key', 'test-openai-secret-key');

        $ocr = new OCRService(new GeminiService());

        // 1. OCRService recibiendo /etc/passwd → lanza InvalidArgumentException
        try {
            $ocr->scanInvoice('/etc/passwd');
            $this->fail('OCRService debió rechazar /etc/passwd con InvalidArgumentException.');
        } catch (\InvalidArgumentException $e) {
            $this->assertNotEmpty($e->getMessage());
        }

        // 2. OCRService recibiendo URL metadata SSRF → lanza InvalidArgumentException
        try {
            $ocr->scanInvoice('http://169.254.169.254/latest/meta-data/');
            $this->fail('OCRService debió rechazar URL SSRF con InvalidArgumentException.');
        } catch (\InvalidArgumentException $e) {
            $this->assertNotEmpty($e->getMessage());
        }

        // 3. OCRService recibiendo path traversal → lanza InvalidArgumentException
        try {
            $ocr->scanInvoice('../../.env');
            $this->fail('OCRService debió rechazar path traversal con InvalidArgumentException.');
        } catch (\InvalidArgumentException $e) {
            $this->assertNotEmpty($e->getMessage());
        }

        // 4. OpenAIService también rechaza URLs y rutas locales arbitrarias
        $openAi = new OpenAIService();
        try {
            $openAi->analyzeImage('/etc/passwd', 'Describe');
            $this->fail('OpenAIService debió rechazar /etc/passwd con InvalidArgumentException.');
        } catch (\InvalidArgumentException $e) {
            $this->assertNotEmpty($e->getMessage());
        }

        // 5. GeminiService envía API key en header x-goog-api-key y NUNCA en query ?key=
        Http::fake([
            'https://generativelanguage.googleapis.com/*' => Http::response(['models' => []], 200),
        ]);

        $gemini = new GeminiService();
        $this->assertTrue($gemini->isAvailable());

        Http::assertSent(static function ($request): bool {
            return ! str_contains($request->url(), 'key=')
                && $request->header('x-goog-api-key') === ['test-gemini-secret-key'];
        });
    }

    #[Test]
    public function metrics_bloquea_spoofing_cf_connecting_ip_y_tenant_finder_ignora_inactivas_y_api_key_limpia_contexto(): void
    {
        // 1. GET /api/metrics con peer externo + CF-Connecting-IP: 127.0.0.1 → 403
        $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.77'])
            ->withHeader('CF-Connecting-IP', '127.0.0.1')
            ->getJson('/api/metrics')
            ->assertStatus(403);

        // 2. GET /api/metrics incluso desde proxy local 127.0.0.1 si llega con CF-Connecting-IP: 127.0.0.1 → 403
        $this->withServerVariables(['REMOTE_ADDR' => '127.0.0.1'])
            ->withHeader('CF-Connecting-IP', '127.0.0.1')
            ->getJson('/api/metrics')
            ->assertStatus(403);

        // 3. HeaderSubdomainTenantFinder ignora empresas inactivas
        $inactiva = $this->createEmpresa(['nombre' => 'Empresa Inactiva', 'subdominio' => 'inactiva-corp', 'activo' => false]);
        $finder = new HeaderSubdomainTenantFinder();
        $req = Request::create('/api/test', 'GET');
        $req->headers->set('X-Senselab-Tenant-Id', 'sl_tenant_' . str_pad((string) $inactiva->id, 6, '0', STR_PAD_LEFT));
        $this->assertNull($finder->findForRequest($req));

        // 4. AuthenticateApiKey limpia Empresa::current() en finally tras la petición
        $activa = $this->createEmpresa(['nombre' => 'Empresa ApiKey Clean', 'activo' => true]);
        $apiKeyService = app(TenantApiKeyService::class);
        $generated = $apiKeyService->generar($activa->id, 'Key Clean Test', 'live');

        $this->withHeader('X-API-Key', (string) $generated['token'])
            ->getJson('/api/v5/api-keys/verify')
            ->assertStatus(200)
            ->assertJsonPath('data.empresa_id', $activa->id);

        $this->assertNull(Empresa::current(), 'AuthenticateApiKey debe limpiar Empresa::forgetCurrent() en finally.');
    }
}
