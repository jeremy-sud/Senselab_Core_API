<?php

declare(strict_types=1);

namespace Tests\Unit\Services\Auth;

use App\Exceptions\BusinessException;
use App\Services\Auth\AppleOAuthService;
use Firebase\JWT\JWT;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class AppleOAuthServiceTest extends TestCase
{
    private AppleOAuthService $service;

    protected function setUp(): void
    {
        parent::setUp();

        $this->service = new AppleOAuthService();
        Cache::forget(AppleOAuthService::JWKS_CACHE_KEY);
        Config::set('services.apple.client_id', 'com.scisenselab.service');
        Config::set('services.apple.allowed_algorithms', ['RS256', 'ES256']);
        Config::set('services.apple.allowed_algs', null);
    }

    #[Test]
    public function resuelve_algoritmos_permitidos_desde_config_alias_legado_y_filtra_prohibidos(): void
    {
        $this->assertSame(['RS256', 'ES256'], $this->service->getAllowedAlgorithms());

        Config::set('services.apple.allowed_algorithms', [
            'none',
            'NONE',
            'HS256',
            'hs384',
            'HS512',
            'HMAC-SHA256',
            'dir',
            'A128KW',
            'A256GCMKW',
            ' ',
            123,
            ' RS256 ',
            'ES256',
            'RS256',
            'EdDSA',
            'ML-DSA-65',
        ]);
        $this->assertSame(['RS256', 'ES256', 'EdDSA', 'ML-DSA-65'], $this->service->getAllowedAlgorithms());

        Config::set('services.apple.allowed_algorithms', 'none, HS256, dir, A256KW, ES256 , RS256');
        $this->assertSame(['ES256', 'RS256'], $this->service->getAllowedAlgorithms());

        Config::set('services.apple.allowed_algorithms', null);
        Config::set('services.apple.allowed_algs', ['ES256', 'HS256']);
        $this->assertSame(['ES256'], $this->service->getAllowedAlgorithms());

        Config::set('services.apple.allowed_algs', null);
        $this->assertSame(AppleOAuthService::DEFAULT_ALLOWED_ALGORITHMS, $this->service->getAllowedAlgorithms());

        Config::set('services.apple.allowed_algorithms', 999);
        $this->assertSame([], $this->service->getAllowedAlgorithms());
    }

    #[Test]
    public function verifica_token_es256_y_omite_claves_pqc_no_soportadas_en_jwks(): void
    {
        Config::set('services.apple.allowed_algorithms', ['RS256', 'ES256', 'ML-DSA-65']);

        $signed = $this->createSignedEs256Jwt([
            'iss' => AppleOAuthService::EXPECTED_ISSUER,
            'aud' => 'com.scisenselab.service',
            'exp' => time() + 3600,
            'sub' => 'unit-es256-sub',
            'email' => 'Unit.Test@Apple.com',
            'email_verified' => true,
        ], 'unit-ec-kid');

        Http::fake([
            AppleOAuthService::JWKS_URL => Http::response([
                'keys' => [
                    [
                        'kty' => 'AKP',
                        'kid' => 'pqc-future',
                        'alg' => 'ML-DSA-65',
                        'pub' => 'future-key',
                    ],
                    $signed['jwk'],
                ],
            ], 200),
        ]);

        $claims = $this->service->verifyIdToken($signed['jwt']);

        $this->assertSame([
            'email' => 'unit.test@apple.com',
            'sub' => 'unit-es256-sub',
            'email_verified' => true,
        ], $claims);
    }

    #[Test]
    public function rechaza_algoritmo_no_autorizado_y_rechaza_jwks_sin_claves_compatibles(): void
    {
        Config::set('services.apple.allowed_algorithms', ['RS256']);

        $signed = $this->createSignedEs256Jwt([
            'iss' => AppleOAuthService::EXPECTED_ISSUER,
            'aud' => 'com.scisenselab.service',
            'exp' => time() + 3600,
            'sub' => 'unit-blocked',
            'email' => 'blocked@apple.com',
            'email_verified' => true,
        ], 'blocked-kid');

        try {
            $this->service->verifyIdToken($signed['jwt']);
            $this->fail('Debió rechazar ES256 cuando allowed_algorithms solo contiene RS256.');
        } catch (BusinessException $e) {
            $this->assertSame(401, $e->getCode());
        }

        Config::set('services.apple.allowed_algorithms', ['ES256']);
        Http::fake([
            AppleOAuthService::JWKS_URL => Http::response([
                'keys' => [
                    ['kty' => 'oct', 'kid' => 'blocked-kid', 'alg' => 'ES256', 'k' => 'c2VjcmV0'],
                ],
            ], 200),
        ]);

        $this->expectException(BusinessException::class);
        $this->expectExceptionCode(503);
        $this->service->verifyIdToken($signed['jwt']);
    }

    /**
     * @param array<string, mixed> $claims
     * @return array{jwt: string, jwk: array<string, string>}
     */
    private function createSignedEs256Jwt(array $claims, string $kid): array
    {
        $privateKey = openssl_pkey_new([
            'private_key_type' => OPENSSL_KEYTYPE_EC,
            'curve_name' => 'prime256v1',
        ]);
        $this->assertNotFalse($privateKey);

        $privatePem = '';
        openssl_pkey_export($privateKey, $privatePem);
        $details = openssl_pkey_get_details($privateKey);
        $this->assertIsArray($details);

        $x = str_pad((string) $details['ec']['x'], 32, "\0", STR_PAD_LEFT);
        $y = str_pad((string) $details['ec']['y'], 32, "\0", STR_PAD_LEFT);

        return [
            'jwt' => JWT::encode($claims, $privatePem, 'ES256', $kid),
            'jwk' => [
                'kty' => 'EC',
                'crv' => 'P-256',
                'kid' => $kid,
                'use' => 'sig',
                'alg' => 'ES256',
                'x' => rtrim(strtr(base64_encode($x), '+/', '-_'), '='),
                'y' => rtrim(strtr(base64_encode($y), '+/', '-_'), '='),
            ],
        ];
    }
}
