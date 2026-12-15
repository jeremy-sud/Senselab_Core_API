<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Empresa;
use App\Models\Ruta;
use App\Models\Usuario;
use App\Services\AresepTransportService;
use App\Services\BccrIndicadoresService;
use App\Services\CostaRicaPublicApiService;
use App\Services\Http\ExternalApiCircuitBreaker;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpClientRequest;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

#[Group('costa-rica-apis')]
class CostaRicaPublicApisHardeningTest extends TestCase
{
    use RefreshDatabase;

    private Empresa $empresa;
    private Usuario $usuario;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        $this->seedRoles();
        $this->seedPermisos();
        $this->empresa = $this->createEmpresa();
        $this->usuario = $this->createAdminUsuario(['empresa_id' => $this->empresa->id]);

        // Desactivar reintentos en tests de resiliencia para conteo determinístico de llamadas HTTP
        Config::set('costa_rica_apis.retries', 0);
    }

    #[Test]
    public function aresep_parse_float_maneja_formatos_decimales_costarricenses_sin_multiplicar_por_100(): void
    {
        $this->assertSame('450.00', AresepTransportService::parseFloat('450,00'));
        $this->assertSame('1250.50', AresepTransportService::parseFloat('₡1.250,50'));
        $this->assertSame('1250.50', AresepTransportService::parseFloat('1,250.50'));
        $this->assertSame('1250.00', AresepTransportService::parseFloat('1,250'));
        $this->assertSame('9.932567', AresepTransportService::parseFloat('9,932567', 6));
        $this->assertSame('-84.090725', AresepTransportService::parseFloat('-84,090725', 6));
        $this->assertSame('0.00', AresepTransportService::parseFloat('no-numerico'));
    }

    #[Test]
    public function aresep_auditoria_tarifaria_exige_coincidencia_exacta_de_codigo_ruta_sin_fuzzy_fallback(): void
    {
        Http::fake([
            'https://datos.aresep.go.cr/*' => Http::response([
                [
                    'CodigoRuta' => '400',
                    'DescripcionRuta' => 'San José - Limón',
                    'Operador' => 'Caribeños S.A.',
                    'TarifaRegular' => '4.000,00',
                ],
            ], 200),
        ]);

        $ruta = Ruta::factory()->create([
            'empresa_id' => $this->empresa->id,
            'nombre' => 'Ruta Privada Hacia El Caribe',
            'origen' => 'San José',
            'destino' => 'Limón',
            'tarifa_base' => 3800.00,
            'eliminado' => 0,
            'activo' => 1,
        ]);

        $aresep = app(AresepTransportService::class);

        // '40' NO debe coincidir falsamente con '400'
        $falseMatch = $aresep->auditarTarifaRuta($ruta, '40');
        $this->assertFalse($falseMatch['found']);
        $this->assertSame(404, $falseMatch['status']);

        // Sin código explícito y nombre distinto, NO debe hacer fuzzy match por destino ('Limón')
        $noFuzzy = $aresep->auditarTarifaRuta($ruta, null);
        $this->assertFalse($noFuzzy['found']);
        $this->assertSame(404, $noFuzzy['status']);

        // Código exacto '400' SÍ coincide y parsea '4.000,00' correctamente como 4000.00
        $exactMatch = $aresep->auditarTarifaRuta($ruta, '400');
        $this->assertTrue($exactMatch['found']);
        $this->assertSame(4000.0, $exactMatch['auditoria']['tarifa_autorizada_aresep_crc']);
        $this->assertTrue($exactMatch['auditoria']['cumple_regulacion']);
    }

    #[Test]
    public function bccr_usa_post_form_sin_credenciales_en_url_y_valida_codigo_y_rango_365_dias(): void
    {
        Config::set('costa_rica_apis.bccr.token', 'SECRET_BCCR_TOKEN_XYZ');
        Config::set('costa_rica_apis.bccr.email', 'tesoreria@scisenselab.com');

        $xml = '<?xml version="1.0" encoding="utf-8"?><Datos_de_INGC011_CAT_INDICADORECONOMIC>'
            . '<INGC011_CAT_INDICADORECONOMIC><COD_INDICADORINTERNO>317</COD_INDICADORINTERNO>'
            . '<DES_FECHA>2026-12-01T00:00:00-06:00</DES_FECHA><NUM_VALOR>510.25</NUM_VALOR></INGC011_CAT_INDICADORECONOMIC>'
            . '</Datos_de_INGC011_CAT_INDICADORECONOMIC>';

        Http::fake([
            'https://gee.bccr.fi.cr/*' => Http::response($xml, 200, ['Content-Type' => 'text/xml']),
        ]);

        $bccr = app(BccrIndicadoresService::class);

        // 1. Código no numérico rechazado antes de hacer petición HTTP -> 422
        $badCode = $bccr->consultarIndicador('317;DROP', '2026-12-01', '2026-12-02');
        $this->assertFalse($badCode['found']);
        $this->assertSame(422, $badCode['status']);

        // 2. Rango > 365 días rechazado antes de hacer petición HTTP -> 422
        $tooLong = $bccr->consultarIndicador('317', '2025-01-01', '2026-06-01');
        $this->assertFalse($tooLong['found']);
        $this->assertSame(422, $tooLong['status']);

        Http::assertNothingSent();

        // 3. Consulta válida DEBE viajar en POST form-urlencoded sin Token ni Correo en la URL
        $ok = $bccr->consultarIndicador('tc_compra', '2026-12-01', '2026-12-01');
        $this->assertTrue($ok['found']);
        $this->assertSame(510.25, $ok['data'][0]['valor']);

        Http::assertSent(static function (HttpClientRequest $request): bool {
            return $request->method() === 'POST'
                && ! str_contains($request->url(), 'SECRET_BCCR_TOKEN_XYZ')
                && ! str_contains($request->url(), 'Token=')
                && ! str_contains($request->url(), 'CorreoElectronico=')
                && ($request['Token'] ?? null) === 'SECRET_BCCR_TOKEN_XYZ'
                && ($request['Indicador'] ?? null) === '317';
        });
    }

    #[Test]
    public function hacienda_y_recope_preservan_cache_en_fallo_upstream_y_exoneracion_es_fail_closed(): void
    {
        $service = app(CostaRicaPublicApiService::class);

        // 1. Calentar caché de contribuyente con respuesta 200
        Http::fakeSequence()
            ->push([
                'nombre' => 'EMPRESA RESILIENTE S.A.',
                'tipoIdentificacion' => '02',
                'regimen' => ['codigo' => 0, 'descripcion' => 'Tradicional'],
                'situacion' => ['estado' => 'Inscrito', 'moroso' => 'NO', 'omiso' => 'NO'],
                'actividades' => [],
            ], 200)
            ->push(['error' => 'Service Unavailable'], 503);

        $primera = $service->consultarContribuyente('3-101-123456', false);
        $this->assertTrue($primera['found']);
        $this->assertFalse($primera['cached']);

        // 2. Forzar refresco mientras Hacienda cae (503) -> retorna error, PERO NO borra caché previa
        $fallida = $service->consultarContribuyente('3-101-123456', true);
        $this->assertFalse($fallida['found']);
        $this->assertSame(502, $fallida['status']);

        // 3. Consulta normal posterior recupera el dato cacheado preservado
        $preservada = $service->consultarContribuyente('3-101-123456', false);
        $this->assertTrue($preservada['found']);
        $this->assertTrue($preservada['cached']);
        $this->assertSame('EMPRESA RESILIENTE S.A.', $preservada['data']['nombre']);
    }

    #[Test]
    public function hacienda_exoneracion_es_fail_closed_cuando_falta_fecha_vencimiento(): void
    {
        $service = app(CostaRicaPublicApiService::class);

        // Exoneración sin fechaVencimiento (o nula) debe responder fail-closed: vigente === false
        Http::fake([
            'https://api.hacienda.go.cr/fe/ex*' => Http::response([
                'numeroDocumento' => 'AL-00009999-26',
                'identificacion' => '3101123456',
                'porcentajeExoneracion' => 13,
                'fechaEmision' => '2026-01-01',
                'fechaVencimiento' => null,
            ], 200),
        ]);

        $exo = $service->consultarExoneracion('AL-00009999-26', true);
        $this->assertTrue($exo['found']);
        $this->assertFalse($exo['data']['vigente']);
    }

    #[Test]
    public function circuit_breaker_se_abre_tras_5_fallos_consecutivos_y_evita_llamadas_extra(): void
    {
        $cb = app(ExternalApiCircuitBreaker::class);
        $cb->reset('hacienda');

        Http::fake([
            'https://api.hacienda.go.cr/*' => Http::response(['message' => 'Down'], 503),
        ]);

        $service = app(CostaRicaPublicApiService::class);

        for ($i = 1; $i <= 5; $i++) {
            $res = $service->consultarTipoCambio(true);
            $this->assertFalse($res['found']);
            $this->assertSame(502, $res['status']);
        }

        $this->assertTrue($cb->isOpen('hacienda'));

        // La 6.ª llamada debe cortocircuitar en 503 SIN emitir ninguna solicitud HTTP adicional
        $shortCircuited = $service->consultarTipoCambio(true);
        $this->assertFalse($shortCircuited['found']);
        $this->assertSame(503, $shortCircuited['status']);
        $this->assertTrue((bool) ($shortCircuited['circuit_open'] ?? false));

        Http::assertSentCount(5);
    }
}
