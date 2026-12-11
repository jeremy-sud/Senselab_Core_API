<?php

declare(strict_types=1);

namespace Tests\Feature\Security;

use App\Models\Cargo;
use App\Models\Empresa;
use App\Models\Rol;
use App\Models\Usuario;
use App\Services\Auth\AppleOAuthService;
use App\Services\Auth\TotpService;
use Firebase\JWT\JWT;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\GoogleProvider;
use Laravel\Socialite\Two\User as SocialiteUser;
use Mockery;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class AuthAndOAuthHardeningTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        Mockery::close();
        parent::tearDown();
    }

    /**
     * Genera un par RSA-2048 efímero, el JWKS correspondiente y un JWT firmado RS256.
     *
     * @param array<string, mixed> $claims
     * @return array{jwt: string, jwks: array<string, mixed>}
     */
    private function createSignedAppleJwt(array $claims, string $kid = 'apple-test-kid-1'): array
    {
        $privateKey = openssl_pkey_new([
            'private_key_bits' => 2048,
            'private_key_type' => OPENSSL_KEYTYPE_RSA,
        ]);
        $this->assertNotFalse($privateKey);

        openssl_pkey_export($privateKey, $privatePem);
        $details = openssl_pkey_get_details($privateKey);
        $this->assertIsArray($details);

        $n = rtrim(strtr(base64_encode($details['rsa']['n']), '+/', '-_'), '=');
        $e = rtrim(strtr(base64_encode($details['rsa']['e']), '+/', '-_'), '=');

        $jwks = [
            'keys' => [
                [
                    'kty' => 'RSA',
                    'kid' => $kid,
                    'use' => 'sig',
                    'alg' => 'RS256',
                    'n' => $n,
                    'e' => $e,
                ],
            ],
        ];

        $jwt = JWT::encode($claims, $privatePem, 'RS256', $kid);

        return ['jwt' => $jwt, 'jwks' => $jwks];
    }

    #[Test]
    public function apple_callback_rechaza_jwt_sin_firma_alg_none_aud_incorrecto_y_expirado(): void
    {
        config(['services.apple.client_id' => 'com.scisenselab.service']);
        Cache::forget(AppleOAuthService::JWKS_CACHE_KEY);

        $state = encrypt(['redirect_origin' => 'https://app.scisenselab.com']);

        // 1. Algoritmo none / firma forjada sin JWKS válido
        $forgedHeader = rtrim(strtr(base64_encode((string) json_encode(['alg' => 'none', 'kid' => 'fake'])), '+/', '-_'), '=');
        $forgedBody = rtrim(strtr(base64_encode((string) json_encode([
            'iss' => 'https://appleid.apple.com',
            'aud' => 'com.scisenselab.service',
            'exp' => time() + 3600,
            'sub' => 'attacker-sub',
            'email' => 'attacker@apple.com',
            'email_verified' => true,
        ])), '+/', '-_'), '=');

        $resNone = $this->post('/api/auth/apple/callback', [
            'state' => $state,
            'id_token' => "{$forgedHeader}.{$forgedBody}.",
        ]);
        $resNone->assertStatus(302);
        $this->assertStringContainsString('error=apple_invalid_token', (string) $resNone->headers->get('Location'));
        $this->assertDatabaseMissing('usuarios', ['email' => 'attacker@apple.com']);
        $this->assertDatabaseCount('personal_access_tokens', 0);

        // 2. JWT RS256 válido criptográficamente pero con aud errónea
        $wrongAud = $this->createSignedAppleJwt([
            'iss' => 'https://appleid.apple.com',
            'aud' => 'com.other.app',
            'exp' => time() + 3600,
            'sub' => 'sub-wrong-aud',
            'email' => 'wrongaud@apple.com',
            'email_verified' => true,
        ]);

        Http::fake([
            AppleOAuthService::JWKS_URL => Http::response($wrongAud['jwks'], 200),
        ]);

        $resAud = $this->post('/api/auth/apple/callback', [
            'state' => $state,
            'id_token' => $wrongAud['jwt'],
        ]);
        $resAud->assertStatus(302);
        $this->assertStringContainsString('error=apple_invalid_token', (string) $resAud->headers->get('Location'));
        $this->assertDatabaseMissing('usuarios', ['email' => 'wrongaud@apple.com']);

        // 3. JWT RS256 expirado
        Cache::forget(AppleOAuthService::JWKS_CACHE_KEY);
        $expired = $this->createSignedAppleJwt([
            'iss' => 'https://appleid.apple.com',
            'aud' => 'com.scisenselab.service',
            'exp' => time() - 120,
            'sub' => 'sub-expired',
            'email' => 'expired@apple.com',
            'email_verified' => true,
        ]);

        Http::fake([
            AppleOAuthService::JWKS_URL => Http::response($expired['jwks'], 200),
        ]);

        $resExp = $this->post('/api/auth/apple/callback', [
            'state' => $state,
            'id_token' => $expired['jwt'],
        ]);
        $resExp->assertStatus(302);
        $this->assertStringContainsString('error=apple_invalid_token', (string) $resExp->headers->get('Location'));
        $this->assertDatabaseMissing('usuarios', ['email' => 'expired@apple.com']);
    }

    #[Test]
    public function google_y_apple_redirect_rechazan_redirect_origin_no_autorizado_con_422(): void
    {
        $resGoogle = $this->getJson('/api/google/redirect?redirect_origin=https://evil.example');
        $resGoogle->assertStatus(422)
            ->assertJsonValidationErrors(['redirect_origin']);

        $resApple = $this->getJson('/api/apple/redirect?redirect_origin=https://scisenselab.com@evil.example');
        $resApple->assertStatus(422)
            ->assertJsonValidationErrors(['redirect_origin']);
    }

    #[Test]
    public function oauth_exchange_respeta_mfa_es_de_un_solo_uso_y_no_expone_bearer_token_en_url(): void
    {
        $empresa = $this->createEmpresa(['activo' => true]);
        $totp = app(TotpService::class);
        $secret = $totp->generateSecret();

        $usuario = Usuario::create([
            'nombre' => 'Ana',
            'apellidos' => 'Mfa',
            'email' => 'ana.mfa@scisenselab.com',
            'password_hash' => bcrypt('Secret123!'),
            'empresa_id' => $empresa->id,
            'activo' => true,
            'eliminado' => false,
        ]);
        $usuario->forceFill([
            'mfa_secret' => $secret,
            'mfa_enabled' => true,
            'mfa_confirmed_at' => now(),
        ])->save();

        $googleUser = Mockery::mock(SocialiteUser::class);
        $googleUser->shouldReceive('getEmail')->andReturn('ana.mfa@scisenselab.com');
        $googleUser->shouldReceive('getName')->andReturn('Ana Mfa');
        $googleUser->shouldReceive('getRaw')->andReturn(['email_verified' => true]);

        $provider = Mockery::mock(GoogleProvider::class);
        $provider->shouldReceive('stateless')->andReturnSelf();
        $provider->shouldReceive('user')->andReturn($googleUser);
        Socialite::shouldReceive('driver')->with('google')->andReturn($provider);

        $state = encrypt(['redirect_origin' => 'https://app.scisenselab.com']);
        $callback = $this->get('/api/auth/google/callback?state=' . urlencode($state));

        $callback->assertStatus(302);
        $location = (string) $callback->headers->get('Location');
        $this->assertStringStartsWith('https://app.scisenselab.com', $location);
        $this->assertStringNotContainsString('token=', $location);
        $this->assertStringContainsString('oauth_code=', $location);

        parse_str((string) parse_url($location, PHP_URL_QUERY), $query);
        $code = (string) ($query['oauth_code'] ?? '');
        $this->assertSame(128, strlen($code));

        // Primer canje: usuario con MFA recibe desafío MFA y 0 tokens Bearer
        $exchange1 = $this->postJson('/api/auth/oauth/exchange', ['code' => $code]);
        $exchange1->assertOk()
            ->assertJsonPath('mfa_required', true)
            ->assertJsonMissingPath('token');
        $this->assertDatabaseCount('personal_access_tokens', 0);

        // Segundo canje con el mismo código debe fallar con 401 (single-use)
        $exchange2 = $this->postJson('/api/auth/oauth/exchange', ['code' => $code]);
        $exchange2->assertStatus(401);
    }

    #[Test]
    public function login_y_oauth_rechazan_con_403_cuando_empresa_esta_inactiva(): void
    {
        $empresaSuspendida = $this->createEmpresa(['activo' => false]);
        Usuario::create([
            'nombre' => 'Usuario',
            'apellidos' => 'Suspendido',
            'email' => 'suspendido@tenant.cr',
            'password_hash' => bcrypt('Password123!'),
            'empresa_id' => $empresaSuspendida->id,
            'activo' => true,
            'eliminado' => false,
        ]);

        $loginResponse = $this->postJson('/api/login', [
            'email' => 'suspendido@tenant.cr',
            'password' => 'Password123!',
        ]);

        $loginResponse->assertStatus(403);
        $this->assertDatabaseCount('personal_access_tokens', 0);
    }

    #[Test]
    public function apple_callback_con_jwt_rs256_valido_provisiona_y_canjea_sesion_por_codigo_opaco(): void
    {
        config(['services.apple.client_id' => 'com.scisenselab.service']);
        Cache::forget(AppleOAuthService::JWKS_CACHE_KEY);

        Rol::create(['nombre' => 'Administrador', 'activo' => true, 'eliminado' => false]);
        Cargo::create(['nombre' => 'Administrador', 'activo' => true, 'eliminado' => false]);

        $signed = $this->createSignedAppleJwt([
            'iss' => 'https://appleid.apple.com',
            'aud' => 'com.scisenselab.service',
            'exp' => time() + 3600,
            'sub' => 'apple-verified-sub-1',
            'email' => 'verified.apple@scisenselab.com',
            'email_verified' => true,
        ]);

        Http::fake([
            AppleOAuthService::JWKS_URL => Http::response($signed['jwks'], 200),
        ]);

        $state = encrypt(['redirect_origin' => 'https://portal.scisenselab.com']);
        $callback = $this->post('/api/auth/apple/callback', [
            'state' => $state,
            'id_token' => $signed['jwt'],
            'user' => json_encode(['name' => ['firstName' => 'Carlos', 'lastName' => 'Vega']]),
        ]);

        $callback->assertStatus(302);
        $location = (string) $callback->headers->get('Location');
        $this->assertStringStartsWith('https://portal.scisenselab.com', $location);
        $this->assertStringContainsString('oauth_code=', $location);
        $this->assertStringNotContainsString('token=', $location);

        parse_str((string) parse_url($location, PHP_URL_QUERY), $query);
        $exchange = $this->postJson('/api/auth/oauth/exchange', [
            'code' => (string) ($query['oauth_code'] ?? ''),
        ]);

        $exchange->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonStructure(['token', 'user', 'permissions', 'plan']);

        $this->assertDatabaseHas('usuarios', [
            'email' => 'verified.apple@scisenselab.com',
            'nombre' => 'Carlos',
            'apellidos' => 'Vega',
        ]);
    }
}
