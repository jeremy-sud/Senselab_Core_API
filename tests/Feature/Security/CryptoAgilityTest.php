<?php

declare(strict_types=1);

namespace Tests\Feature\Security;

use App\Exceptions\BusinessException;
use App\Services\Auth\AppleOAuthService;
use App\Services\EncryptionService;
use App\Traits\EncryptsAttributes;
use Firebase\JWT\JWT;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\Test;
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
    public function trait_encrypts_attributes_bloquea_aes_128_y_opera_con_aes_256(): void
    {
        $model = new class extends Model {
            use EncryptsAttributes;

            protected $guarded = [];

            public function __construct(array $attributes = [])
            {
                parent::__construct($attributes);
                $this->encrypted = ['secret_field'];
            }
        };

        // Operación normal bajo AES-256-CBC
        $model->setRawAttributes(['secret_field' => 'cedula-1-2345-6789']);
        $model->encryptAttributes();
        $encryptedRaw = $model->getAttributes()['secret_field'];

        $this->assertNotSame('cedula-1-2345-6789', $encryptedRaw);
        $this->assertSame('cedula-1-2345-6789', $model->getDecrypted('secret_field'));

        // Degradar cipher a AES-128-CBC debe fallar rápido sin dejar texto plano
        Config::set('encryption.cipher', 'AES-128-CBC');

        $model->setRawAttributes(['secret_field' => 'otro-dato-sensible']);
        try {
            $model->encryptAttributes();
            $this->fail('EncryptsAttributes::encryptAttributes debió rechazar AES-128-CBC.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('AES-128-CBC', $e->getMessage());
        }

        try {
            $model->setEncrypted('secret_field', 'otro-valor');
            $this->fail('EncryptsAttributes::setEncrypted debió rechazar AES-128-CBC.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('AES-128-CBC', $e->getMessage());
        }

        $model->setRawAttributes(['secret_field' => $encryptedRaw]);
        $this->expectException(RuntimeException::class);
        $model->getDecrypted('secret_field');
    }

    // =========================================================================
    // 2. AGILIDAD CRIPTOGRÁFICA EN APPLE OAUTH (config/services.php, AppleOAuthService)
    // =========================================================================

    #[Test]
    public function apple_allowed_algs_tiene_default_agil_y_bloquea_none_y_hmac(): void
    {
        $service = app(AppleOAuthService::class);

        $this->assertSame(['RS256', 'ES256'], $service->getAllowedAlgorithms());

        Config::set('services.apple.allowed_algs', ['none', 'HS256', 'hs384', 'HS512', 'RS256', 'ES256', 'EdDSA']);
        $this->assertSame(['RS256', 'ES256', 'EdDSA'], $service->getAllowedAlgorithms());

        Config::set('services.apple.allowed_algs', 'none, HS256, ES256 , RS256');
        $this->assertSame(['ES256', 'RS256'], $service->getAllowedAlgorithms());
    }

    #[Test]
    public function apple_oauth_verifica_id_token_es256_respetando_alg_del_jwk(): void
    {
        Config::set('services.apple.client_id', 'com.scisenselab.service');
        Config::set('services.apple.allowed_algs', ['RS256', 'ES256']);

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
        Config::set('services.apple.allowed_algs', ['RS256', 'ES256', 'ML-DSA-65']);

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
    public function apple_oauth_rechaza_es256_si_no_esta_en_allowed_algs(): void
    {
        Config::set('services.apple.client_id', 'com.scisenselab.service');
        Config::set('services.apple.allowed_algs', ['RS256']);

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
    public function apple_oauth_rechaza_discrepancia_entre_alg_del_header_y_alg_del_jwk(): void
    {
        Config::set('services.apple.client_id', 'com.scisenselab.service');
        Config::set('services.apple.allowed_algs', ['RS256', 'ES256']);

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
        Config::set('services.apple.allowed_algs', ['RS256', 'ES256']);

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
}
