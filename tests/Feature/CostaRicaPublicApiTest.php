<?php

namespace Tests\Feature;

use App\Models\Cabys;
use App\Models\Empresa;
use App\Models\TipoCambioHistorial;
use App\Models\Usuario;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class CostaRicaPublicApiTest extends TestCase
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
    public function puede_consultar_contribuyente_en_hacienda_y_cachearlo(): void
    {
        Http::fake([
            'https://api.hacienda.go.cr/fe/ae*' => Http::response([
                'nombre' => 'SENSELAB SOFTWARE S.A.',
                'tipoIdentificacion' => '02',
                'regimen' => ['codigo' => 1, 'descripcion' => 'Régimen General'],
                'situacion' => [
                    'moroso' => 'NO',
                    'omiso' => 'NO',
                    'estado' => 'Inscrito',
                    'administracionTributaria' => 'San José Este',
                ],
                'actividades' => [
                    [
                        'estado' => 'A',
                        'tipo' => 'P',
                        'codigo' => '620100',
                        'descripcion' => 'Desarrollo de software',
                    ],
                ],
            ], 200),
        ]);

        $first = $this->authenticatedJson('GET', '/api/cr/contribuyentes/3-101-102835', [], $this->usuario);
        $first->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('cached', false)
            ->assertJsonPath('data.identificacion', '3101102835')
            ->assertJsonPath('data.nombre', 'SENSELAB SOFTWARE S.A.')
            ->assertJsonPath('data.situacion.moroso', false)
            ->assertJsonPath('data.actividades_economicas.0.codigo', '620100');

        // Segunda llamada debe servirse desde caché sin nuevo HTTP request
        $second = $this->authenticatedJson('GET', '/api/cr/contribuyentes/3101102835', [], $this->usuario);
        $second->assertOk()
            ->assertJsonPath('cached', true);

        Http::assertSentCount(1);
    }

    #[Test]
    public function retorna_404_cuando_contribuyente_o_exoneracion_no_existen(): void
    {
        Http::fake([
            'https://api.hacienda.go.cr/fe/ae*' => Http::response([], 404),
            'https://api.hacienda.go.cr/fe/ex*' => Http::response([], 404),
        ]);

        $this->authenticatedJson('GET', '/api/cr/contribuyentes/9999999999', [], $this->usuario)
            ->assertStatus(404)
            ->assertJsonPath('success', false);

        $this->authenticatedJson('GET', '/api/cr/exoneraciones/AL-00000000-00', [], $this->usuario)
            ->assertStatus(404)
            ->assertJsonPath('success', false);
    }

    #[Test]
    public function puede_validar_exoneracion_vigente_en_hacienda(): void
    {
        $vencimiento = now()->addMonths(6)->toDateString();

        Http::fake([
            'https://api.hacienda.go.cr/fe/ex*' => Http::response([
                'numeroDocumento' => 'AL-00012345-26',
                'identificacion' => '3101102835',
                'porcentajeExoneracion' => 13,
                'fechaEmision' => now()->subDays(10)->toDateString(),
                'fechaVencimiento' => $vencimiento,
                'nombreInstitucion' => 'Ministerio de Hacienda',
                'tipoDocumento' => ['codigo' => '04', 'descripcion' => 'Exoneración DG Hacienda'],
                'cabys' => ['4111100000000'],
            ], 200),
        ]);

        $this->authenticatedJson('GET', '/api/cr/exoneraciones/AL-00012345-26', [], $this->usuario)
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.vigente', true)
            ->assertJsonPath('data.porcentaje_exoneracion', 13)
            ->assertJsonPath('data.cabys_autorizados.0', '4111100000000');
    }

    #[Test]
    public function puede_consultar_y_sincronizar_tipo_cambio_por_endpoint_y_comando_artisan(): void
    {
        Http::fake([
            'https://api.hacienda.go.cr/indicadores/tc' => Http::response([
                'dolar' => [
                    'compra' => ['fecha' => '2026-12-09', 'valor' => 441.24],
                    'venta' => ['fecha' => '2026-12-09', 'valor' => 446.87],
                ],
                'euro' => [
                    'fecha' => '2026-12-09',
                    'dolares' => 1.0888,
                    'colones' => 486.55,
                ],
            ], 200),
        ]);

        $this->authenticatedJson('GET', '/api/cr/tipo-cambio', [], $this->usuario)
            ->assertOk()
            ->assertJsonPath('data.usd.compra', 441.24)
            ->assertJsonPath('data.usd.venta', 446.87)
            ->assertJsonPath('data.eur.colones', 486.55);

        // Sincronizar por endpoint POST
        $this->authenticatedJson('POST', '/api/cr/tipo-cambio/sincronizar', [], $this->usuario)
            ->assertOk()
            ->assertJsonPath('total_sincronizados', 2);

        $this->assertSame(1, TipoCambioHistorial::where('moneda_origen', 'USD')->whereDate('fecha', '2026-12-09')->count());
        $this->assertSame(1, TipoCambioHistorial::where('moneda_origen', 'EUR')->whereDate('fecha', '2026-12-09')->count());

        // Ejecutar comando Artisan nuevamente debe ser idempotente (sin duplicar filas)
        $exitCode = Artisan::call('cr:sync-exchange-rate');
        $this->assertSame(0, $exitCode);
        $this->assertSame(1, TipoCambioHistorial::where('moneda_origen', 'USD')->whereDate('fecha', '2026-12-09')->count());
        $this->assertSame(1, TipoCambioHistorial::where('moneda_origen', 'EUR')->whereDate('fecha', '2026-12-09')->count());
    }

    #[Test]
    public function puede_consultar_cabys_y_sincronizarlo_al_catalogo_local(): void
    {
        Http::fake([
            'https://api.hacienda.go.cr/fe/cabys*' => Http::response([
                [
                    'codigo' => '4111100000000',
                    'descripcion' => 'Fundición de arrabio y hierro especular',
                    'impuesto' => 13,
                    'categorias' => ['Productos metálicos'],
                ],
            ], 200),
        ]);

        $this->authenticatedJson('GET', '/api/cr/cabys/consultar?codigo=4111100000000&sincronizar=1', [], $this->usuario)
            ->assertOk()
            ->assertJsonPath('total', 1)
            ->assertJsonPath('sincronizados_local', 1);

        $this->assertDatabaseHas('cabys', [
            'codigo' => '4111100000000',
            'impuesto_iva_predeterminado' => 13.0,
        ]);
        $this->assertNotNull(Cabys::where('codigo', '4111100000000')->first());
    }

    #[Test]
    public function puede_consultar_precios_de_combustibles_en_recope(): void
    {
        Http::fake([
            'https://api.recope.go.cr/ventas/precio/consumidor' => Http::response([
                [
                    'id' => '000000000000080018',
                    'fecha' => '20261209',
                    'fechaupd' => '2026/12/09',
                    'nomprod' => 'GASOLINA SUPER ( SUPERIOR )',
                    'preciototal' => '777.0000 ',
                    'precsinimp' => '434.9200 ',
                    'impuesto' => '270.7500 ',
                    'margenpromedio' => '71.1145 ',
                    'tipo' => 'CF',
                ],
                [
                    'id' => '000000000000080067',
                    'fecha' => '20261209',
                    'fechaupd' => '2026/12/09',
                    'nomprod' => 'DIESEL 50',
                    'preciototal' => '642.0000 ',
                    'precsinimp' => '417.6300 ',
                    'impuesto' => '153.2500 ',
                    'margenpromedio' => '71.1145 ',
                    'tipo' => 'CF',
                ],
            ], 200),
        ]);

        $this->authenticatedJson('GET', '/api/cr/combustibles/precios?tipo=consumidor', [], $this->usuario)
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('total', 2)
            ->assertJsonPath('data.0.precio_total', 777)
            ->assertJsonPath('data.1.producto', 'DIESEL 50');
    }

    #[Test]
    public function puede_consultar_regimen_especial_agropecuario_y_valida_tipo(): void
    {
        Http::fake([
            'https://api.hacienda.go.cr/fe/agropecuario*' => Http::response([
                'nombre' => 'FINCA VERDE S.A.',
                'estado' => 'Activo',
                'activo' => true,
            ], 200),
        ]);

        $this->authenticatedJson('GET', '/api/cr/regimen-especial/agropecuario/3101102835', [], $this->usuario)
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.nombre', 'FINCA VERDE S.A.');

        $this->authenticatedJson('GET', '/api/cr/regimen-especial/invalido/3101102835', [], $this->usuario)
            ->assertStatus(422);
    }

    #[Test]
    public function requiere_autenticacion_y_valida_parametros_cabys(): void
    {
        $this->getJson('/api/cr/tipo-cambio')->assertStatus(401);

        $this->authenticatedJson('GET', '/api/cr/cabys/consultar', [], $this->usuario)
            ->assertStatus(422)
            ->assertJsonValidationErrors(['q', 'codigo']);
    }
}
