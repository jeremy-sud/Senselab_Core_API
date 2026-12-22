<?php

declare(strict_types=1);

namespace Tests\Feature\Security;

use App\Exceptions\BusinessException;
use App\Exceptions\HaciendaException;
use App\Services\Auth\AppleOAuthService;
use App\Services\EncryptionService;
use App\Services\Hacienda\Xml\FirmaDigitalService;
use App\Services\Hacienda\Xml\XadesEpesSigner;
use App\Services\Hacienda\Xml\XadesSignatureProfile;
use DOMDocument;
use DOMElement;
use DOMXPath;
use Firebase\JWT\JWT;
use Illuminate\Encryption\Encrypter;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\Test;
use RobRichards\XMLSecLibs\XMLSecurityDSig;
use RuntimeException;
use Tests\TestCase;

class CryptoAgilityTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Cache::forget(AppleOAuthService::JWKS_CACHE_KEY);
        EncryptionService::resetEncrypter();
        Config::set('app.cipher', 'AES-256-CBC');
        Config::set('encryption.cipher', 'AES-256-CBC');
        Config::set('encryption.allowed_ciphers', ['AES-256-CBC', 'AES-256-GCM']);
        Config::set('encryption.enabled', true);
        Config::set('encryption.options.support_key_rotation', true);
        Config::set('services.apple.allowed_algorithms', ['RS256', 'ES256']);
        Config::set('hacienda.xades.crypto_profile', XadesSignatureProfile::DEFAULT_PROFILE);
    }

    protected function tearDown(): void
    {
        EncryptionService::resetEncrypter();
        parent::tearDown();
    }

    // =========================================================================
    // 1. POLÍTICA MÍNIMA AES-256 (config/encryption.php, EncryptionService, EncryptsAttributes)
    // =========================================================================

    #[Test]
    public function configuracion_de_encriptacion_fija_piso_minimo_aes_256(): void
    {
        $allowed = config('encryption.allowed_ciphers');

        $this->assertSame('AES-256-CBC', config('encryption.cipher'));
        $this->assertIsArray($allowed);
        $this->assertContains('AES-256-CBC', $allowed);
        $this->assertContains('AES-256-GCM', $allowed);
        $this->assertNotContains('AES-128-CBC', $allowed);
        $this->assertNotContains('AES-128-GCM', $allowed);
    }

    #[Test]
    public function encryption_service_bloquea_aes_128_cbc_y_aes_128_gcm_en_tiempo_de_ejecucion(): void
    {
        $ciphertext = EncryptionService::encrypt('dato-sensible');
        $this->assertNotNull($ciphertext);

        Config::set('encryption.cipher', 'AES-128-CBC');
        try {
            EncryptionService::encrypt('nuevo-secreto');
            $this->fail('EncryptionService::encrypt debió rechazar AES-128-CBC.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('AES-128-CBC', $e->getMessage());
        }

        try {
            EncryptionService::decrypt($ciphertext);
            $this->fail('EncryptionService::decrypt debió rechazar AES-128-CBC.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('AES-128-CBC', $e->getMessage());
        }

        Config::set('encryption.cipher', 'AES-128-GCM');
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('AES-128-GCM');
        EncryptionService::encrypt('otro-secreto');
    }

    #[Test]
    public function encryption_service_rechaza_degradacion_en_app_cipher_incluso_si_allowed_ciphers_fue_alterado(): void
    {
        Config::set('encryption.allowed_ciphers', ['AES-128-CBC']);
        Config::set('app.cipher', 'AES-128-CBC');

        $this->assertSame(['AES-256-CBC', 'AES-256-GCM'], EncryptionService::getAllowedCiphers());

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('app.cipher');
        EncryptionService::encrypt('secreto-critico');
    }

    #[Test]
    public function encryption_service_acepta_aes_256_cbc_y_aes_256_gcm(): void
    {
        EncryptionService::assertSecureCipher('AES-256-CBC');
        EncryptionService::assertSecureCipher('aes-256-gcm');

        $encrypted = EncryptionService::encrypt('valor-protegido-256');
        $this->assertNotNull($encrypted);
        $this->assertSame('valor-protegido-256', EncryptionService::decrypt($encrypted));
    }

    #[Test]
    public function casts_nativos_encrypted_protegen_secretos_y_traits_muertos_fueron_retirados(): void
    {
        $this->assertFalse(trait_exists('App\\Traits\\EncryptsAttributes'));
        $this->assertFalse(trait_exists('App\\Traits\\HasEncryptedAttributes'));

        $webhook = new \App\Models\Webhook();
        $cuenta = new \App\Models\CuentaBancaria();
        $cert = new \App\Models\FeCertificadoDigital();
        $oauth = new \App\Models\FeOAuthToken();

        $this->assertSame('encrypted', $webhook->getCasts()['secret'] ?? null);
        $this->assertSame('encrypted', $cuenta->getCasts()['numero_cuenta'] ?? null);
        $this->assertSame('encrypted', $cuenta->getCasts()['iban'] ?? null);
        $this->assertSame('encrypted', $cert->getCasts()['password_encrypted'] ?? null);
        $this->assertSame('encrypted', $oauth->getCasts()['access_token'] ?? null);
        $this->assertSame('encrypted', $oauth->getCasts()['refresh_token'] ?? null);

        // Verificar que degradar cipher a AES-128-CBC en EncryptionService falla rápido
        Config::set('encryption.cipher', 'AES-128-CBC');
        $this->expectException(RuntimeException::class);
        EncryptionService::assertSecureCipher('AES-128-CBC');
    }

    #[Test]
    public function encryption_service_usa_efectivamente_aes_256_gcm_y_cbc_y_bloquea_encrypter_global_aes_128(): void
    {
        // 1. Verificar formato criptográfico real de AES-256-CBC (IV 16B, HMAC-SHA256 64 hex, sin tag)
        Config::set('encryption.cipher', 'AES-256-CBC');
        $cbcCiphertext = EncryptionService::encrypt('dato-cbc-256');
        $this->assertNotNull($cbcCiphertext);
        $cbcPayload = json_decode((string) base64_decode($cbcCiphertext, true), true);
        $this->assertIsArray($cbcPayload);
        $this->assertSame(16, strlen((string) base64_decode((string) $cbcPayload['iv'], true)));
        $this->assertSame('', $cbcPayload['tag'] ?? '');
        $this->assertSame(64, strlen((string) ($cbcPayload['mac'] ?? '')));

        // 2. Verificar formato criptográfico real de AES-256-GCM (nonce 12B, tag AEAD 16B, sin mac)
        Config::set('encryption.cipher', 'AES-256-GCM');
        $gcmCiphertext = EncryptionService::encrypt('dato-gcm-256');
        $this->assertNotNull($gcmCiphertext);
        $gcmPayload = json_decode((string) base64_decode($gcmCiphertext, true), true);
        $this->assertIsArray($gcmPayload);
        $this->assertSame(12, strlen((string) base64_decode((string) $gcmPayload['iv'], true)));
        $this->assertSame(16, strlen((string) base64_decode((string) $gcmPayload['tag'], true)));
        $this->assertSame('', $gcmPayload['mac'] ?? '');
        $this->assertSame('dato-gcm-256', EncryptionService::decrypt($gcmCiphertext));

        // 3. Retrocompatibilidad de lectura al migrar AES-256-CBC → AES-256-GCM (escrituras siguen siendo GCM)
        $this->assertSame('dato-cbc-256', EncryptionService::decrypt($cbcCiphertext));

        // 4. Override por campo en encryptFields() respeta AES-256-GCM y rechaza AES-128-CBC
        Config::set('encryption.cipher', 'AES-256-CBC');
        Config::set('encryption.models.App\\Models\\Usuario', [
            'document_number' => ['enabled' => true, 'algorithm' => 'AES-256-GCM'],
            'phone' => ['enabled' => true],
        ]);
        $encryptedFields = EncryptionService::encryptFields([
            'document_number' => '1-1234-5678',
            'phone' => '8888-9999',
        ], 'App\\Models\\Usuario');
        $docPayload = json_decode((string) base64_decode((string) $encryptedFields['document_number'], true), true);
        $this->assertIsArray($docPayload);
        $this->assertSame(16, strlen((string) base64_decode((string) $docPayload['tag'], true)));
        $decryptedFields = EncryptionService::decryptFields($encryptedFields, 'App\\Models\\Usuario');
        $this->assertSame('1-1234-5678', $decryptedFields['document_number']);
        $this->assertSame('8888-9999', $decryptedFields['phone']);

        // 5. El contenedor global app('encrypter') también rechaza AES-128-CBC fail-fast
        $originalAppKey = config('app.key');
        $originalAppCipher = config('app.cipher');
        try {
            Config::set('app.cipher', 'AES-128-CBC');
            Config::set('app.key', 'base64:' . base64_encode(random_bytes(16)));
            $this->app->forgetInstance('encrypter');

            $this->expectException(RuntimeException::class);
            $this->expectExceptionMessage('AES-128-CBC');
            app('encrypter');
        } finally {
            Config::set('app.key', $originalAppKey);
            Config::set('app.cipher', $originalAppCipher);
            $this->app->forgetInstance('encrypter');
        }
    }

    #[Test]
    public function encryption_service_mantiene_retrocompatibilidad_de_lectura_con_previous_keys_y_escribe_con_clave_actual_aes_256(): void
    {
        $originalKey = config('app.key');
        $originalPreviousKeys = config('app.previous_keys');

        $rawOldKey = random_bytes(32);
        $rawNewKey = random_bytes(32);
        $oldKeyConfig = 'base64:' . base64_encode($rawOldKey);
        $newKeyConfig = 'base64:' . base64_encode($rawNewKey);

        try {
            // Cifrar dato histórico con clave anterior (AES-256-CBC)
            $oldEncrypter = new Encrypter($rawOldKey, 'AES-256-CBC');
            $historicalCiphertext = $oldEncrypter->encrypt('dato-historico-v1');

            // Rotar a clave nueva dejando la anterior en app.previous_keys
            Config::set('app.key', $newKeyConfig);
            Config::set('app.previous_keys', [$oldKeyConfig]);
            Config::set('encryption.cipher', 'AES-256-GCM');
            EncryptionService::resetEncrypter();

            // Lectura retrocompatible del dato histórico (clave previa + CBC)
            $this->assertSame('dato-historico-v1', EncryptionService::decrypt($historicalCiphertext));

            // Toda nueva escritura usa estrictamente la clave actual y AES-256-GCM
            $freshCiphertext = EncryptionService::encrypt('dato-nuevo-v2');
            $this->assertNotNull($freshCiphertext);

            $freshPayload = json_decode((string) base64_decode($freshCiphertext, true), true);
            $this->assertIsArray($freshPayload);
            $this->assertSame(12, strlen((string) base64_decode((string) $freshPayload['iv'], true)));
            $this->assertSame(16, strlen((string) base64_decode((string) $freshPayload['tag'], true)));

            $newEncrypter = new Encrypter($rawNewKey, 'AES-256-GCM');
            $this->assertSame('dato-nuevo-v2', $newEncrypter->decrypt($freshCiphertext));

            // La clave vieja por sí sola NO puede descifrar las nuevas escrituras
            $oldGcmEncrypter = new Encrypter($rawOldKey, 'AES-256-GCM');
            $this->expectException(\Illuminate\Contracts\Encryption\DecryptException::class);
            $oldGcmEncrypter->decrypt($freshCiphertext);
        } finally {
            Config::set('app.key', $originalKey);
            Config::set('app.previous_keys', $originalPreviousKeys);
            EncryptionService::resetEncrypter();
        }
    }

    // =========================================================================
    // 2. AGILIDAD CRIPTOGRÁFICA EN APPLE OAUTH (config/services.php, AppleOAuthService)
    // =========================================================================

    #[Test]
    public function apple_allowed_algorithms_tiene_default_agil_bloquea_simetricos_y_soporta_alias_legado(): void
    {
        $service = app(AppleOAuthService::class);

        $this->assertSame(['RS256', 'ES256'], config('services.apple.allowed_algorithms'));
        $this->assertSame(['RS256', 'ES256'], $service->getAllowedAlgorithms());

        Config::set('services.apple.allowed_algorithms', ['none', 'HS256', 'hs384', 'HS512', 'HMAC-SHA256', 'dir', 'A256KW', 'RS256', 'ES256', 'EdDSA']);
        $this->assertSame(['RS256', 'ES256', 'EdDSA'], $service->getAllowedAlgorithms());

        Config::set('services.apple.allowed_algorithms', 'none, HS256, ES256 , RS256');
        $this->assertSame(['ES256', 'RS256'], $service->getAllowedAlgorithms());

        // Fallback retrocompatible a la clave previa services.apple.allowed_algs cuando allowed_algorithms es null
        Config::set('services.apple.allowed_algorithms', null);
        Config::set('services.apple.allowed_algs', ['ES256']);
        $this->assertSame(['ES256'], $service->getAllowedAlgorithms());
    }

    #[Test]
    public function apple_oauth_verifica_id_token_es256_respetando_alg_del_jwk(): void
    {
        Config::set('services.apple.client_id', 'com.scisenselab.service');
        Config::set('services.apple.allowed_algorithms', ['RS256', 'ES256']);

        $signed = $this->createSignedEs256AppleJwt([
            'iss' => AppleOAuthService::EXPECTED_ISSUER,
            'aud' => 'com.scisenselab.service',
            'exp' => time() + 3600,
            'sub' => 'apple-es256-sub-1',
            'email' => 'Crypto.Agile@Apple.com',
            'email_verified' => true,
        ], 'apple-ec-kid-1');

        Http::fake([
            AppleOAuthService::JWKS_URL => Http::response($signed['jwks'], 200),
        ]);

        $claims = app(AppleOAuthService::class)->verifyIdToken($signed['jwt']);

        $this->assertSame([
            'email' => 'crypto.agile@apple.com',
            'sub' => 'apple-es256-sub-1',
            'email_verified' => true,
        ], $claims);
    }

    #[Test]
    public function apple_oauth_omite_claves_pqc_futuras_no_soportadas_en_jwks_sin_romper_verificacion(): void
    {
        Config::set('services.apple.client_id', 'com.scisenselab.service');
        Config::set('services.apple.allowed_algorithms', ['RS256', 'ES256', 'ML-DSA-65']);

        $signed = $this->createSignedEs256AppleJwt([
            'iss' => AppleOAuthService::EXPECTED_ISSUER,
            'aud' => 'com.scisenselab.service',
            'exp' => time() + 3600,
            'sub' => 'apple-mixed-jwks-sub',
            'email' => 'mixed@scisenselab.com',
            'email_verified' => true,
        ], 'apple-ec-kid-2');

        $jwksWithFuturePqcKey = [
            'keys' => [
                [
                    'kty' => 'AKP',
                    'kid' => 'apple-future-pqc-2030',
                    'use' => 'sig',
                    'alg' => 'ML-DSA-65',
                    'pub' => 'future-post-quantum-public-key',
                ],
                $signed['jwks']['keys'][0],
            ],
        ];

        Http::fake([
            AppleOAuthService::JWKS_URL => Http::response($jwksWithFuturePqcKey, 200),
        ]);

        $claims = app(AppleOAuthService::class)->verifyIdToken($signed['jwt']);

        $this->assertSame('mixed@scisenselab.com', $claims['email']);
        $this->assertSame('apple-mixed-jwks-sub', $claims['sub']);
    }

    #[Test]
    public function apple_oauth_rechaza_es256_si_no_esta_en_allowed_algorithms(): void
    {
        Config::set('services.apple.client_id', 'com.scisenselab.service');
        Config::set('services.apple.allowed_algorithms', ['RS256']);

        $signed = $this->createSignedEs256AppleJwt([
            'iss' => AppleOAuthService::EXPECTED_ISSUER,
            'aud' => 'com.scisenselab.service',
            'exp' => time() + 3600,
            'sub' => 'apple-blocked-es256',
            'email' => 'blocked@scisenselab.com',
            'email_verified' => true,
        ]);

        Http::fake([
            AppleOAuthService::JWKS_URL => Http::response($signed['jwks'], 200),
        ]);

        $this->expectException(BusinessException::class);
        $this->expectExceptionCode(401);
        app(AppleOAuthService::class)->verifyIdToken($signed['jwt']);
    }

    #[Test]
    public function apple_oauth_rechaza_rs256_si_solo_es256_esta_autorizado(): void
    {
        Config::set('services.apple.client_id', 'com.scisenselab.service');
        Config::set('services.apple.allowed_algorithms', ['ES256']);

        $signed = $this->createSignedRs256AppleJwt([
            'iss' => AppleOAuthService::EXPECTED_ISSUER,
            'aud' => 'com.scisenselab.service',
            'exp' => time() + 3600,
            'sub' => 'apple-blocked-rs256',
            'email' => 'blocked-rsa@scisenselab.com',
            'email_verified' => true,
        ]);

        Http::fake([
            AppleOAuthService::JWKS_URL => Http::response($signed['jwks'], 200),
        ]);

        $this->expectException(BusinessException::class);
        $this->expectExceptionCode(401);
        app(AppleOAuthService::class)->verifyIdToken($signed['jwt']);
    }

    #[Test]
    public function apple_oauth_rechaza_discrepancia_entre_alg_del_header_y_alg_del_jwk(): void
    {
        Config::set('services.apple.client_id', 'com.scisenselab.service');
        Config::set('services.apple.allowed_algorithms', ['RS256', 'ES256']);

        $rsa = $this->createSignedRs256AppleJwt([
            'iss' => AppleOAuthService::EXPECTED_ISSUER,
            'aud' => 'com.scisenselab.service',
            'exp' => time() + 3600,
            'sub' => 'sub-1',
            'email' => 'user@scisenselab.com',
            'email_verified' => true,
        ], 'shared-kid-1');

        // Construir un token que declara ES256 en el header apuntando a un kid que en JWKS es RS256
        $es256 = $this->createSignedEs256AppleJwt([
            'iss' => AppleOAuthService::EXPECTED_ISSUER,
            'aud' => 'com.scisenselab.service',
            'exp' => time() + 3600,
            'sub' => 'sub-1',
            'email' => 'user@scisenselab.com',
            'email_verified' => true,
        ], 'shared-kid-1');

        Http::fake([
            AppleOAuthService::JWKS_URL => Http::response($rsa['jwks'], 200),
        ]);

        $this->expectException(BusinessException::class);
        $this->expectExceptionCode(401);
        app(AppleOAuthService::class)->verifyIdToken($es256['jwt']);
    }

    #[Test]
    public function apple_oauth_ignora_claves_simetricas_oct_en_jwks(): void
    {
        Config::set('services.apple.client_id', 'com.scisenselab.service');
        Config::set('services.apple.allowed_algorithms', ['RS256', 'ES256']);

        $rsa = $this->createSignedRs256AppleJwt([
            'iss' => AppleOAuthService::EXPECTED_ISSUER,
            'aud' => 'com.scisenselab.service',
            'exp' => time() + 3600,
            'sub' => 'sub-oct',
            'email' => 'oct@scisenselab.com',
            'email_verified' => true,
        ], 'oct-kid');

        Http::fake([
            AppleOAuthService::JWKS_URL => Http::response([
                'keys' => [
                    [
                        'kty' => 'oct',
                        'kid' => 'oct-kid',
                        'alg' => 'RS256',
                        'k' => $this->base64UrlEncode('shared-secret-key'),
                    ],
                ],
            ], 200),
        ]);

        $this->expectException(BusinessException::class);
        $this->expectExceptionCode(503);
        app(AppleOAuthService::class)->verifyIdToken($rsa['jwt']);
    }

    // =========================================================================
    // 3. AGILIDAD CRIPTOGRÁFICA EN FIRMA XAdES-EPES HACIENDA v4.4
    // =========================================================================

    #[Test]
    public function xades_epes_mantiene_perfil_hacienda_v44_por_defecto_y_valida_referencias(): void
    {
        $profile = XadesSignatureProfile::fromConfig();

        $this->assertSame('hacienda_v44_rsa_sha256', $profile->name);
        $this->assertSame(XadesSignatureProfile::SIGNATURE_RSA_SHA256, $profile->signatureMethodUri);
        $this->assertSame(XadesSignatureProfile::DIGEST_SHA256, $profile->digestMethodUri);
        $this->assertSame(XadesSignatureProfile::C14N_EXC, $profile->canonicalizationMethodUri);

        [$privatePem, $certPem] = $this->createSelfSignedRsaCertificate();
        $xmlSigned = (new XadesEpesSigner())->sign($this->sampleHaciendaXml(), $privatePem, $certPem);

        $this->assertTrue($this->validateXmlDsigReferences($xmlSigned));
        $this->assertTrue((new FirmaDigitalService())->verificarFirma($xmlSigned));
    }

    #[Test]
    public function xades_epes_permite_cambiar_perfil_criptografico_por_configuracion_sin_tocar_el_dom_builder(): void
    {
        Config::set('hacienda.xades.crypto_profile', 'rsa_sha384');

        [$privatePem, $certPem] = $this->createSelfSignedRsaCertificate();
        $signer = new XadesEpesSigner();
        $this->assertSame('rsa_sha384', $signer->getProfile()->name);

        $xmlSigned = $signer->sign($this->sampleHaciendaXml(), $privatePem, $certPem);

        $this->assertStringContainsString(XadesSignatureProfile::SIGNATURE_RSA_SHA384, $xmlSigned);
        $this->assertStringContainsString(XadesSignatureProfile::DIGEST_SHA384, $xmlSigned);
        $this->assertTrue($this->validateXmlDsigReferences($xmlSigned));
        $this->assertTrue((new FirmaDigitalService())->verificarFirma($xmlSigned));
    }

    #[Test]
    public function xades_signature_profile_y_firma_digital_service_bloquean_algoritmos_debiles_sha1(): void
    {
        try {
            new XadesSignatureProfile(
                name: 'legacy_sha1',
                signatureMethodUri: 'http://www.w3.org/2000/09/xmldsig#rsa-sha1',
                digestMethodUri: 'http://www.w3.org/2000/09/xmldsig#sha1',
                policyDigestMethodUri: XadesSignatureProfile::DIGEST_SHA256,
                canonicalizationMethodUri: XadesSignatureProfile::C14N_EXC,
                envelopedTransformUri: XadesSignatureProfile::TRANSFORM_ENVELOPED,
                signedPropertiesTypeUri: XadesSignatureProfile::TYPE_SIGNED_PROPERTIES,
                phpHashAlgorithm: 'sha256',
                opensslSignatureAlgorithm: OPENSSL_ALGO_SHA256,
            );
            $this->fail('XadesSignatureProfile debió rechazar rsa-sha1/sha1.');
        } catch (HaciendaException $e) {
            $this->assertStringContainsString('débil o prohibido', $e->getMessage());
        }

        [$privatePem, $certPem] = $this->createSelfSignedRsaCertificate();
        $xmlSigned = (new XadesEpesSigner())->sign($this->sampleHaciendaXml(), $privatePem, $certPem);

        $downgradedXml = str_replace(
            XadesSignatureProfile::SIGNATURE_RSA_SHA256,
            'http://www.w3.org/2000/09/xmldsig#rsa-sha1',
            $xmlSigned
        );
        $this->assertFalse((new FirmaDigitalService())->verificarFirma($downgradedXml));
    }

    // =========================================================================
    // HELPERS CRIPTOGRÁFICOS EFÍMEROS PARA TESTS
    // =========================================================================

    /**
     * @param array<string, mixed> $claims
     * @return array{jwt: string, jwks: array<string, mixed>}
     */
    private function createSignedEs256AppleJwt(array $claims, string $kid = 'apple-ec-kid'): array
    {
        $privateKey = openssl_pkey_new([
            'private_key_type' => OPENSSL_KEYTYPE_EC,
            'curve_name' => 'prime256v1',
        ]);
        $this->assertNotFalse($privateKey);

        openssl_pkey_export($privateKey, $privatePem);
        $details = openssl_pkey_get_details($privateKey);
        $this->assertIsArray($details);

        $x = str_pad((string) $details['ec']['x'], 32, "\0", STR_PAD_LEFT);
        $y = str_pad((string) $details['ec']['y'], 32, "\0", STR_PAD_LEFT);

        $jwks = [
            'keys' => [
                [
                    'kty' => 'EC',
                    'crv' => 'P-256',
                    'kid' => $kid,
                    'use' => 'sig',
                    'alg' => 'ES256',
                    'x' => $this->base64UrlEncode($x),
                    'y' => $this->base64UrlEncode($y),
                ],
            ],
        ];

        $jwt = JWT::encode($claims, $privatePem, 'ES256', $kid);

        return ['jwt' => $jwt, 'jwks' => $jwks];
    }

    /**
     * @param array<string, mixed> $claims
     * @return array{jwt: string, jwks: array<string, mixed>}
     */
    private function createSignedRs256AppleJwt(array $claims, string $kid = 'apple-rsa-kid'): array
    {
        $privateKey = openssl_pkey_new([
            'private_key_bits' => 2048,
            'private_key_type' => OPENSSL_KEYTYPE_RSA,
        ]);
        $this->assertNotFalse($privateKey);

        openssl_pkey_export($privateKey, $privatePem);
        $details = openssl_pkey_get_details($privateKey);
        $this->assertIsArray($details);

        $jwks = [
            'keys' => [
                [
                    'kty' => 'RSA',
                    'kid' => $kid,
                    'use' => 'sig',
                    'alg' => 'RS256',
                    'n' => $this->base64UrlEncode((string) $details['rsa']['n']),
                    'e' => $this->base64UrlEncode((string) $details['rsa']['e']),
                ],
            ],
        ];

        $jwt = JWT::encode($claims, $privatePem, 'RS256', $kid);

        return ['jwt' => $jwt, 'jwks' => $jwks];
    }

    private function base64UrlEncode(string $binary): string
    {
        return rtrim(strtr(base64_encode($binary), '+/', '-_'), '=');
    }

    /**
     * @return array{0: string, 1: string}
     */
    private function createSelfSignedRsaCertificate(): array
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
            'organizationName' => 'Senselab Crypto Test S.A.',
            'commonName' => 'Senselab XAdES Test',
        ], $pkey, $config);
        $this->assertNotFalse($csr);

        $x509 = openssl_csr_sign($csr, null, $pkey, 365, $config);
        $this->assertNotFalse($x509);

        $privatePem = '';
        $certPem = '';
        openssl_pkey_export($pkey, $privatePem);
        openssl_x509_export($x509, $certPem);

        return [$privatePem, $certPem];
    }

    private function validateXmlDsigReferences(string $xmlSigned): bool
    {
        $doc = new DOMDocument();
        $doc->preserveWhiteSpace = true;
        $this->assertTrue($doc->loadXML($xmlSigned, LIBXML_NONET));

        $xpath = new DOMXPath($doc);
        $xpath->registerNamespace('ds', XadesEpesSigner::NS_DS);
        $sigNodes = $xpath->query('//ds:Signature');
        $this->assertNotFalse($sigNodes);
        $sigNode = $sigNodes->item(0);
        $this->assertInstanceOf(DOMElement::class, $sigNode);

        $dsig = new XMLSecurityDSig();
        $dsig->idKeys = ['Id', 'ID'];
        $dsig->idNS = [];
        $dsig->sigNode = $sigNode;
        $dsig->canonicalizeSignedInfo();

        return $dsig->validateReference() === true;
    }

    private function sampleHaciendaXml(): string
    {
        return '<?xml version="1.0" encoding="UTF-8"?>'
            . '<FacturaElectronica xmlns="https://cdn.comprobanteselectronicos.go.cr/xml-schemas/v4.4/facturaElectronica">'
            . '<Clave>50621122600310112345600100001010000000001112345678</Clave>'
            . '<ProveedorSistemas>3101123456</ProveedorSistemas>'
            . '<NumeroConsecutivo>00100001010000000001</NumeroConsecutivo>'
            . '<FechaEmision>2026-12-21T18:00:00-06:00</FechaEmision>'
            . '</FacturaElectronica>';
    }
}
