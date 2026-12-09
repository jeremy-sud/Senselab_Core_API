<?php

namespace Tests\Feature;

use App\Models\Cabys;
use App\Models\Cliente;
use App\Models\Empresa;
use App\Models\Proveedor;
use App\Models\Ruta;
use App\Models\Usuario;
use App\Services\AI\CabysClassifierService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class CostaRicaErpEnrichmentTest extends TestCase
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
    public function valida_exoneracion_fe_vigente_vencida_beneficiario_cabys_y_no_encontrada(): void
    {
        $futuro = now()->addMonths(3)->toDateString();
        $pasado = now()->subDays(5)->toDateString();

        Http::fake([
            'https://api.hacienda.go.cr/fe/ex?autorizacion=AL-VALIDA-26' => Http::response([
                'numeroDocumento' => 'AL-VALIDA-26',
                'identificacion' => '3101102835',
                'porcentajeExoneracion' => 13,
                'fechaEmision' => now()->subDays(15)->toDateString(),
                'fechaVencimiento' => $futuro,
                'nombreInstitucion' => 'Ministerio de Hacienda',
                'tipoDocumento' => ['codigo' => '04', 'descripcion' => 'Exoneración DG Hacienda'],
                'cabys' => ['4111100000000', '4111200000000'],
            ], 200),
            'https://api.hacienda.go.cr/fe/ex?autorizacion=AL-VENCIDA-25' => Http::response([
                'numeroDocumento' => 'AL-VENCIDA-25',
                'identificacion' => '3101102835',
                'porcentajeExoneracion' => 13,
                'fechaEmision' => now()->subYear()->toDateString(),
                'fechaVencimiento' => $pasado,
                'nombreInstitucion' => 'Ministerio de Hacienda',
                'tipoDocumento' => ['codigo' => '04', 'descripcion' => 'Exoneración DG Hacienda'],
                'cabys' => ['4111100000000'],
            ], 200),
            'https://api.hacienda.go.cr/fe/ex?autorizacion=AL-NOEXISTE-99' => Http::response([], 404),
        ]);

        // 1) Exoneración válida con receptor y CAByS autorizados
        $this->authenticatedJson('POST', '/api/comprobantes/validar-exoneracion', [
            'autorizacion' => 'AL-VALIDA-26',
            'identificacion_receptor' => '3-101-102835',
            'codigo_cabys' => '4111100000000',
        ], $this->usuario)
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('valido', true)
            ->assertJsonCount(0, 'errores')
            ->assertJsonPath('exoneracion.porcentaje_exoneracion', 13);

        // 2) Receptor distinto y CAByS no autorizado -> valido=false con 2 errores
        $this->authenticatedJson('POST', '/api/comprobantes/validar-exoneracion', [
            'autorizacion' => 'AL-VALIDA-26',
            'identificacion_receptor' => '112340567',
            'codigo_cabys' => '9999900000000',
        ], $this->usuario)
            ->assertOk()
            ->assertJsonPath('success', false)
            ->assertJsonPath('valido', false)
            ->assertJsonCount(2, 'errores');

        // 3) Exoneración vencida -> valido=false
        $this->authenticatedJson('POST', '/api/comprobantes/validar-exoneracion', [
            'autorizacion' => 'AL-VENCIDA-25',
            'identificacion_receptor' => '3101102835',
        ], $this->usuario)
            ->assertOk()
            ->assertJsonPath('success', false)
            ->assertJsonPath('valido', false)
            ->assertJsonCount(1, 'errores');

        // 4) Exoneración inexistente -> 404
        $this->authenticatedJson('POST', '/api/comprobantes/validar-exoneracion', [
            'autorizacion' => 'AL-NOEXISTE-99',
        ], $this->usuario)
            ->assertStatus(404)
            ->assertJsonPath('success', false)
            ->assertJsonPath('valido', false);
    }

    #[Test]
    public function enriquece_cliente_y_proveedor_desde_hacienda_en_modo_preview_y_aplicar(): void
    {
        Http::fake([
            'https://api.hacienda.go.cr/fe/ae?identificacion=3101102835' => Http::response([
                'nombre' => 'CORPORACION SENSELAB S.A.',
                'tipoIdentificacion' => '02',
                'regimen' => ['codigo' => 1, 'descripcion' => 'Régimen General'],
                'situacion' => [
                    'moroso' => 'NO',
                    'omiso' => 'NO',
                    'estado' => 'Inscrito',
                    'administracionTributaria' => 'San José Este',
                ],
                'actividades' => [
                    ['estado' => 'A', 'tipo' => 'P', 'codigo' => '620100', 'descripcion' => 'Desarrollo de software'],
                ],
            ], 200),
            'https://api.hacienda.go.cr/fe/ae?identificacion=3102654321' => Http::response([
                'nombre' => 'DISTRIBUIDORA LOGISTICA CR S.R.L.',
                'tipoIdentificacion' => '02',
                'regimen' => ['codigo' => 1, 'descripcion' => 'Régimen General'],
                'situacion' => [
                    'moroso' => 'NO',
                    'omiso' => 'NO',
                    'estado' => 'Inscrito',
                    'administracionTributaria' => 'Heredia',
                ],
                'actividades' => [
                    ['estado' => 'A', 'tipo' => 'P', 'codigo' => '492301', 'descripcion' => 'Transporte de carga'],
                ],
            ], 200),
        ]);

        $cliente = Cliente::factory()->create([
            'empresa_id' => $this->empresa->id,
            'nombre' => 'Nombre Temporal Cliente',
            'tipo_identificacion' => '01',
            'numero_identificacion' => '3-101-102835',
        ]);

        // Preview (aplicar=0) no modifica la BD
        $this->authenticatedJson('POST', "/api/clientes/{$cliente->id}/enriquecer-hacienda", [
            'aplicar' => false,
        ], $this->usuario)
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('actualizado', false)
            ->assertJsonPath('hacienda.nombre', 'CORPORACION SENSELAB S.A.');

        $cliente->refresh();
        $this->assertSame('Nombre Temporal Cliente', $cliente->nombre);

        // Aplicar cambios (aplicar=1) actualiza nombre y tipo_identificacion
        $this->authenticatedJson('POST', "/api/clientes/{$cliente->id}/enriquecer-hacienda", [
            'aplicar' => true,
        ], $this->usuario)
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('actualizado', true)
            ->assertJsonPath('cambios_aplicados.nombre', 'CORPORACION SENSELAB S.A.')
            ->assertJsonPath('cambios_aplicados.tipo_identificacion', '02');

        $cliente->refresh();
        $this->assertSame('CORPORACION SENSELAB S.A.', $cliente->nombre);
        $this->assertSame('02', $cliente->tipo_identificacion);

        // Proveedor con aplicar=1
        $proveedor = Proveedor::factory()->create([
            'empresa_id' => $this->empresa->id,
            'nombre' => 'Proveedor Provisional',
            'tipo_identificacion' => '01',
            'numero_identificacion' => '3102654321',
        ]);

        $this->authenticatedJson('POST', "/api/proveedores/{$proveedor->id}/enriquecer-hacienda", [
            'aplicar' => true,
        ], $this->usuario)
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('actualizado', true)
            ->assertJsonPath('cambios_aplicados.nombre', 'DISTRIBUIDORA LOGISTICA CR S.R.L.');

        $proveedor->refresh();
        $this->assertSame('DISTRIBUIDORA LOGISTICA CR S.R.L.', $proveedor->nombre);
        $this->assertSame('02', $proveedor->tipo_identificacion);
    }

    #[Test]
    public function hidrata_automaticamente_codigo_cabys_desde_hacienda_en_endpoint_show_y_en_ai_classifier(): void
    {
        Http::fake([
            'https://api.hacienda.go.cr/fe/cabys?codigo=4111100000000' => Http::response([
                [
                    'codigo' => '4111100000000',
                    'descripcion' => 'Fundición de arrabio y hierro especular',
                    'impuesto' => 13,
                    'categorias' => ['Productos metálicos'],
                ],
            ], 200),
            'https://api.hacienda.go.cr/fe/cabys?codigo=8314100000000' => Http::response([
                [
                    'codigo' => '8314100000000',
                    'descripcion' => 'Servicios de diseño y desarrollo de tecnología de la información',
                    'impuesto' => 13,
                    'categorias' => ['Servicios de TI'],
                ],
            ], 200),
        ]);

        $this->assertDatabaseMissing('cabys', ['codigo' => '4111100000000']);

        // GET /api/cabys/{13-digit-code} hidrata automáticamente el catálogo local
        $this->authenticatedJson('GET', '/api/cabys/4111100000000', [], $this->usuario)
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.codigo', '4111100000000');

        $this->assertDatabaseHas('cabys', [
            'codigo' => '4111100000000',
            'impuesto_iva_predeterminado' => 13.0,
        ]);

        // Fallback en CabysClassifierService::getCabysInfo() para otro código inexistente en BD
        $this->assertDatabaseMissing('cabys', ['codigo' => '8314100000000']);
        $classifier = app(CabysClassifierService::class);
        $info = $classifier->getCabysInfo('8314100000000');

        $this->assertNotNull($info);
        $this->assertSame('8314100000000', $info['codigo']);
        $this->assertSame(13.0, (float) $info['impuesto']);
        $this->assertNotNull(Cabys::where('codigo', '8314100000000')->first());
    }

    #[Test]
    public function estima_costo_de_combustible_de_ruta_con_recope_y_rechaza_rutas_sin_distancia(): void
    {
        Http::fake([
            'https://api.recope.go.cr/ventas/precio/consumidor' => Http::response([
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
            ], 200),
        ]);

        // 160 km / 4 km/L = 40 L * 642 CRC = 25,680 CRC ida / 51,360 CRC ida y vuelta
        $ruta = Ruta::factory()->create([
            'empresa_id' => $this->empresa->id,
            'nombre' => 'San José - Limón',
            'origen' => 'San José',
            'destino' => 'Limón',
            'distancia_km' => 160.00,
            'eliminado' => 0,
            'activo' => 1,
        ]);

        $this->authenticatedJson(
            'GET',
            "/api/rutas/{$ruta->id}/estimar-combustible?rendimiento_km_litro=4&tipo_combustible=diesel",
            [],
            $this->usuario
        )
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('combustible.producto_recope', 'DIESEL 50')
            ->assertJsonPath('combustible.precio_litro_crc', 642)
            ->assertJsonPath('estimacion.litros_estimados_ida', 40)
            ->assertJsonPath('estimacion.costo_estimado_ida_crc', 25680)
            ->assertJsonPath('estimacion.costo_estimado_ida_vuelta_crc', 51360);

        // Ruta con distancia_km = 0 retorna 422
        $rutaSinDistancia = Ruta::factory()->create([
            'empresa_id' => $this->empresa->id,
            'distancia_km' => 0,
            'eliminado' => 0,
            'activo' => 1,
        ]);

        $this->authenticatedJson(
            'GET',
            "/api/rutas/{$rutaSinDistancia->id}/estimar-combustible",
            [],
            $this->usuario
        )
            ->assertStatus(422)
            ->assertJsonPath('success', false);
    }
}
