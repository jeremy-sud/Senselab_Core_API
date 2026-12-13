<?php

namespace Tests\Unit\Services\Hacienda;

use App\Exceptions\HaciendaException;
use App\Models\ComprobanteElectronicoFe;
use App\Models\Empresa;
use App\Models\FeDetalleSurtido;
use App\Models\FeInformacionReferencia;
use App\Models\FeLineaDescuento;
use App\Models\FeLineaDetalle;
use App\Models\FeLineaImpuesto;
use App\Models\FeMedioPago;
use App\Models\FeOtroCargo;
use App\Models\FeSurtidoImpuesto;
use App\Services\Hacienda\ClaveNumericaGenerator;
use App\Services\Hacienda\Xml\FirmaDigitalService;
use App\Services\Hacienda\Xml\XadesEpesSigner;
use App\Services\Hacienda\Xml\XmlComprobanteBuilder;
use Carbon\Carbon;
use DOMDocument;
use DOMXPath;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * FASE 47 — Suite de cumplimiento estricto XSD v4.4 oficial + Firma XAdES-EPES + Detección de alteración
 */
class HaciendaV44XsdComplianceTest extends TestCase
{
    use RefreshDatabase;

    protected XmlComprobanteBuilder $builder;
    protected XadesEpesSigner $signer;
    protected FirmaDigitalService $verifier;
    protected Empresa $empresa;
    protected string $privateKeyPem = '';
    protected string $certificatePem = '';

    protected function setUp(): void
    {
        parent::setUp();

        $this->builder = new XmlComprobanteBuilder();
        $this->signer = new XadesEpesSigner();
        $this->verifier = new FirmaDigitalService();

        $this->empresa = Empresa::factory()->create([
            'razon_social' => 'Senselab Tecnología S.A.',
            'nombre_comercial' => 'Senselab CR',
            'num_identificacion_dgt' => '3101123456',
            'tipo_identificacion' => '02',
            'actividad_economica_principal' => '620100',
            'proveedor_sistemas' => '3101123456',
            'email' => 'facturacion@senselab.cr',
            'telefono' => '22223333',
            'provincia' => '1',
            'canton' => '01',
            'distrito' => '01',
            'barrio' => 'Barrio Escalante',
            'direccion' => 'San José, Montes de Oca, 100m este de la Iglesia',
        ]);

        $this->generarCertificadoPrueba();
    }

    protected function generarCertificadoPrueba(): void
    {
        $config = [
            'digest_alg' => 'sha256',
            'private_key_bits' => 2048,
            'private_key_type' => OPENSSL_KEYTYPE_RSA,
        ];

        $pkey = openssl_pkey_new($config);
        $this->assertNotFalse($pkey);

        $csr = openssl_csr_new([
            'countryName' => 'CR',
            'organizationName' => 'Senselab, S.A.',
            'organizationalUnitName' => 'FE\\V44',
            'commonName' => 'Certificado Prueba XAdES',
        ], $pkey, $config);
        $this->assertNotFalse($csr);

        $x509 = openssl_csr_sign($csr, null, $pkey, 365, $config, 987654321);
        $this->assertNotFalse($x509);

        openssl_pkey_export($pkey, $this->privateKeyPem);
        openssl_x509_export($x509, $this->certificatePem);
    }

    protected function crearClaveOficial(string $consecutivo): string
    {
        return (new ClaveNumericaGenerator())->generar(
            Carbon::parse('2026-12-01 10:00:00', 'America/Costa_Rica'),
            '3101123456',
            $consecutivo,
            '1'
        );
    }

    /**
     * Construir comprobante base válido para un tipo dado
     */
    protected function crearComprobanteTipo(string $tipo, array $overrides = []): ComprobanteElectronicoFe
    {
        $seq = str_pad((string) random_int(1, 999999), 10, '0', STR_PAD_LEFT);
        $consecutivo = "00100001{$tipo}{$seq}";
        $clave = $this->crearClaveOficial($consecutivo);

        return ComprobanteElectronicoFe::createForTenant($this->empresa->id, array_merge([
            'tipo_documento' => $tipo,
            'clave' => $clave,
            'consecutivo' => $consecutivo,
            'fecha_emision' => Carbon::parse('2026-12-01 10:30:00', 'America/Costa_Rica'),
            'condicion_venta' => $tipo === '10' ? '11' : '01',
            'medio_pago' => '01',
            'codigo_actividad_receptor' => in_array($tipo, ['01', '02', '03', '08'], true) ? '620100' : null,
            'receptor_nombre' => 'Cliente Corporativo S.A.',
            'receptor_tipo_identificacion' => $tipo === '09' ? '05' : '02',
            'receptor_numero_identificacion' => $tipo === '09' ? 'US-99887766' : '3101999888',
            'receptor_email' => 'cliente@ejemplo.cr',
            'receptor_otras_senas_extranjero' => $tipo === '09' ? '123 Main Street, Miami, FL' : null,
            'moneda' => $tipo === '09' ? 'USD' : 'CRC',
            'tipo_cambio' => $tipo === '09' ? 515.25000 : 1.00000,
            'total_servicios_gravados' => 10000.00000,
            'total_gravado' => 10000.00000,
            'total_exento' => 0.00000,
            'total_venta' => 10000.00000,
            'total_descuentos' => 0.00000,
            'total_venta_neta' => 10000.00000,
            'total_impuesto' => $tipo === '09' ? 0.00000 : 1300.00000,
            'total_comprobante' => $tipo === '09' ? 10000.00000 : 11300.00000,
            'estado' => 'pendiente',
            'situacion' => '1',
        ], $overrides));
    }

