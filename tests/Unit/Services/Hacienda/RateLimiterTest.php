<?php

namespace Tests\Unit\Services\Hacienda;

use App\Services\Hacienda\RateLimiter;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Log;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Tests para RateLimiter de Hacienda
 *
 * Valida cumplimiento con límites oficiales de la API:
 * - Burst: 20 req/seg por 5 seg (max 100)
 * - Sostenido: 10 req/seg por 120 seg (max 1200)
 * - Bloqueo de IP por 10 minutos si se excede
 *
 * @see https://api.hacienda.go.cr/docs/
 */
class RateLimiterTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // Configurar rate limiting para tests
        Config::set('hacienda.rate_limit.enabled', true);
        Config::set('hacienda.rate_limit.max_requests_per_second', 8);
        Config::set('hacienda.rate_limit.max_requests_per_minute', 480);

        // Limpiar cache entre tests
        Cache::flush();
        Log::spy();
    }

    #[Test]
    public function puede_hacer_request_cuando_no_hay_limite(): void
    {
        $rateLimiter = new RateLimiter();

        $this->assertTrue($rateLimiter->canMakeRequest());
    }

    #[Test]
    public function registra_requests_correctamente(): void
    {
        $rateLimiter = new RateLimiter();

        // Registrar algunos requests
        $rateLimiter->recordRequest();
        $rateLimiter->recordRequest();
        $rateLimiter->recordRequest();

        // Debería poder seguir haciendo requests
        $this->assertTrue($rateLimiter->canMakeRequest());

        Log::shouldHaveReceived('debug')->withArgs(
            static fn (string $msg, array $ctx): bool => $msg === 'Request registrado en rate limiter'
                && ($ctx['count_second'] ?? null) === 3
                && ($ctx['count_minute'] ?? null) === 3
        );
    }

    #[Test]
    public function bloquea_cuando_excede_limite_por_segundo(): void
    {
        Config::set('hacienda.rate_limit.max_requests_per_second', 3);

        $rateLimiter = new RateLimiter();

        // Registrar hasta el límite
        $rateLimiter->recordRequest();
        $rateLimiter->recordRequest();
        $rateLimiter->recordRequest();

        // El siguiente debería ser bloqueado
        $this->assertFalse($rateLimiter->canMakeRequest());

        Log::shouldHaveReceived('debug')->with('Rate limit por segundo alcanzado', [
            'current' => 3,
            'max' => 3,
        ]);
    }

    #[Test]
    public function bloquea_cuando_excede_limite_por_minuto(): void
    {
        Config::set('hacienda.rate_limit.max_requests_per_second', 100); // Alto para no interferir
        Config::set('hacienda.rate_limit.max_requests_per_minute', 5);

        $rateLimiter = new RateLimiter();

        // Registrar hasta el límite por minuto
        for ($i = 0; $i < 5; $i++) {
            $rateLimiter->recordRequest();
        }

        // El siguiente debería ser bloqueado
        $this->assertFalse($rateLimiter->canMakeRequest());

        Log::shouldHaveReceived('debug')->with('Rate limit por minuto alcanzado', [
            'current' => 5,
            'max' => 5,
        ]);
    }

    #[Test]
    public function respeta_configuracion_deshabilitada(): void
    {
        Config::set('hacienda.rate_limit.enabled', false);
        Config::set('hacienda.rate_limit.max_requests_per_second', 1);

        $rateLimiter = new RateLimiter();

        // Registrar múltiples requests
        $rateLimiter->recordRequest();
        $rateLimiter->recordRequest();
        $rateLimiter->recordRequest();

        // No debería lanzar excepción cuando está deshabilitado
        $rateLimiter->waitIfNeeded();

        // Si llegamos aquí, el test pasa
        $this->assertTrue(true);
    }

    #[Test]
    public function obtiene_estadisticas_correctas(): void
    {
        Config::set('hacienda.rate_limit.max_requests_per_second', 3);
        Config::set('hacienda.rate_limit.max_requests_per_minute', 7);

        $rateLimiter = new RateLimiter();
        $rateLimiter->recordRequest();

        $stats = $rateLimiter->getEstadisticas();

        $this->assertTrue($stats['enabled']);
        $this->assertTrue($stats['can_make_request']);
        $this->assertNotEmpty($stats['current_second']['timestamp']);
        $this->assertSame(1, $stats['current_second']['requests']);
        $this->assertSame(3, $stats['current_second']['limit']);
        $this->assertSame(2, $stats['current_second']['available']);
        $this->assertSame(33.33, $stats['current_second']['percentage_used']);

        $this->assertNotEmpty($stats['current_minute']['timestamp']);
        $this->assertSame(1, $stats['current_minute']['requests']);
        $this->assertSame(7, $stats['current_minute']['limit']);
        $this->assertSame(6, $stats['current_minute']['available']);
        $this->assertSame(14.29, $stats['current_minute']['percentage_used']);

        // Exceder el límite por segundo para verificar floor en 0 (available = 0, nunca negativo)
        $rateLimiter->recordRequest();
        $rateLimiter->recordRequest();
        $rateLimiter->recordRequest();

        $overStats = $rateLimiter->getEstadisticas();
        $this->assertFalse($overStats['can_make_request']);
        $this->assertSame(0, $overStats['current_second']['available']);
        $this->assertSame(3, $overStats['current_minute']['available']);

        // Exceder también el límite por minuto para verificar floor en 0 (8 > 7)
        for ($i = 0; $i < 4; $i++) {
            $rateLimiter->recordRequest();
        }
        $overMinuteStats = $rateLimiter->getEstadisticas();
        $this->assertSame(0, $overMinuteStats['current_minute']['available']);

        $config = $rateLimiter->getConfiguracion();
        $this->assertTrue($config['enabled']);
        $this->assertSame('hacienda_rate_limit', $config['cache_prefix']);
        $this->assertSame(3, $config['max_requests_per_second']);
        $this->assertSame(7, $config['max_requests_per_minute']);

        // Verificar defaults del constructor cuando no existen claves de configuración
        $savedConfig = config('hacienda.rate_limit');
        config()->set('hacienda.rate_limit', []);
        $defaultLimiter = new RateLimiter();
        $defaultConfig = $defaultLimiter->getConfiguracion();
        config()->set('hacienda.rate_limit', $savedConfig);

        $this->assertSame(8, $defaultConfig['max_requests_per_second']);
        $this->assertSame(480, $defaultConfig['max_requests_per_minute']);
    }

    #[Test]
    public function limites_corresponden_a_documentacion_hacienda(): void
    {
        // Verificar que los valores por defecto respetan los límites de Hacienda
        // Hacienda: 20 req/seg burst, 10 req/seg sostenido
        // Usamos valores conservadores: 8/seg y 480/min

        $limiteSegundo = config('hacienda.rate_limit.max_requests_per_second');
        $limiteMinuto = config('hacienda.rate_limit.max_requests_per_minute');

        // Debe ser menor que 20 (burst limit)
        $this->assertLessThanOrEqual(20, $limiteSegundo);

        // Debe ser menor que 1200 (10 * 120 seg sostenido)
        $this->assertLessThanOrEqual(1200, $limiteMinuto);

        // Pero debe permitir operaciones razonables
        $this->assertGreaterThanOrEqual(5, $limiteSegundo);
        $this->assertGreaterThanOrEqual(300, $limiteMinuto);
    }

    #[Test]
    public function puede_reiniciar_contadores(): void
    {
        Config::set('hacienda.rate_limit.max_requests_per_second', 2);

        $rateLimiter = new RateLimiter();

        // Llenar hasta el límite
        $rateLimiter->recordRequest();
        $rateLimiter->recordRequest();

        $this->assertFalse($rateLimiter->canMakeRequest());

        // Reiniciar contadores (segundo y minuto)
        $rateLimiter->reset();

        $this->assertTrue($rateLimiter->canMakeRequest());
        $afterReset = $rateLimiter->getEstadisticas();
        $this->assertSame(0, $afterReset['current_second']['requests']);
        $this->assertSame(0, $afterReset['current_minute']['requests']);
    }
}
