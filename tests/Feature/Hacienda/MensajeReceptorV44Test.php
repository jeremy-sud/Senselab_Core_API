<?php

declare(strict_types=1);

namespace Tests\Feature\Hacienda;

use App\Jobs\Hacienda\EnviarMensajeReceptorJob;
use App\Models\ComprobanteRecibidoElectronico;
use App\Models\FeCertificadoDigital;
use App\Services\Hacienda\HaciendaApiClient;
use App\Services\Hacienda\OAuthTokenManager;
use App\Services\Hacienda\Xml\MensajeReceptorBuilder;
use App\Services\Hacienda\Xml\Sections\XsdSchemaValidator;
use App\Services\Hacienda\Xml\XadesEpesSigner;
use App\Services\Http\ExternalApiCircuitBreaker;
use Carbon\Carbon;
use DOMDocument;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * FASE 67.1 (B-01): Reconciliación de `comprobantes_recibidos_electronicos`
 * y soporte oficial de `MensajeReceptor` DGT Costa Rica v4.4 (05/06/07)
 * validado contra `MensajeReceptor_V4.4.xsd` (pre-firma y post-firma XAdES-EPES).
 */
class MensajeReceptorV44Test extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function genera_y_valida_contra_xsd_v44_los_tres_codigos_de_mensaje_receptor(): void
    {
        $empresa = $this->createEmpresa([
            'cedula_juridica' => '3101123456',
            'codigo_actividad_economica' => '620100',
        ]);

        $comprobante = ComprobanteRecibidoElectronico::createForTenant($empresa->id, [
            'clave_numerica' => '50615032600310165432100100001010000000123112345678',
            'fecha_emision' => '2026-03-15',
            'tipo_documento' => '01',
            'numero_cedula_emisor' => '3101654321',
            'nombre_emisor' => 'Proveedor Costarricense S.A.',
            'monto_total' => 113000.00,
            'monto_impuesto' => 13000.00,
            'monto_impuesto_acreditable' => 13000.00,
            'condicion_impuesto' => '01',
            'moneda' => 'CRC',
            'estado_validacion' => 'Recibido',
            'activo' => true,
            'eliminado' => false,
        ]);

        $builder = new MensajeReceptorBuilder();

        foreach ([1 => '05', 2 => '06', 3 => '07'] as $codigo => $tipoEsperado) {
            $consecutivo = MensajeReceptorBuilder::generarConsecutivoReceptor($codigo, 42);
            $this->assertSame(20, strlen($consecutivo));
            $this->assertSame($tipoEsperado, substr($consecutivo, 8, 2));

            $xml = $builder->build($comprobante, $empresa, $codigo, $consecutivo, [
                'detalle_mensaje' => "Confirmación código {$codigo}",
                'condicion_impuesto' => '01',
                'monto_impuesto_acreditar' => $codigo === 2 ? 6500.00 : 13000.00,
                'monto_gasto_aplicable' => $codigo === 2 ? 50000.00 : 100000.00,
            ]);

            $this->assertStringContainsString('<MensajeReceptor xmlns="https://cdn.comprobanteselectronicos.go.cr/xml-schemas/v4.4/mensajeReceptor">', $xml);
            $this->assertStringContainsString("<Mensaje>{$codigo}</Mensaje>", $xml);
            $this->assertStringContainsString("<NumeroConsecutivoReceptor>{$consecutivo}</NumeroConsecutivoReceptor>", $xml);
        }
    }

    #[Test]
    public function mensaje_receptor_firmado_con_xades_epes_cumple_xsd_v44_con_firma_requerida(): void
    {
        $empresa = $this->createEmpresa([
            'cedula_juridica' => '3101999888',
            'codigo_actividad_economica' => '620100',
        ]);

        $comprobante = ComprobanteRecibidoElectronico::createForTenant($empresa->id, [
            'clave_numerica' => '50615032600310165432100100001010000000456112345678',
            'fecha_emision' => '2026-03-15',
            'tipo_documento' => '01',
            'numero_cedula_emisor' => '3101654321',
            'nombre_emisor' => 'Proveedor XAdES S.A.',
            'monto_total' => 56500.00,
            'monto_impuesto' => 6500.00,
            'moneda' => 'CRC',
            'estado_validacion' => 'Recibido',
            'activo' => true,
            'eliminado' => false,
        ]);

        $builder = new MensajeReceptorBuilder();
        $xmlSinFirma = $builder->build(
            $comprobante,
            $empresa,
            MensajeReceptorBuilder::CODIGO_ACEPTADO,
            MensajeReceptorBuilder::generarConsecutivoReceptor(1, 7)
        );

        [$privateKeyPem, $certPem] = $this->generarParCriptograficoEfimero();
        $signer = new XadesEpesSigner();
        $xmlFirmado = $signer->sign($xmlSinFirma, $privateKeyPem, $certPem);

        $doc = new DOMDocument('1.0', 'UTF-8');
        $doc->preserveWhiteSpace = true;
        $this->assertTrue($doc->loadXML($xmlFirmado, LIBXML_NONET));

        $validator = new XsdSchemaValidator();
        // No debe lanzar excepción con requireSignature = true
        $validator->validarContraXsd($doc, 'mensaje_receptor', true);
        $this->assertStringContainsString('Signature', $xmlFirmado);
    }

    #[Test]
    public function calcula_correctamente_el_octavo_dia_habil_del_mes_siguiente_dgt(): void
    {
        // Marzo 2026 → mes siguiente es Abril 2026:
        // 1 (Mié)=1, 2 (Jue)=2, 3 (Vie)=3, 4-5 (Sáb/Dom), 6 (Lun)=4, 7 (Mar)=5, 8 (Mié)=6, 9 (Jue)=7, 10 (Vie)=8
        $limite = MensajeReceptorBuilder::calcularFechaLimiteAceptacion(Carbon::parse('2026-03-18'));
        $this->assertSame('2026-04-10', $limite->toDateString());
    }

    #[Test]
    public function hacienda_api_client_envia_mensaje_receptor_y_respeta_circuit_breaker(): void
    {
        $empresa = $this->createEmpresa();
        $cb = new ExternalApiCircuitBreaker();
        $cb->reset('hacienda_fe:sandbox');

        config([
            'hacienda.environment' => 'sandbox',
            'hacienda.api_urls.sandbox.recepcion' => 'https://api-hacienda.test/recepcion-api',
            'hacienda.api_urls.sandbox.oauth' => 'https://idp-hacienda.test/token',
            'hacienda.oauth.client_id' => 'api-stag',
            'hacienda.oauth.username' => 'user@stag',
            'hacienda.oauth.password' => 'secret',
        ]);

        Http::fake([
            'https://idp-hacienda.test/token' => Http::response([
                'access_token' => 'fake-token-mr',
                'expires_in' => 300,
            ], 200),
            'https://api-hacienda.test/recepcion-api/recepcion' => Http::response([
                'ind-estado' => 'recibido',
            ], 202),
        ]);

        $tokenManager = new OAuthTokenManager($empresa->id, 'sandbox');
        $client = new HaciendaApiClient($empresa->id, 'sandbox', $tokenManager, null, $cb);

        $resp = $client->enviarMensajeReceptor(
            '50615032600310165432100100001010000000999112345678',
            base64_encode('<MensajeReceptor/>'),
            '2026-03-18T10:00:00-06:00',
            ['tipoIdentificacion' => '02', 'numeroIdentificacion' => '3101654321'],
            ['tipoIdentificacion' => '02', 'numeroIdentificacion' => '3101123456'],
            '00100001050000000001'
        );

        $this->assertTrue($resp['success']);
        $this->assertSame(202, $resp['status_code']);
        Http::assertSent(static function ($request): bool {
            return str_contains($request->url(), '/recepcion')
                && ($request['consecutivoReceptor'] ?? null) === '00100001050000000001';
        });

        // Abrir el circuit breaker manualmente y verificar rechazo inmediato 503 sin nueva llamada HTTP
        for ($i = 0; $i < 5; $i++) {
            $cb->recordFailure('hacienda_fe:sandbox', 5, 60);
        }
        $blocked = $client->consultarEstado('50615032600310165432100100001010000000999112345678');
        $this->assertFalse($blocked['success']);
        $this->assertSame(503, $blocked['status_code']);
        $this->assertTrue((bool) ($blocked['circuit_open'] ?? false));
        $cb->reset('hacienda_fe:sandbox');
    }

    #[Test]
    public function endpoint_http_registra_y_emite_mensaje_receptor_firmado_y_encola_job(): void
    {
        Queue::fake();
        Storage::fake('local');

        $this->seedRoles();
        $this->seedPermisos();
        $empresa = $this->createEmpresa([
            'cedula_juridica' => '3101222333',
            'codigo_actividad_economica' => '620100',
        ]);
        $user = $this->createAdminUsuario(['empresa_id' => $empresa->id]);
        $empresa->makeCurrent();

        // Generar certificado .p12 efímero en disco local para firmar realmente vía FirmaDigitalService
        [$privateKeyPem, $certPem] = $this->generarParCriptograficoEfimero();
        $pkcs12Content = '';
        $this->assertTrue(openssl_pkcs12_export($certPem, $pkcs12Content, $privateKeyPem, 'secret-pin'));
        $certPath = 'certificates/test-mr.p12';
        Storage::disk('local')->put($certPath, $pkcs12Content);

        $certificado = FeCertificadoDigital::createForTenant($empresa->id, [
            'nombre' => 'Cert Test MR',
            'tipo' => 'p12',
            'numero_serie' => 'MR-001',
            'emisor' => 'CA Test',
            'sujeto' => 'CN=Test MR',
            'ruta_archivo' => $certPath,
            'password_encrypted' => 'secret-pin',
            'fecha_emision' => now()->subDay(),
            'fecha_vencimiento' => now()->addYear(),
            'activo' => true,
            'valido' => true,
            'ambiente' => 'sandbox',
        ]);

        // Registrar comprobante recibido usando alias legacy + columnas canónicas
        $storeResp = $this->actingAs($user, 'sanctum')
            ->postJson('/api/comprobantes-recibidos-electronicos', [
                'clave_numerica' => '50615032600310165432100100001010000000777112345678',
                'tipo_documento_dgt' => '01',
                'fecha_emision_comprobante' => '2026-03-15',
                'numero_cedula_emisor' => '3101654321',
                'nombre_emisor' => 'Proveedor HTTP S.A.',
                'total_impuesto' => 13000.00,
                'total_comprobante' => 113000.00,
                'moneda' => 'CRC',
            ]);

        $storeResp->assertCreated()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.tipo_documento', '01')
            ->assertJsonPath('data.fecha_limite_aceptacion', '2026-04-10');

        $comprobanteId = (int) $storeResp->json('data.id');

        // Emitir MensajeReceptor código 1 (05 Aceptado) con firma real + envío encolado
        $mrResp = $this->actingAs($user, 'sanctum')
            ->postJson("/api/comprobantes-recibidos-electronicos/{$comprobanteId}/enviar-mensaje-receptor", [
                'codigo_mensaje' => 1,
                'detalle_mensaje' => 'Aceptado conforme en bodega',
                'condicion_impuesto' => '01',
                'monto_impuesto_acreditar' => 13000.00,
                'monto_gasto_aplicable' => 100000.00,
                'certificado_id' => $certificado->id,
                'enviar_a_hacienda' => true,
            ]);

        $mrResp->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.tipo_documento', '05')
            ->assertJsonPath('data.firmado', true)
            ->assertJsonPath('data.encolado', true)
            ->assertJsonPath('data.xml_validado_xsd', true);

        Queue::assertPushed(EnviarMensajeReceptorJob::class, static function (EnviarMensajeReceptorJob $job) use ($comprobanteId, $empresa): bool {
            return $job->comprobanteRecibidoId === $comprobanteId && $job->empresaId === $empresa->id;
        });

        $this->assertDatabaseHas('comprobantes_recibidos_electronicos', [
            'id' => $comprobanteId,
            'tipo_mensaje_receptor' => '05',
            'confirmado_usuario' => ComprobanteRecibidoElectronico::ESTADO_ACEPTADO,
            'estado_hacienda' => 'Encolado',
        ]);
    }

    /**
     * @return array{0: string, 1: string}
     */
    private function generarParCriptograficoEfimero(): array
    {
        $privateKey = openssl_pkey_new([
            'private_key_bits' => 2048,
            'private_key_type' => OPENSSL_KEYTYPE_RSA,
        ]);
        $this->assertNotFalse($privateKey);

        $csr = openssl_csr_new(['commonName' => 'Senselab Test CR'], $privateKey);
        $this->assertNotFalse($csr);

        $x509 = openssl_csr_sign($csr, null, $privateKey, 365);
        $this->assertNotFalse($x509);

        $privateKeyPem = '';
        $certPem = '';
        $this->assertTrue(openssl_pkey_export($privateKey, $privateKeyPem));
        $this->assertTrue(openssl_x509_export($x509, $certPem));

        return [$privateKeyPem, $certPem];
    }
}