    #[Test]
    public function todos_los_7_tipos_de_comprobante_v44_pasan_xsd_oficial_y_firma_xades_epes(): void
    {
        $tipos = ['01', '02', '03', '04', '08', '09', '10'];

        foreach ($tipos as $tipo) {
            $comprobante = $this->crearComprobanteTipo($tipo);

            $linea = FeLineaDetalle::factory()->create([
                'comprobante_id' => $comprobante->id,
                'numero_linea' => 1,
                'codigo_cabys' => '8523102100000',
                'partida_arancelaria' => $tipo === '09' ? '852349100000' : null,
                'cantidad' => 1.000,
                'unidad_medida' => 'Sp',
                'detalle' => "Servicio de prueba tipo {$tipo}",
                'precio_unitario' => 10000.00000,
                'monto_total' => 10000.00000,
                'monto_descuento' => 0.00000,
                'subtotal' => 10000.00000,
                'base_imponible' => 10000.00000,
                'impuesto_codigo' => '01',
                'impuesto_codigo_tarifa' => $tipo === '09' ? '01' : '08',
                'impuesto_tarifa' => $tipo === '09' ? 0.00 : 13.00,
                'impuesto_monto' => $tipo === '09' ? 0.00000 : 1300.00000,
                'impuesto_neto' => $tipo === '09' ? 0.00000 : 1300.00000,
                'impuesto_asumido_emisor_fabrica' => 0.00000,
                'monto_total_linea' => $tipo === '09' ? 10000.00000 : 11300.00000,
            ]);

            // FEC (08), NC (03), ND (02) y REP (10) llevan InformacionReferencia
            if (in_array($tipo, ['02', '03', '08', '10'], true)) {
                FeInformacionReferencia::factory()->create([
                    'comprobante_id' => $comprobante->id,
                    'tipo_doc' => '01',
                    'numero' => $this->crearClaveOficial('00100001010000000099'),
                    'fecha_emision' => '2026-11-15 09:00:00',
                    'codigo' => $tipo === '10' ? '04' : '01',
                    'razon' => "Referencia oficial para tipo {$tipo}",
                ]);
            }

            // 1. Construir XML con validación XSD estricta activada
            $xmlUnsigned = $this->builder->build($comprobante, true);
            $this->assertNotEmpty($xmlUnsigned, "XML vacío para tipo {$tipo}");

            // Verificar orden XSD: ProveedorSistemas SIEMPRE en posición #2 tras Clave
            $dom = new DOMDocument();
            $dom->loadXML($xmlUnsigned, LIBXML_NONET);
            $children = [];
            foreach ($dom->documentElement->childNodes as $node) {
                if ($node->nodeType === XML_ELEMENT_NODE) {
                    $children[] = $node->localName;
                }
            }
            $this->assertSame('Clave', $children[0], "Tipo {$tipo}: primer nodo debe ser Clave");
            $this->assertSame('ProveedorSistemas', $children[1], "Tipo {$tipo}: segundo nodo debe ser ProveedorSistemas");

            // 2. Firmar con XAdES-EPES
            $xmlSigned = $this->signer->sign($xmlUnsigned, $this->privateKeyPem, $this->certificatePem);

            // 3. Validar XML FIRMADO contra XSD oficial v4.4 con ZERO errores (exige ds:Signature)
            $this->builder->validarXmlStringContraXsd($xmlSigned, $tipo, true);

            // 4. Verificar criptográficamente TODAS las referencias + RSA-SHA256
            $this->assertTrue(
                $this->verifier->verificarFirma($xmlSigned),
                "La verificación XAdES-EPES con validateReference() falló para tipo {$tipo}"
            );
        }
    }

