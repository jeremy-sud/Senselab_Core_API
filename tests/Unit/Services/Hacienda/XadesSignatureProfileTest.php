<?php

declare(strict_types=1);

namespace Tests\Unit\Services\Hacienda;

use App\Exceptions\HaciendaException;
use App\Services\Hacienda\Xml\FirmaDigitalService;
use App\Services\Hacienda\Xml\XadesEpesSigner;
use App\Services\Hacienda\Xml\XadesSignatureProfile;
use Illuminate\Support\Facades\Config;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class XadesSignatureProfileTest extends TestCase
{
    private string $privateKeyPem = '';
    private string $certificatePem = '';

    protected function setUp(): void
    {
        parent::setUp();

        Config::set('hacienda.xades.crypto_profile', XadesSignatureProfile::DEFAULT_PROFILE);
        Config::set('hacienda.xades.allowed_signature_methods', [
            XadesSignatureProfile::SIGNATURE_RSA_SHA256,
            XadesSignatureProfile::SIGNATURE_RSA_SHA384,
            XadesSignatureProfile::SIGNATURE_RSA_SHA512,
        ]);
        Config::set('hacienda.xades.allowed_digest_methods', [
            XadesSignatureProfile::DIGEST_SHA256,
            XadesSignatureProfile::DIGEST_SHA384,
            XadesSignatureProfile::DIGEST_SHA512,
        ]);

        $this->generateSelfSignedCert();
    }

    #[Test]
    public function resuelve_perfil_hacienda_v44_y_perfiles_alternos_desde_config(): void
    {
        $default = XadesSignatureProfile::fromConfig();
        $this->assertSame(XadesSignatureProfile::DEFAULT_PROFILE, $default->name);
        $this->assertSame(XadesSignatureProfile::SIGNATURE_RSA_SHA256, $default->signatureMethodUri);
        $this->assertSame(XadesSignatureProfile::DIGEST_SHA256, $default->digestMethodUri);
        $this->assertSame(XadesSignatureProfile::DIGEST_SHA256, $default->policyDigestMethodUri);
        $this->assertSame(XadesSignatureProfile::C14N_EXC, $default->canonicalizationMethodUri);
        $this->assertSame(XadesSignatureProfile::TRANSFORM_ENVELOPED, $default->envelopedTransformUri);
        $this->assertSame(XadesSignatureProfile::TYPE_SIGNED_PROPERTIES, $default->signedPropertiesTypeUri);
        $this->assertSame('sha256', $default->phpHashAlgorithm);
        $this->assertSame(OPENSSL_ALGO_SHA256, $default->opensslSignatureAlgorithm);

        $sha384 = XadesSignatureProfile::fromConfig('rsa_sha384');
        $this->assertSame('rsa_sha384', $sha384->name);
        $this->assertSame(XadesSignatureProfile::SIGNATURE_RSA_SHA384, $sha384->signatureMethodUri);
        $this->assertSame(XadesSignatureProfile::DIGEST_SHA384, $sha384->digestMethodUri);
        $this->assertSame('sha384', $sha384->phpHashAlgorithm);
        $this->assertSame(OPENSSL_ALGO_SHA384, $sha384->opensslSignatureAlgorithm);

        $sha512 = XadesSignatureProfile::fromConfig('rsa_sha512');
        $this->assertSame(XadesSignatureProfile::SIGNATURE_RSA_SHA512, $sha512->signatureMethodUri);
        $this->assertSame(XadesSignatureProfile::DIGEST_SHA512, $sha512->digestMethodUri);
        $this->assertSame('sha512', $sha512->phpHashAlgorithm);
        $this->assertSame(OPENSSL_ALGO_SHA512, $sha512->opensslSignatureAlgorithm);

        // Fallback seguro cuando profiles está vacío y se pide el perfil por defecto
        Config::set('hacienda.xades.crypto_profile', '   ');
        Config::set('hacienda.xades.profiles', []);
        $fallback = XadesSignatureProfile::fromConfig();
        $this->assertSame(XadesSignatureProfile::DEFAULT_PROFILE, $fallback->name);
    }

    #[Test]
    public function rechaza_perfiles_inexistentes_invalidos_y_algoritmos_debiles(): void
    {
        $this->assertTrue(XadesSignatureProfile::isWeakAlgorithmUri(''));
        $this->assertTrue(XadesSignatureProfile::isWeakAlgorithmUri('http://www.w3.org/2000/09/xmldsig#sha1'));
        $this->assertTrue(XadesSignatureProfile::isWeakAlgorithmUri('http://www.w3.org/2000/09/xmldsig#rsa-sha1'));
        $this->assertTrue(XadesSignatureProfile::isWeakAlgorithmUri('http://www.w3.org/2001/04/xmlenc#ripemd160'));
        $this->assertFalse(XadesSignatureProfile::isWeakAlgorithmUri(XadesSignatureProfile::SIGNATURE_RSA_SHA256));

        $invalidCases = [
            fn () => XadesSignatureProfile::fromConfig('perfil_inexistente'),
            fn () => $this->buildProfile(['name' => '  ']),
            fn () => $this->buildProfile(['signatureMethodUri' => 'http://www.w3.org/2000/09/xmldsig#rsa-sha1']),
            fn () => $this->buildProfile(['digestMethodUri' => 'http://www.w3.org/2000/09/xmldsig#sha1']),
            fn () => $this->buildProfile(['phpHashAlgorithm' => 'sha1']),
            fn () => $this->buildProfile(['phpHashAlgorithm' => 'algoritmo_inexistente_xyz']),
            fn () => $this->buildProfile(['opensslSignatureAlgorithm' => OPENSSL_ALGO_SHA1]),
            fn () => $this->buildProfile(['opensslSignatureAlgorithm' => 'md5']),
            fn () => $this->buildProfile(['opensslSignatureAlgorithm' => '   ']),
        ];

        foreach ($invalidCases as $idx => $factory) {
            try {
                $factory();
                $this->fail("El caso inválido #{$idx} debió lanzar HaciendaException.");
            } catch (HaciendaException $e) {
                $this->assertNotEmpty($e->getMessage());
            }
        }
    }

    #[Test]
    public function filtra_listas_blancas_eliminando_algoritmos_debiles_y_con_fallback_seguro(): void
    {
        Config::set('hacienda.xades.allowed_signature_methods', [
            'http://www.w3.org/2000/09/xmldsig#rsa-sha1',
            '',
            123,
            XadesSignatureProfile::SIGNATURE_RSA_SHA256,
            XadesSignatureProfile::SIGNATURE_RSA_SHA256,
        ]);
        $this->assertSame(
            [XadesSignatureProfile::SIGNATURE_RSA_SHA256],
            XadesSignatureProfile::allowedSignatureMethodsFromConfig()
        );

        Config::set('hacienda.xades.allowed_signature_methods', ['http://www.w3.org/2000/09/xmldsig#rsa-sha1']);
        $this->assertCount(3, XadesSignatureProfile::allowedSignatureMethodsFromConfig());

        Config::set('hacienda.xades.allowed_digest_methods', 'invalid');
        $this->assertCount(3, XadesSignatureProfile::allowedDigestMethodsFromConfig());
    }

    #[Test]
    public function firma_digital_service_y_xades_signer_soportan_perfil_inyectado_y_bloquean_downgrade(): void
    {
        $profile512 = XadesSignatureProfile::fromConfig('rsa_sha512');
        $signer = (new XadesEpesSigner())->withProfile($profile512);
        $this->assertSame('rsa_sha512', $signer->getProfile()->name);

        $xmlSigned = $signer->sign($this->sampleXml(), $this->privateKeyPem, $this->certificatePem);

        $verifier = new FirmaDigitalService($profile512);
        $this->assertSame('rsa_sha512', $verifier->getSignatureProfile()->name);
        $this->assertTrue($verifier->verificarFirma($xmlSigned));

        // SignatureMethod manipulado a SHA-1 -> false
        $badSigXml = str_replace(
            XadesSignatureProfile::SIGNATURE_RSA_SHA512,
            'http://www.w3.org/2000/09/xmldsig#rsa-sha1',
            $xmlSigned
        );
        $this->assertFalse($verifier->verificarFirma($badSigXml));

        // DigestMethod manipulado a SHA-1 -> false
        $badDigestXml = str_replace(
            XadesSignatureProfile::DIGEST_SHA512,
            'http://www.w3.org/2000/09/xmldsig#sha1',
            $xmlSigned
        );
        $this->assertFalse($verifier->verificarFirma($badDigestXml));

        // Sin SignatureMethod -> false
        $noSigMethodXml = preg_replace('/<ds:SignatureMethod[^>]*\/>/', '', $xmlSigned);
        $this->assertIsString($noSigMethodXml);
        $this->assertFalse($verifier->verificarFirma($noSigMethodXml));
    }

    /**
     * @param array<string, mixed> $overrides
     */
    private function buildProfile(array $overrides): XadesSignatureProfile
    {
        $defaults = [
            'name' => 'custom_test',
            'signatureMethodUri' => XadesSignatureProfile::SIGNATURE_RSA_SHA256,
            'digestMethodUri' => XadesSignatureProfile::DIGEST_SHA256,
            'policyDigestMethodUri' => XadesSignatureProfile::DIGEST_SHA256,
            'canonicalizationMethodUri' => XadesSignatureProfile::C14N_EXC,
            'envelopedTransformUri' => XadesSignatureProfile::TRANSFORM_ENVELOPED,
            'signedPropertiesTypeUri' => XadesSignatureProfile::TYPE_SIGNED_PROPERTIES,
            'phpHashAlgorithm' => 'sha256',
            'opensslSignatureAlgorithm' => OPENSSL_ALGO_SHA256,
        ];

        $merged = array_merge($defaults, $overrides);

        return new XadesSignatureProfile(
            name: (string) $merged['name'],
            signatureMethodUri: (string) $merged['signatureMethodUri'],
            digestMethodUri: (string) $merged['digestMethodUri'],
            policyDigestMethodUri: (string) $merged['policyDigestMethodUri'],
            canonicalizationMethodUri: (string) $merged['canonicalizationMethodUri'],
            envelopedTransformUri: (string) $merged['envelopedTransformUri'],
            signedPropertiesTypeUri: (string) $merged['signedPropertiesTypeUri'],
            phpHashAlgorithm: (string) $merged['phpHashAlgorithm'],
            opensslSignatureAlgorithm: is_int($merged['opensslSignatureAlgorithm'])
                ? $merged['opensslSignatureAlgorithm']
                : (string) $merged['opensslSignatureAlgorithm'],
        );
    }

    private function generateSelfSignedCert(): void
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
            'organizationName' => 'Senselab Unit Test S.A.',
            'commonName' => 'XAdES Profile Unit',
        ], $pkey, $config);
        $this->assertNotFalse($csr);

        $x509 = openssl_csr_sign($csr, null, $pkey, 365, $config);
        $this->assertNotFalse($x509);

        openssl_pkey_export($pkey, $this->privateKeyPem);
        openssl_x509_export($x509, $this->certificatePem);
    }

    private function sampleXml(): string
    {
        return '<?xml version="1.0" encoding="UTF-8"?>'
            . '<FacturaElectronica xmlns="https://cdn.comprobanteselectronicos.go.cr/xml-schemas/v4.4/facturaElectronica">'
            . '<Clave>50627122600310112345600100001010000000001112345678</Clave>'
            . '<ProveedorSistemas>3101123456</ProveedorSistemas>'
            . '</FacturaElectronica>';
    }
}
