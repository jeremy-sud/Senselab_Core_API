<?php

namespace Tests\Feature;

use App\Models\Cargo;
use App\Models\Empresa;
use App\Models\Rol;
use App\Services\Auth\AppleOAuthService;
use Firebase\JWT\JWT;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class AppleAuthTest extends TestCase
{
    /**
     * Test: Redirección a Apple funciona con origen autorizado en allowlist
     */
    public function test_redireccion_a_apple_funciona(): void
    {
        $response = $this->getJson('/api/auth/apple/redirect?redirect_origin=https://app.scisenselab.com');

        $response->assertStatus(302);
        $this->assertStringContainsString('appleid.apple.com', (string) $response->headers->get('Location'));
        $this->assertStringContainsString('state=', (string) $response->headers->get('Location'));
    }

    /**
     * Test: Callback de Apple con JWT RS256 válido crea nuevo usuario y emite código opaco canjeable
     */
    public function test_callback_de_apple_crea_nuevo_usuario_e_inicia_sesion(): void
    {
        config(['services.apple.client_id' => 'com.scisenselab.service']);
        Cache::forget(AppleOAuthService::JWKS_CACHE_KEY);

        Rol::create(['nombre' => 'Administrador', 'activo' => true, 'eliminado' => false]);
        Cargo::create(['nombre' => 'Gerente', 'activo' => true, 'eliminado' => false]);
        Empresa::create([
            'nombre' => 'Test Company',
            'nombre_comercial' => 'Test',
            'razon_social' => 'Test',
            'num_identificacion_dgt' => '3-101-999999',
            'tipo_identificacion' => '02',
            'activo' => true,
        ]);

        // Generar clave RSA efímera y JWT RS256 firmado
        $privateKey = openssl_pkey_new([
            'private_key_bits' => 2048,
            'private_key_type' => OPENSSL_KEYTYPE_RSA,
        ]);
        $this->assertNotFalse($privateKey);
        openssl_pkey_export($privateKey, $privatePem);
        $details = openssl_pkey_get_details($privateKey);
        $this->assertIsArray($details);

        $kid = 'apple-feature-test-kid';
        $jwks = [
            'keys' => [
                [
                    'kty' => 'RSA',
                    'kid' => $kid,
                    'use' => 'sig',
                    'alg' => 'RS256',
                    'n' => rtrim(strtr(base64_encode($details['rsa']['n']), '+/', '-_'), '='),
                    'e' => rtrim(strtr(base64_encode($details['rsa']['e']), '+/', '-_'), '='),
                ],
            ],
        ];

        Http::fake([
            AppleOAuthService::JWKS_URL => Http::response($jwks, 200),
        ]);

        $idToken = JWT::encode([
            'iss' => 'https://appleid.apple.com',
            'aud' => 'com.scisenselab.service',
            'exp' => time() + 3600,
            'email' => 'newappleuser@apple.com',
            'email_verified' => true,
            'sub' => 'apple-sub-123456',
        ], $privatePem, 'RS256', $kid);

        $state = encrypt(['redirect_origin' => 'https://app.scisenselab.com']);

        $response = $this->post('/api/auth/apple/callback', [
            'state' => $state,
            'id_token' => $idToken,
            'user' => json_encode([
                'name' => [
                    'firstName' => 'Apple',
                    'lastName' => 'User',
                ],
            ]),
        ]);

        $response->assertStatus(302);
        $location = (string) $response->headers->get('Location');
        $this->assertStringStartsWith('https://app.scisenselab.com', $location);
        $this->assertStringContainsString('oauth_code=', $location);
        $this->assertStringNotContainsString('token=', $location);

        parse_str((string) parse_url($location, PHP_URL_QUERY), $query);
        $exchange = $this->postJson('/api/auth/oauth/exchange', [
            'code' => (string) ($query['oauth_code'] ?? ''),
        ]);
        $exchange->assertOk()->assertJsonStructure(['token', 'user']);

        $this->assertDatabaseHas('usuarios', [
            'email' => 'newappleuser@apple.com',
            'nombre' => 'Apple',
            'apellidos' => 'User',
            'activo' => true,
        ]);
    }
}