    #[Test]
    public function factura_completa_con_exoneracion_descuentos_surtidos_y_otros_cargos_pasa_xsd_oficial(): void
    {
        $comprobante = $this->crearComprobanteTipo('01', [
            'total_servicios_gravados' => 20000.00000,
            'total_servicios_exonerados' => 5000.00000,
            'total_gravado' => 20000.00000,
            'total_exonerado' => 5000.00000,
            'total_venta' => 25000.00000,
            'total_descuentos' => 1500.00000,
            'total_venta_neta' => 23500.00000,
            'total_impuesto' => 1300.00000,
            'total_otros_cargos' => 1000.00000,
            'total_comprobante' => 25800.00000,
        ]);

        $linea = FeLineaDetalle::factory()->create([
            'comprobante_id' => $comprobante->id,
            'numero_linea' => 1,
            'codigo_cabys' => '8523102100000',
            'cantidad' => 2.500,
            'unidad_medida' => 'Unid',
            'detalle' => 'Paquete de sensores & soporte <Pro>',
            'precio_unitario' => 10000.00000,
            'monto_total' => 25000.00000,
            'monto_descuento' => 0.00000,
            'subtotal' => 23500.00000,
            'base_imponible' => 23500.00000,
            'impuesto_monto' => 0.00000,
            'impuesto_asumido_emisor_fabrica' => 0.00000,
            'monto_total_linea' => 24800.00000,
        ]);

        // Múltiples descuentos normalizados
        FeLineaDescuento::factory()->create([
            'linea_detalle_id' => $linea->id,
            'orden' => 1,
            'monto_descuento' => 1000.00000,
            'codigo_descuento' => '07',
            'naturaleza_descuento' => 'Descuento comercial',
        ]);
        FeLineaDescuento::factory()->create([
            'linea_detalle_id' => $linea->id,
            'orden' => 2,
            'monto_descuento' => 500.00000,
            'codigo_descuento' => '04',
            'naturaleza_descuento' => 'Pronto pago',
        ]);

        // Impuesto con exoneración parcial (bruto 2600 - exonerado 1300 = neto 1300 en TotalMontoImpuesto)
        FeLineaImpuesto::factory()->create([
            'linea_detalle_id' => $linea->id,
            'codigo' => '01',
            'codigo_tarifa_iva' => '08',
            'tarifa' => 13.00,
            'monto' => 2600.00000,
            'exoneracion_tipo_documento' => '01',
            'exoneracion_numero_documento' => 'AL-00123456-26',
            'exoneracion_nombre_institucion' => '01',
            'exoneracion_fecha_emision' => '2026-01-15 00:00:00',
            'exoneracion_tarifa_exonerada' => 6.50,
            'exoneracion_monto' => 1300.00000,
        ]);

        // Surtido v4.4
        $surtido = FeDetalleSurtido::factory()->create([
            'linea_detalle_id' => $linea->id,
            'numero_linea_surtido' => 1,
            'codigo_cabys_surtido' => '8523102100000',
            'cantidad_surtido' => 1.000,
            'unidad_medida_surtido' => 'Unid',
            'detalle_surtido' => 'Componente A',
            'precio_unitario_surtido' => 10000.00000,
            'monto_total_surtido' => 10000.00000,
            'monto_descuento_surtido' => 500.00000,
            'subtotal_surtido' => 9500.00000,
        ]);
        FeSurtidoImpuesto::factory()->create([
            'detalle_surtido_id' => $surtido->id,
            'codigo' => '01',
            'codigo_tarifa_iva' => '08',
            'tarifa' => 13.00,
            'monto' => 1235.00000,
        ]);

        // Otros cargos
        FeOtroCargo::factory()->create([
            'comprobante_id' => $comprobante->id,
            'tipo_documento_oc' => '06',
            'detalle' => 'Flete asegurado',
            'monto_cargo' => 1000.00000,
        ]);

        // Medios de pago múltiples
        FeMedioPago::factory()->create([
            'comprobante_id' => $comprobante->id,
            'tipo_medio_pago' => '04',
            'total_medio_pago' => 15800.00000,
        ]);
        FeMedioPago::factory()->create([
            'comprobante_id' => $comprobante->id,
            'tipo_medio_pago' => '06',
            'total_medio_pago' => 10000.00000,
        ]);

        $xmlUnsigned = $this->builder->build($comprobante, true);
        $xmlSigned = $this->signer->sign($xmlUnsigned, $this->privateKeyPem, $this->certificatePem);

        // Validar XSD completo con firma
        $this->builder->validarXmlStringContraXsd($xmlSigned, '01', true);

        // Etiquetas críticas v4.4 verificadas
        $this->assertStringContainsString('<TarifaExonerada>6.50</TarifaExonerada>', $xmlSigned);
        $this->assertStringNotContainsString('<tarifaexonerada>', $xmlSigned);
        // TotalMontoImpuesto neto = 2600 - 1300 = 1300.00000 (restó exoneracion_monto)
        $this->assertStringContainsString('<TotalMontoImpuesto>1300.00000</TotalMontoImpuesto>', $xmlSigned);
        // Sin doble escape de entidades XML
        $this->assertStringContainsString('Paquete de sensores &amp; soporte &lt;Pro&gt;', $xmlSigned);
        $this->assertStringNotContainsString('&amp;amp;', $xmlSigned);
        // Política oficial MH-DGT-RES-0027-2024 (44 chars Base64 de SHA-256 binario)
        $signedDom = new DOMDocument();
        $signedDom->loadXML($xmlSigned, LIBXML_NONET);
        $xp = new DOMXPath($signedDom);
        $xp->registerNamespace('ds', 'http://www.w3.org/2000/09/xmldsig#');
        $xp->registerNamespace('xades', 'http://uri.etsi.org/01903/v1.3.2#');
        $policyHashValue = trim((string) $xp->evaluate('string(//xades:SigPolicyHash/ds:DigestValue)'));
        $this->assertSame('DWxin1xWOeI8OuWQXazh4VjLWAaCLAA954em7DMh0h8=', $policyHashValue);
        $this->assertSame(44, strlen($policyHashValue));
        // Escape RFC 4514 sin doble escape de barra invertida en IssuerDN
        $issuerName = (string) $xp->evaluate('string(//xades:IssuerSerial/ds:X509IssuerName)');
        $this->assertStringContainsString('OU=FE\\\\V44,O=Senselab\\, S.A.', $issuerName);
        $this->assertTrue($this->verifier->verificarFirma($xmlSigned));
    }

