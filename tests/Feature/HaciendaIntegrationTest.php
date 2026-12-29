<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Http\Controllers\API\HaciendaController;
use App\Models\ComprobanteElectronicoFe;
use App\Services\Hacienda\ClaveNumericaGenerator;
use App\Services\Hacienda\HaciendaApiClient;
use App\Services\Hacienda\OAuthTokenManager;
use App\Services\Hacienda\RateLimiter;
use App\Services\Hacienda\Xml\FirmaDigitalService;
use App\Services\Hacienda\Xml\XadesEpesSigner;
use App\Services\Hacienda\Xml\XmlComprobanteBuilder;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\Config;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * Pruebas de integración: Servicios Hacienda Costa Rica (FASE 62.1 / FASE 63.1).
 *
 * Valida que todos los servicios dedicados, el modelo canónico ComprobanteElectronicoFe
 * y el controlador consolidado `App\Http\Controllers\API\HaciendaController` existen
 * y mantienen las interfaces esperadas.
 */
#[CoversClass(HaciendaApiClient::class)]
#[CoversClass(FirmaDigitalService::class)]
#[CoversClass(XmlComprobanteBuilder::class)]
#[CoversClass(HaciendaController::class)]
class HaciendaIntegrationTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->loadHaciendaConfig();
    }

    protected function loadHaciendaConfig(): void
    {
        Config::set('hacienda.environment', 'sandbox');
        Config::set('hacienda.version_esquema', '4.4');
        Config::set('hacienda.proveedor_sistemas', 'TEST SYSTEM');
        Config::set('hacienda.api_urls.sandbox.recepcion', 'https://api-sandbox.comprobanteselectronicos.go.cr/recepcion/v1');
        Config::set('hacienda.api_urls.sandbox.oauth', 'https://idp.comprobanteselectronicos.go.cr/auth/realms/rut-stag/protocol/openid-connect/token');
        Config::set('hacienda.oauth', [
            'grant_type' => 'password',
            'client_id' => 'api-stag',
            'client_secret' => '',
            'username' => 'test@stag.comprobanteselectronicos.go.cr',
            'password' => 'test',
            'scope' => '',
        ]);
        Config::set('hacienda.rate_limit.enabled', true);
        Config::set('hacienda.rate_limit.max_requests_per_second', 8);
        Config::set('hacienda.rate_limit.max_requests_per_minute', 480);
    }

    public function test_hacienda_services_exist(): void
    {
        $this->assertTrue(class_exists(HaciendaApiClient::class));
        $this->assertTrue(class_exists(OAuthTokenManager::class));
        $this->assertTrue(class_exists(RateLimiter::class));
        $this->assertTrue(class_exists(ClaveNumericaGenerator::class));
        $this->assertTrue(class_exists(FirmaDigitalService::class));
        $this->assertTrue(class_exists(XmlComprobanteBuilder::class));
        $this->assertTrue(class_exists(XadesEpesSigner::class));
    }

    public function test_firma_digital_service_methods(): void
    {
        $this->assertTrue(method_exists(FirmaDigitalService::class, 'firmar'));
        $this->assertTrue(method_exists(FirmaDigitalService::class, 'verificarFirma'));
        $this->assertTrue(method_exists(FirmaDigitalService::class, 'convertirABase64'));
    }

    public function test_hacienda_api_client_methods(): void
    {
        $this->assertTrue(method_exists(HaciendaApiClient::class, 'enviarComprobante'));
        $this->assertTrue(method_exists(HaciendaApiClient::class, 'consultarEstado'));
        $this->assertTrue(method_exists(HaciendaApiClient::class, 'listarComprobantes'));
        $this->assertTrue(method_exists(HaciendaApiClient::class, 'obtenerComprobante'));
        $this->assertTrue(method_exists(HaciendaApiClient::class, 'setAmbiente'));
        $this->assertTrue(method_exists(HaciendaApiClient::class, 'getAmbiente'));
    }

    public function test_oauth_token_manager_methods(): void
    {
        $this->assertTrue(method_exists(OAuthTokenManager::class, 'getValidToken'));
        $this->assertTrue(method_exists(OAuthTokenManager::class, 'obtenerNuevoToken'));
        $this->assertTrue(method_exists(OAuthTokenManager::class, 'refreshToken'));
        $this->assertTrue(method_exists(OAuthTokenManager::class, 'logout'));
    }

    public function test_clave_numerica_generator_methods(): void
    {
        $this->assertTrue(method_exists(ClaveNumericaGenerator::class, 'generar'));
        $this->assertTrue(method_exists(ClaveNumericaGenerator::class, 'validar'));
        $this->assertTrue(method_exists(ClaveNumericaGenerator::class, 'extraerInformacion'));
    }

    public function test_xml_comprobante_builder_methods(): void
    {
        $this->assertTrue(method_exists(XmlComprobanteBuilder::class, 'build'));
    }

    public function test_hacienda_config_loaded(): void
    {
        $this->assertEquals('sandbox', config('hacienda.environment'));
        $this->assertEquals('4.4', config('hacienda.version_esquema'));
        $this->assertNotNull(config('hacienda.api_urls.sandbox'));
    }

    public function test_rate_limiter_allows_requests(): void
    {
        $rateLimiter = new RateLimiter();
        $this->assertTrue($rateLimiter->canMakeRequest());
    }

    public function test_rate_limiter_tracks_requests(): void
    {
        $rateLimiter = new RateLimiter();
        $rateLimiter->recordRequest();

        $stats = $rateLimiter->getEstadisticas();
        $this->assertIsArray($stats);
        $this->assertArrayHasKey('current_second', $stats);
        $this->assertArrayHasKey('current_minute', $stats);
        $this->assertGreaterThanOrEqual(1, $stats['current_second']['requests']);
    }

    public function test_canonical_comprobante_fe_model_replaces_legacy_hacienda_comprobante(): void
    {
        $this->assertFalse(class_exists('App\Models\HaciendaComprobante'));
        $this->assertTrue(class_exists(ComprobanteElectronicoFe::class));

        $comprobante = new ComprobanteElectronicoFe();
        $fillable = $comprobante->getFillable();

        $this->assertNotContains('empresa_id', $fillable);
        $this->assertContains('clave', $fillable);
        $this->assertContains('tipo_documento', $fillable);
        $this->assertContains('estado', $fillable);
    }

    public function test_hacienda_controller_exists_in_canonical_api_namespace(): void
    {
        $this->assertTrue(class_exists(HaciendaController::class));
        $this->assertFalse(class_exists('App\Http\Controllers\Api\V1\HaciendaController'));
    }

    public function test_hacienda_controller_uses_di(): void
    {
        $reflection = new \ReflectionClass(HaciendaController::class);
        $constructor = $reflection->getConstructor();

        $this->assertNotNull($constructor, 'HaciendaController debe tener constructor con DI');
        $this->assertGreaterThanOrEqual(1, $constructor->getNumberOfParameters());
    }
}
