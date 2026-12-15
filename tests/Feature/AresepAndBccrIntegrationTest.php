<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Empresa;
use App\Models\Ruta;
use App\Models\TipoCambioHistorial;
use App\Models\Usuario;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class AresepAndBccrIntegrationTest extends TestCase
{
    use RefreshDatabase;

    protected Usuario $usuario;
    protected Empresa $empresa;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        $this->seedRoles();
        $this->seedPermisos();
        $this->usuario = $this->createAdminUsuario();
        $this->empresa = $this->usuario->empresa;
    }

    #[Test]
    public function puede_consultar_pliego_tarifario_y_paradas_aresep_con_filtros_y_cache(): void
    {
        Http::fake([
            'https://datos.aresep.go.cr/ws.datosabiertos/Services/IT/PliegoTarifario.svc/*' => Http::response([
                'ObtenerPliegoTarifarioAutobusResult' => [
                    [
                        'CodigoRuta' => '400',
                        'DescripcionRuta' => 'San José - Limón',
                        'Ramal' => 'Directo',
                        'Operador' => 'Caribeños S.A.',
                        'TarifaRegular' => '3850.00',
                        'TarifaAdultoMayor' => '0',
                        'FechaVigencia' => '2026-10-01',
                        'Resolucion' => 'RE-0085-IT-2026',
                    ],
                    [
                        'CodigoRuta' => '200',
                        'DescripcionRuta' => 'San José - Alajuela',
                        'Ramal' => 'Pista',
                        'Operador' => 'TUASA',
                        'TarifaRegular' => '755.00',
                        'TarifaAdultoMayor' => '0',
                        'FechaVigencia' => '2026-11-01',
                        'Resolucion' => 'RE-0091-IT-2026',
                    ],
                ],
            ], 200),
            'https://datos.aresep.go.cr/ws.datosabiertos/Services/IT/Autobus.svc/*' => Http::response([
                [
                    'CodigoRuta' => '400',
                    'DescripcionRuta' => 'San José - Limón',
                    'NombreParada' => 'Terminal Gran Caribe',
                    'Provincia' => 'San José',
                    'Canton' => 'San José',
                    'Distrito' => 'Merced',
                    'Latitud' => '9.9412',
                    'Longitud' => '-84.0811',
                ],
                [
                    'CodigoRuta' => '200',
                    'DescripcionRuta' => 'San José - Alajuela',
                    'NombreParada' => 'Terminal TUASA Alajuela',
                    'Provincia' => 'Alajuela',
                    'Canton' => 'Alajuela',
                    'Distrito' => 'Alajuela',
                    'Latitud' => '10.0162',
                    'Longitud' => '-84.2116',
                ],
            ], 200),
        ]);

        // Consulta pliego filtrado por ruta
        $first = $this->authenticatedJson('GET', '/api/cr/aresep/pliego-tarifario?ruta=Limón', [], $this->usuario);
        $first->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('cached', false)
            ->assertJsonPath('total', 1)
            ->assertJsonPath('data.0.codigo_ruta', '400')
            ->assertJsonPath('data.0.tarifa_regular', 3850);

        // Segunda consulta con filtro distinto usa caché del dataset completo
        $second = $this->authenticatedJson('GET', '/api/cr/aresep/pliego-tarifario?operador=TUASA', [], $this->usuario);
        $second->assertOk()
            ->assertJsonPath('cached', true)
            ->assertJsonPath('total', 1)
            ->assertJsonPath('data.0.codigo_ruta', '200');

        // Consulta de paradas filtradas por ruta
        $this->authenticatedJson('GET', '/api/cr/aresep/paradas?ruta=400', [], $this->usuario)
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('total', 1)
            ->assertJsonPath('data.0.nombre_parada', 'Terminal Gran Caribe');

        Http::assertSentCount(2);
    }

    #[Test]
    public function audita_tarifa_de_ruta_erp_contra_pliego_oficial_aresep(): void
    {
        Http::fake([
            'https://datos.aresep.go.cr/ws.datosabiertos/Services/IT/PliegoTarifario.svc/*' => Http::response([
                [
                    'CodigoRuta' => '400',
                    'DescripcionRuta' => 'San José - Limón',
                    'Operador' => 'Caribeños S.A.',
                    'TarifaRegular' => 4000,
                ],
            ], 200),
        ]);

        $rutaConforme = Ruta::factory()->create([
            'empresa_id' => $this->empresa->id,
            'nombre' => 'San José - Limón',
            'origen' => 'San José',
            'destino' => 'Limón',
            'tarifa_base' => 3800.00,
            'eliminado' => 0,
            'activo' => 1,
        ]);

        $this->authenticatedJson('GET', "/api/rutas/{$rutaConforme->id}/auditar-tarifa-aresep", [], $this->usuario)
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('auditoria.cumple_regulacion', true)
            ->assertJsonPath('auditoria.estado_auditoria', 'conforme')
            ->assertJsonPath('auditoria.diferencia_crc', -200)
            ->assertJsonPath('auditoria.diferencia_porcentaje', -5);

        $rutaExcedida = Ruta::factory()->create([
            'empresa_id' => $this->empresa->id,
            'nombre' => 'San José - Limón Express',
            'origen' => 'San José',
            'destino' => 'Limón',
            'tarifa_base' => 4400.00,
            'eliminado' => 0,
            'activo' => 1,
        ]);

        $this->authenticatedJson(
            'GET',
            "/api/rutas/{$rutaExcedida->id}/auditar-tarifa-aresep?codigo_ruta_aresep=400",
            [],
            $this->usuario
        )
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('auditoria.cumple_regulacion', false)
            ->assertJsonPath('auditoria.estado_auditoria', 'excede_tarifa_autorizada')
            ->assertJsonPath('auditoria.diferencia_crc', 400)
            ->assertJsonPath('auditoria.diferencia_porcentaje', 10);

        $rutaSinMatch = Ruta::factory()->create([
            'empresa_id' => $this->empresa->id,
            'nombre' => 'Ruta Privada Sin Registro',
            'origen' => 'Origen X',
            'destino' => 'Destino Z',
            'tarifa_base' => 2500.00,
            'eliminado' => 0,
            'activo' => 1,
        ]);

        $this->authenticatedJson('GET', "/api/rutas/{$rutaSinMatch->id}/auditar-tarifa-aresep", [], $this->usuario)
            ->assertStatus(404)
            ->assertJsonPath('success', false);
    }

    #[Test]
    public function bccr_retorna_503_si_no_esta_configurado_y_parsea_xml_doblemente_escapado_cuando_hay_credenciales(): void
    {
        Config::set('costa_rica_apis.bccr.token', '');
        Config::set('costa_rica_apis.bccr.email', '');

        $this->authenticatedJson(
            'GET',
            '/api/cr/bccr/indicadores?indicador=tbp&fecha_inicio=2026-12-01&fecha_fin=2026-12-03',
            [],
            $this->usuario
        )
            ->assertStatus(503)
            ->assertJsonPath('success', false)
            ->assertJsonPath('configured', false);

        // Ahora configurar credenciales y simular respuesta XML escapada oficial del BCCR
        Config::set('costa_rica_apis.bccr.token', 'TOKEN_PRUEBA_123');
        Config::set('costa_rica_apis.bccr.email', 'api@scisenselab.com');

        $innerXml = <<<'XML'
<Datos_de_INGC011_CAT_INDICADORECONOMIC>
  <INGC011_CAT_INDICADORECONOMIC>
    <COD_INDICADORINTERNO>423</COD_INDICADORINTERNO>
    <DES_FECHA>2026-12-01T00:00:00-06:00</DES_FECHA>
    <NUM_VALOR>4.10000000</NUM_VALOR>
  </INGC011_CAT_INDICADORECONOMIC>
  <INGC011_CAT_INDICADORECONOMIC>
    <COD_INDICADORINTERNO>423</COD_INDICADORINTERNO>
    <DES_FECHA>2026-12-02T00:00:00-06:00</DES_FECHA>
    <NUM_VALOR>4.30000000</NUM_VALOR>
  </INGC011_CAT_INDICADORECONOMIC>
</Datos_de_INGC011_CAT_INDICADORECONOMIC>
XML;
        $wrappedXml = '<?xml version="1.0" encoding="utf-8"?><string xmlns="http://ws.sdde.bccr.fi.cr">'
            . htmlspecialchars($innerXml, ENT_XML1, 'UTF-8')
            . '</string>';

        Http::fake([
            'https://gee.bccr.fi.cr/Indicadores/Suscripciones/WS/wsindicadoreseconomicos.asmx/*' => Http::response(
                $wrappedXml,
                200,
                ['Content-Type' => 'text/xml; charset=utf-8']
            ),
        ]);

        $first = $this->authenticatedJson(
            'GET',
            '/api/cr/bccr/indicadores?indicador=tbp&fecha_inicio=2026-12-01&fecha_fin=2026-12-02',
            [],
            $this->usuario
        );

        $first->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('cached', false)
            ->assertJsonPath('indicador', '423')
            ->assertJsonPath('total', 2)
            ->assertJsonPath('resumen.minimo', 4.1)
            ->assertJsonPath('resumen.maximo', 4.3)
            ->assertJsonPath('resumen.promedio', 4.2)
            ->assertJsonPath('resumen.ultimo_valor', 4.3);

        // Segunda llamada debe servirse desde caché
        $this->authenticatedJson(
            'GET',
            '/api/cr/bccr/indicadores?indicador=tbp&fecha_inicio=2026-12-01&fecha_fin=2026-12-02',
            [],
            $this->usuario
        )
            ->assertOk()
            ->assertJsonPath('cached', true);

        Http::assertSentCount(1);
    }

    #[Test]
    public function sincroniza_serie_historica_tipo_cambio_bccr_de_forma_idempotente(): void
    {
        Config::set('costa_rica_apis.bccr.token', 'TOKEN_PRUEBA_123');
        Config::set('costa_rica_apis.bccr.email', 'api@scisenselab.com');

        $xmlCompra = '<?xml version="1.0" encoding="utf-8"?><Datos_de_INGC011_CAT_INDICADORECONOMIC>'
            . '<INGC011_CAT_INDICADORECONOMIC><COD_INDICADORINTERNO>317</COD_INDICADORINTERNO><DES_FECHA>2026-12-01T00:00:00-06:00</DES_FECHA><NUM_VALOR>440.50</NUM_VALOR></INGC011_CAT_INDICADORECONOMIC>'
            . '<INGC011_CAT_INDICADORECONOMIC><COD_INDICADORINTERNO>317</COD_INDICADORINTERNO><DES_FECHA>2026-12-02T00:00:00-06:00</DES_FECHA><NUM_VALOR>441.25</NUM_VALOR></INGC011_CAT_INDICADORECONOMIC>'
            . '</Datos_de_INGC011_CAT_INDICADORECONOMIC>';

        $xmlVenta = '<?xml version="1.0" encoding="utf-8"?><Datos_de_INGC011_CAT_INDICADORECONOMIC>'
            . '<INGC011_CAT_INDICADORECONOMIC><COD_INDICADORINTERNO>318</COD_INDICADORINTERNO><DES_FECHA>2026-12-01T00:00:00-06:00</DES_FECHA><NUM_VALOR>446.10</NUM_VALOR></INGC011_CAT_INDICADORECONOMIC>'
            . '<INGC011_CAT_INDICADORECONOMIC><COD_INDICADORINTERNO>318</COD_INDICADORINTERNO><DES_FECHA>2026-12-02T00:00:00-06:00</DES_FECHA><NUM_VALOR>447.00</NUM_VALOR></INGC011_CAT_INDICADORECONOMIC>'
            . '</Datos_de_INGC011_CAT_INDICADORECONOMIC>';

        Http::fake(static function (\Illuminate\Http\Client\Request $request) use ($xmlCompra, $xmlVenta) {
            $url = $request->url();
            // DOM-14: Verificar que BCCR usa POST form-urlencoded sin exponer Token en la URL
            if ($request->method() === 'POST' && ! str_contains($url, 'Token=') && ($request['Indicador'] ?? null) === '317') {
                return Http::response($xmlCompra, 200, ['Content-Type' => 'text/xml']);
            }

            return Http::response($xmlVenta, 200, ['Content-Type' => 'text/xml']);
        });

        $payload = [
            'fecha_inicio' => '2026-12-01',
            'fecha_fin' => '2026-12-02',
        ];

        $this->authenticatedJson('POST', '/api/cr/bccr/tipo-cambio/sincronizar-historico', $payload, $this->usuario)
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('total_sincronizados', 2)
            ->assertJsonPath('registros.0.fecha', '2026-12-01')
            ->assertJsonPath('registros.0.tasa_compra', 440.5)
            ->assertJsonPath('registros.1.tasa_venta', 447);

        // Segunda corrida debe ser idempotente (sin duplicar filas)
        $this->authenticatedJson('POST', '/api/cr/bccr/tipo-cambio/sincronizar-historico', $payload, $this->usuario)
            ->assertOk()
            ->assertJsonPath('total_sincronizados', 2);

        $this->assertSame(2, TipoCambioHistorial::where('moneda_origen', 'USD')->where('fuente', 'BCCR WebService')->count());
    }

    #[Test]
    public function valida_autenticacion_y_parametros_en_endpoints_aresep_y_bccr(): void
    {
        $this->getJson('/api/cr/aresep/pliego-tarifario')->assertStatus(401);
        $this->getJson('/api/cr/bccr/indicadores')->assertStatus(401);

        $this->authenticatedJson(
            'GET',
            '/api/cr/bccr/indicadores?indicador=invalido&fecha_inicio=2026-12-10&fecha_fin=2026-12-01',
            [],
            $this->usuario
        )
            ->assertStatus(422)
            ->assertJsonValidationErrors(['indicador', 'fecha_fin']);
    }
}
