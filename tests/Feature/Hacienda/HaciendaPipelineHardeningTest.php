<?php

namespace Tests\Feature\Hacienda;

use App\Exceptions\BusinessException;
use App\Exceptions\HaciendaException;
use App\Jobs\Hacienda\ConsultarEstadoComprobanteJob;
use App\Jobs\Hacienda\ProcesarRespuestaHaciendaJob;
use App\Models\ComprobanteElectronicoFe;
use App\Models\ConsecutivoFe;
use App\Models\Empresa;
use App\Models\FeCertificadoDigital;
use App\Models\FeInformacionReferencia;
use App\Models\FeLineaDetalle;
use App\Models\FeOAuthToken;
use App\Models\Sucursal;
use App\Services\ComprobanteElectronicoService;
use App\Services\ConsecutivoFeService;
use App\Services\Hacienda\ClaveNumericaGenerator;
use App\Services\Hacienda\HaciendaApiClient;
use App\Services\Hacienda\OAuthTokenManager;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * FASE 47 — Pruebas de endurecimiento del pipeline de Hacienda CR v4.4:
 * - Clave numérica 506 + dmy (50 dígitos)
 * - Aislamiento multi-tenant y cifrado de FeOAuthToken (sin refresh storm)
 * - Preservación de empresaId y manejo no-bloqueante de 429 en HaciendaApiClient
 * - Polling acotado en ConsultarEstadoComprobanteJob con ind-estado / respuesta-xml
 * - Topes de consecutivo (9999999999 → Agotado) y bloqueo de retroceso
 * - Anulación idempotente con clave de 50 dígitos en InformacionReferencia.Numero
 */
class HaciendaPipelineHardeningTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function clave_numerica_usa_prefijo_506_y_fecha_dmy_y_rechaza_formato_legado_5_dmY(): void
    {
        $gen = new ClaveNumericaGenerator();
        $fecha = Carbon::parse('2026-12-09');
        $clave = $gen->generar($fecha, '3101123456', '00100001010000000042', '1');

        $this->assertSame(50, strlen($clave));
        $this->assertSame('506', substr($clave, 0, 3));
        $this->assertSame('091226', substr($clave, 3, 6));
        $this->assertSame('003101123456', substr($clave, 9, 12));
        $this->assertSame('00100001010000000042', substr($clave, 21, 20));
        $this->assertSame('1', substr($clave, 41, 1));

        // Clave legada inválida con país '5' + dmY debe fallar validación
        $claveLegadaInvalida = '50912202600310112345600100001010000000042112345678';
        $validacion = $gen->validar($claveLegadaInvalida);
        $this->assertIsArray($validacion);
        $this->assertFalse($validacion['valido']);
        $this->assertContains('Código de país inválido', $validacion['errores']);
    }

    #[Test]
    public function fe_oauth_tokens_estan_aislados_por_tenant_cifrados_y_sin_refresh_storm(): void
    {
        $empresaA = Empresa::factory()->create();
        $empresaB = Empresa::factory()->create();

        config([
            'hacienda.environment' => 'sandbox',
            'hacienda.api_urls.sandbox.oauth' => 'https://idp.test/token',
            'hacienda.oauth.client_id' => 'api-stag',
            'hacienda.oauth.username' => 'user@stag',
            'hacienda.oauth.password' => 'secret',
        ]);

        Http::fake([
            'https://idp.test/token' => Http::sequence()
                ->push(['access_token' => 'token-empresa-a', 'expires_in' => 300, 'refresh_token' => 'ref-a'], 200)
                ->push(['access_token' => 'token-empresa-b', 'expires_in' => 300, 'refresh_token' => 'ref-b'], 200),
        ]);

        $managerA = new OAuthTokenManager($empresaA->id, 'sandbox');
        $managerB = new OAuthTokenManager($empresaB->id, 'sandbox');

        // Primera llamada obtiene token; segunda reutiliza (NO refresh storm a 300s!)
        $tokenA1 = $managerA->getValidToken();
        $tokenA2 = $managerA->getValidToken();
        $tokenB1 = $managerB->getValidToken();

        $this->assertSame('token-empresa-a', $tokenA1);
        $this->assertSame('token-empresa-a', $tokenA2);
        $this->assertSame('token-empresa-b', $tokenB1);

        // Solo 2 llamadas HTTP totales (1 por tenant, 0 refresh storm)
        Http::assertSentCount(2);

        // Cifrado en reposo verificado contra la columna cruda en BD
        $rawTokenA = DB::table('fe_oauth_tokens')->where('empresa_id', $empresaA->id)->value('access_token');
        $this->assertNotSame('token-empresa-a', $rawTokenA);

        // scopeUltimoValido retorna Builder encadenable (no falla por return type)
        $found = FeOAuthToken::withoutGlobalScopes()
            ->where('empresa_id', $empresaA->id)
            ->ultimoValido('sandbox')
            ->first();
        $this->assertNotNull($found);
        $this->assertFalse($found->proximo_expirar);

        // Token con <= 45s sí marca proximo_expirar = true
        $found->update(['expires_at' => Carbon::now()->addSeconds(30)]);
        $this->assertTrue($found->fresh()->proximo_expirar);
    }

    #[Test]
    public function hacienda_api_client_preserva_empresa_id_al_cambiar_ambiente_y_no_bloquea_en_429(): void
    {
        $empresa = Empresa::factory()->create();
        config([
            'hacienda.api_urls.sandbox.recepcion' => 'https://api-sandbox.test/recepcion/v1',
            'hacienda.api_urls.production.recepcion' => 'https://api-prod.test/recepcion/v1',
            'hacienda.api_urls.sandbox.oauth' => 'https://idp.test/token',
            'hacienda.api_urls.production.oauth' => 'https://idp-prod.test/token',
            'hacienda.rate_limit.enabled' => false,
        ]);

        FeOAuthToken::createForTenant($empresa->id, [
            'ambiente' => 'production',
            'access_token' => 'prod-token-valid',
            'token_type' => 'Bearer',
            'expires_in' => 300,
            'expires_at' => Carbon::now()->addSeconds(240),
            'activo' => true,
        ]);

        Http::fake([
            'https://api-prod.test/recepcion/v1/recepcion/*' => Http::response(
                ['message' => 'Too Many Requests'],
                429,
                ['Retry-After' => '45']
            ),
        ]);

        $client = new HaciendaApiClient($empresa->id, 'sandbox');
        $client->setAmbiente('production');
        $this->assertSame($empresa->id, $client->getEmpresaId());

        $start = microtime(true);
        $res = $client->consultarEstado('50609122600310112345600100001010000000042112345678');
        $elapsed = microtime(true) - $start;

        $this->assertFalse($res['success']);
        $this->assertSame(429, $res['status_code']);
        $this->assertSame(45, $res['retry_after']);
        // No hubo sleep(45) síncrono
        $this->assertLessThan(2.0, $elapsed);
    }

    #[Test]
    public function consultar_estado_job_mapea_ind_estado_y_respuesta_xml_base64_y_acota_polling(): void
    {
        Queue::fake();

        $empresa = Empresa::factory()->create();
        config([
            'hacienda.environment' => 'sandbox',
            'hacienda.api_urls.sandbox.recepcion' => 'https://api-sandbox.test/recepcion/v1',
            'hacienda.api_urls.sandbox.oauth' => 'https://idp.test/token',
            'hacienda.rate_limit.enabled' => false,
        ]);

        FeOAuthToken::createForTenant($empresa->id, [
            'ambiente' => 'sandbox',
            'access_token' => 'sandbox-token-ok',
            'token_type' => 'Bearer',
            'expires_in' => 300,
            'expires_at' => Carbon::now()->addSeconds(240),
            'activo' => true,
        ]);

        $comprobante = ComprobanteElectronicoFe::createForTenant($empresa->id, [
            'tipo_documento' => '01',
            'clave' => '50609122600310112345600100001010000000001112345678',
            'consecutivo' => '00100001010000000001',
            'fecha_emision' => Carbon::now(),
            'condicion_venta' => '01',
            'medio_pago' => '01',
            'moneda' => 'CRC',
            'tipo_cambio' => 1.0,
            'estado' => 'recibido',
            'situacion' => '1',
        ]);

        $mensajeXml = '<MensajeHacienda><Clave>50609122600310112345600100001010000000001112345678</Clave><Mensaje>1</Mensaje><DetalleMensaje>Aceptado</DetalleMensaje></MensajeHacienda>';

        $stuck = ComprobanteElectronicoFe::createForTenant($empresa->id, [
            'tipo_documento' => '01',
            'clave' => '50609122600310112345600100001010000000002112345678',
            'consecutivo' => '00100001010000000002',
            'fecha_emision' => Carbon::now(),
            'condicion_venta' => '01',
            'medio_pago' => '01',
            'moneda' => 'CRC',
            'tipo_cambio' => 1.0,
            'estado' => 'procesando',
            'consultas_estado_count' => ConsultarEstadoComprobanteJob::MAX_POLL_ATTEMPTS - 1,
            'situacion' => '1',
        ]);

        Http::fake([
            "https://api-sandbox.test/recepcion/v1/recepcion/{$comprobante->clave}" => Http::response([
                'clave' => $comprobante->clave,
                'ind-estado' => 'aceptado',
                'respuesta-xml' => base64_encode($mensajeXml),
            ], 200),
            "https://api-sandbox.test/recepcion/v1/recepcion/{$stuck->clave}" => Http::response([
                'clave' => $stuck->clave,
                'ind-estado' => 'procesando',
            ], 200),
        ]);

        $job = new ConsultarEstadoComprobanteJob($comprobante->id, $empresa->id);
        $job->handle();

        $comprobante->refresh();
        $this->assertSame('aceptado', $comprobante->estado);
        $this->assertSame($mensajeXml, $comprobante->respuesta_hacienda_xml);
        $this->assertSame(1, $comprobante->consultas_estado_count);
        Queue::assertPushedOn('hacienda', ProcesarRespuestaHaciendaJob::class);

        // Verificar fin del bucle infinito: comprobante en 'procesando' al límite MAX_POLL_ATTEMPTS pasa a 'error' sin re-dispatch
        (new ConsultarEstadoComprobanteJob($stuck->id, $empresa->id))->handle();

        $stuck->refresh();
        $this->assertSame('error', $stuck->estado);
        $this->assertSame(ConsultarEstadoComprobanteJob::MAX_POLL_ATTEMPTS, $stuck->consultas_estado_count);
        Queue::assertNotPushed(ConsultarEstadoComprobanteJob::class);
    }

    #[Test]
    public function consecutivo_fe_service_marca_agotado_al_llegar_al_tope_y_bloquea_reset_hacia_atras(): void
    {
        $empresa = $this->createEmpresa();
        $sucursal = $this->createSucursal($empresa);
        $service = new ConsecutivoFeService();

        $consecutivo = ConsecutivoFe::createForTenant($empresa->id, [
            'sucursal_id' => $sucursal->id,
            'tipo_comprobante' => '01',
            'prefijo' => '0010000101',
            'consecutivo_actual' => ConsecutivoFeService::MAX_CONSECUTIVO_DGT,
            'consecutivo_inicial' => 1,
            'consecutivo_final' => ConsecutivoFeService::MAX_CONSECUTIVO_DGT,
            'activo' => true,
            'estado' => ConsecutivoFe::ESTADO_ACTIVO,
            'eliminado' => false,
        ]);

        // Emitir el último consecutivo permitido (9999999999) → auto-marca Agotado
        $emitido = $service->obtenerSiguiente($empresa->id, [
            'tipo_comprobante' => '01',
            'sucursal_id' => $sucursal->id,
        ]);

        $this->assertSame('00100001019999999999', $emitido['consecutivo_completo']);
        $this->assertSame(ConsecutivoFe::ESTADO_AGOTADO, $consecutivo->fresh()->estado);
        $this->assertFalse((bool) $consecutivo->fresh()->activo);

        // El siguiente intento debe fallar porque ya está agotado
        $this->expectException(BusinessException::class);
        $service->obtenerSiguiente($empresa->id, [
            'tipo_comprobante' => '01',
            'sucursal_id' => $sucursal->id,
        ]);
    }

    #[Test]
    public function consecutivo_resetear_rechaza_retroceso_por_debajo_del_actual(): void
    {
        $empresa = $this->createEmpresa();
        $sucursal = $this->createSucursal($empresa);
        $service = new ConsecutivoFeService();

        $consecutivo = ConsecutivoFe::createForTenant($empresa->id, [
            'sucursal_id' => $sucursal->id,
            'tipo_comprobante' => '01',
            'prefijo' => '0010000101',
            'consecutivo_actual' => 250,
            'consecutivo_inicial' => 1,
            'activo' => true,
            'estado' => ConsecutivoFe::ESTADO_ACTIVO,
            'eliminado' => false,
        ]);

        $this->expectException(BusinessException::class);
        $this->expectExceptionMessage('No se permite retroceder el consecutivo');

        $service->resetear($consecutivo, 100);
    }

    #[Test]
    public function anular_comprobante_usa_clave_de_50_digitos_y_es_idempotente_contra_nc_duplicada(): void
    {
        Queue::fake();

        $empresa = $this->createEmpresa(['num_identificacion_dgt' => '3101123456']);
        $this->createSucursal($empresa);
        $certificado = FeCertificadoDigital::factory()->create([
            'empresa_id' => $empresa->id,
            'activo' => true,
        ]);

        $claveOriginal = '50609122600310112345600100001010000000007112345678';
        $original = ComprobanteElectronicoFe::createForTenant($empresa->id, [
            'tipo_documento' => '01',
            'clave' => $claveOriginal,
            'consecutivo' => '00100001010000000007',
            'fecha_emision' => Carbon::now(),
            'condicion_venta' => '01',
            'medio_pago' => '01',
            'moneda' => 'CRC',
            'tipo_cambio' => 1.0,
            'estado' => 'aceptado',
            'situacion' => '1',
        ]);

        FeLineaDetalle::factory()->create([
            'comprobante_id' => $original->id,
        ]);

        $service = new ComprobanteElectronicoService();
        $notaCredito = $service->anular($original, 'Error de facturación', $certificado->id);

        // Referencia debe contener la CLAVE de 50 dígitos (NO el consecutivo de 20 dígitos)
        $ref = FeInformacionReferencia::where('comprobante_id', $notaCredito->id)->first();
        $this->assertNotNull($ref);
        $this->assertSame($claveOriginal, $ref->numero);
        $this->assertSame(50, strlen($ref->numero));
        $this->assertSame(20, strlen($notaCredito->consecutivo));
        $this->assertSame('506', substr($notaCredito->clave, 0, 3));

        // Segundo intento de anular el mismo comprobante → 409 HaciendaException (idempotente)
        $this->expectException(HaciendaException::class);
        $this->expectExceptionMessage('ya cuenta con una nota de crédito');
        $service->anular($original, 'Intento duplicado', $certificado->id);
    }
}