    #[Test]
    public function verificar_firma_rechaza_alteracion_de_un_byte_en_total_comprobante_o_signed_properties(): void
    {
        $comprobante = $this->crearComprobanteTipo('01');
        FeLineaDetalle::factory()->create([
            'comprobante_id' => $comprobante->id,
            'numero_linea' => 1,
            'codigo_cabys' => '8523102100000',
            'cantidad' => 1.000,
            'unidad_medida' => 'Sp',
            'detalle' => 'Servicio consultoría',
            'precio_unitario' => 10000.00000,
            'monto_total' => 10000.00000,
            'monto_descuento' => 0.00000,
            'subtotal' => 10000.00000,
            'base_imponible' => 10000.00000,
            'impuesto_codigo' => '01',
            'impuesto_codigo_tarifa' => '08',
            'impuesto_tarifa' => 13.00,
            'impuesto_monto' => 1300.00000,
            'impuesto_neto' => 1300.00000,
            'monto_total_linea' => 11300.00000,
        ]);

        $xmlSigned = $this->signer->sign(
            $this->builder->build($comprobante, true),
            $this->privateKeyPem,
            $this->certificatePem
        );

        // Intacto → válido
        $this->assertTrue($this->verifier->verificarFirma($xmlSigned));

        // Alterar 1 byte en <TotalComprobante> → debe RECHAZAR (false)
        $xmlAlterado = str_replace('<TotalComprobante>11300.00000</TotalComprobante>', '<TotalComprobante>11300.00001</TotalComprobante>', $xmlSigned);
        $this->assertNotSame($xmlSigned, $xmlAlterado);
        $this->assertFalse($this->verifier->verificarFirma($xmlAlterado));

        // Alterar 1 byte en <xades:SignedProperties> → debe RECHAZAR (false)
        $propsAlterado = str_replace('<xades:MimeType>text/xml</xades:MimeType>', '<xades:MimeType>text/plain</xades:MimeType>', $xmlSigned);
        $this->assertNotSame($xmlSigned, $propsAlterado);
        $this->assertFalse($this->verifier->verificarFirma($propsAlterado));
    }

    #[Test]
    public function xml_invalido_para_xsd_lanza_hacienda_exception_antes_de_firmar(): void
    {
        $comprobante = $this->crearComprobanteTipo('01', [
            'clave' => 'CLAVE-INVALIDA-NO-50-DIGITOS',
        ]);
        FeLineaDetalle::factory()->create([
            'comprobante_id' => $comprobante->id,
            'codigo_cabys' => '8523102100000',
        ]);

        $this->expectException(HaciendaException::class);
        $this->expectExceptionMessage('no cumple el esquema XSD v4.4');

        $this->builder->build($comprobante, true);
    }
}
