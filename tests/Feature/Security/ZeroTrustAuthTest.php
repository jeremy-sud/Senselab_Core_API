<?php

declare(strict_types=1);

namespace Tests\Feature\Security;

use App\Models\Empresa;
use App\Models\Permiso;
use App\Models\Rol;
use App\Models\UserPasskey;
use App\Models\Usuario;
use App\Services\Auth\TotpService;
use App\Services\Auth\WebAuthnService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class ZeroTrustAuthTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_step_up_mfa_blocks_sensitive_route_until_totp_verified_and_expires_after_ttl(): void
    {
        Carbon::setTestNow(Carbon::create(2027, 1, 2, 10, 0, 0, 'UTC'));

        $empresa = Empresa::factory()->create(['activo' => true]);
        $totp = app(TotpService::class);
        $secret = $totp->generateSecret();

        $usuario = $this->createPrivilegedUser($empresa, ['editar-configuracion', 'ver-configuracion'], [
            'mfa_enabled' => true,
            'mfa_secret' => $secret,
            'mfa_confirmed_at' => now(),
        ]);

        $token = $usuario->createToken('macbook')->plainTextToken;
        $headers = ['Authorization' => 'Bearer ' . $token];

        // 1. Estado Step-Up inactivo inicialmente
        $this->withHeaders($headers)
            ->getJson('/api/v5/tenant/security/step-up/status')
            ->assertOk()
            ->assertJsonPath('data.step_up_active', false)
            ->assertJsonPath('data.methods', ['totp']);

        // 2. Operación crítica (crear API Key B2B) bloqueada con 403 STEP_UP_MFA_REQUIRED
        $this->withHeaders($headers)
            ->postJson('/api/v5/tenant/api-keys', ['name' => 'Integración ERP'])
            ->assertStatus(403)
            ->assertJsonPath('error_code', 'STEP_UP_MFA_REQUIRED')
            ->assertJsonPath('step_up_required', true);

        // 3. Re-verificar identidad con código TOTP válido
        $code = $totp->codeAt($secret, now()->getTimestamp());
        $this->withHeaders($headers)
            ->postJson('/api/v5/tenant/security/step-up/verify', ['code' => $code])
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.method', 'totp');

        // 4. Operación crítica ahora permitida dentro de ventana < 5 min
        $this->withHeaders($headers)
            ->postJson('/api/v5/tenant/api-keys', ['name' => 'Integración ERP'])
            ->assertStatus(201);

        // 5. Al vencer los 5 minutos (300s), vuelve a exigir Step-Up
        Carbon::setTestNow(now()->addSeconds(305));

        $this->withHeaders($headers)
            ->postJson('/api/v5/tenant/api-keys', ['name' => 'Otra Key'])
            ->assertStatus(403)
            ->assertJsonPath('error_code', 'STEP_UP_MFA_REQUIRED');
    }

    public function test_step_up_require_enrollment_blocks_users_without_second_factor(): void
    {
        config(['security.step_up.require_enrollment' => true]);

        $empresa = Empresa::factory()->create(['activo' => true]);
        $usuario = $this->createPrivilegedUser($empresa, ['editar-configuracion']);
        $token = $usuario->createToken('laptop')->plainTextToken;

        $this->withHeaders(['Authorization' => 'Bearer ' . $token])
            ->postJson('/api/v5/tenant/api-keys', ['name' => 'Key Sin MFA'])
            ->assertStatus(403)
            ->assertJsonPath('error_code', 'MFA_ENROLLMENT_REQUIRED')
            ->assertJsonPath('enrollment_required', true);
    }

    public function test_webauthn_passkey_full_ecdsa_p256_lifecycle_login_step_up_and_anti_cloning(): void
    {
        config([
            'security.webauthn.rp_id' => 'app.scisenselab.com',
            'security.webauthn.allowed_origins' => ['https://app.scisenselab.com'],
        ]);

        $empresa = Empresa::factory()->create(['activo' => true]);
        $usuario = $this->createPrivilegedUser($empresa, ['editar-configuracion', 'ver-configuracion']);
        $otherUser = $this->createPrivilegedUser($empresa, ['ver-configuracion']);

        $token = $usuario->createToken('browser')->plainTextToken;
        $headers = ['Authorization' => 'Bearer ' . $token];

        // Generar par de llaves ECDSA P-256 real con OpenSSL
        $ecKeyPair = openssl_pkey_new([
            'curve_name' => 'prime256v1',
            'private_key_type' => OPENSSL_KEYTYPE_EC,
        ]);
        $this->assertNotFalse($ecKeyPair);
        $ecDetails = openssl_pkey_get_details($ecKeyPair);
        $this->assertIsArray($ecDetails);
        $xBytes = (string) $ecDetails['ec']['x'];
        $yBytes = (string) $ecDetails['ec']['y'];
        $credentialIdRaw = random_bytes(32);
        $credentialIdB64 = WebAuthnService::base64UrlEncode($credentialIdRaw);

        // 1. Solicitar opciones de registro Passkey
        $regOptionsRes = $this->withHeaders($headers)
            ->postJson('/api/v5/tenant/security/passkeys/register/options')
            ->assertOk();

        $regChallengeId = (string) $regOptionsRes->json('data.challenge_id');
        $regChallenge = (string) $regOptionsRes->json('data.publicKey.challenge');

        $attestationObj = $this->buildCborAttestationObject('app.scisenselab.com', $credentialIdRaw, $xBytes, $yBytes, 0);
        $regClientData = json_encode([
            'type' => 'webauthn.create',
            'challenge' => $regChallenge,
            'origin' => 'https://app.scisenselab.com',
        ], JSON_THROW_ON_ERROR);

        // 2. Registrar Passkey y validar que public_key_pem NO se expone
        $registerRes = $this->withHeaders($headers)
            ->postJson('/api/v5/tenant/security/passkeys/register/verify', [
                'challenge_id' => $regChallengeId,
                'name' => 'MacBook Touch ID',
                'client_data_json' => WebAuthnService::base64UrlEncode($regClientData),
                'attestation_object' => WebAuthnService::base64UrlEncode($attestationObj),
                'transports' => ['internal'],
            ])
            ->assertStatus(201)
            ->assertJsonPath('data.name', 'MacBook Touch ID')
            ->assertJsonPath('data.cose_algorithm', -7);

        $this->assertArrayNotHasKey('public_key_pem', (array) $registerRes->json('data'));
        $passkeyId = (int) $registerRes->json('data.id');

        // 3. Listar passkeys del usuario
        $this->withHeaders($headers)
            ->getJson('/api/v5/tenant/security/passkeys')
            ->assertOk()
            ->assertJsonCount(1, 'data');

        // 4. Login passwordless real con firma ECDSA P-256 (sign_count = 1)
        $loginOpts = $this->postJson('/api/auth/passkeys/login/options', ['email' => $usuario->email])
            ->assertOk();
        $loginChallengeId = (string) $loginOpts->json('data.challenge_id');
        $loginChallenge = (string) $loginOpts->json('data.publicKey.challenge');

        $assertion1 = $this->signWebAuthnAssertion(
            $ecKeyPair,
            'app.scisenselab.com',
            'https://app.scisenselab.com',
            $loginChallenge,
            1,
            0x05 // UP | UV
        );

        $loginRes = $this->postJson('/api/auth/passkeys/login/verify', array_merge($assertion1, [
            'challenge_id' => $loginChallengeId,
            'credential_id' => $credentialIdB64,
            'device_name' => 'Safari Touch ID',
        ]))
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('user_verified', true);

        $this->assertNotEmpty($loginRes->json('token'));
        $this->assertSame(1, (int) UserPasskey::withoutGlobalScopes()->find($passkeyId)?->sign_count);

        // 5. Rechazar origen no autorizado (phishing protection)
        $evilOpts = $this->postJson('/api/auth/passkeys/login/options', ['email' => $usuario->email])->assertOk();
        $evilAssertion = $this->signWebAuthnAssertion(
            $ecKeyPair,
            'app.scisenselab.com',
            'https://evil-phishing.example',
            (string) $evilOpts->json('data.publicKey.challenge'),
            2,
            0x05
        );
        $this->postJson('/api/auth/passkeys/login/verify', array_merge($evilAssertion, [
            'challenge_id' => (string) $evilOpts->json('data.challenge_id'),
            'credential_id' => $credentialIdB64,
        ]))->assertStatus(422);

        // 6. Detección anti-clonación: sign_count <= 1 almacenado debe rechazarse con 422
        $cloneOpts = $this->postJson('/api/auth/passkeys/login/options', ['email' => $usuario->email])->assertOk();
        $cloneAssertion = $this->signWebAuthnAssertion(
            $ecKeyPair,
            'app.scisenselab.com',
            'https://app.scisenselab.com',
            (string) $cloneOpts->json('data.publicKey.challenge'),
            1, // regresivo / clonado (stored es 1)
            0x05
        );
        $this->postJson('/api/auth/passkeys/login/verify', array_merge($cloneAssertion, [
            'challenge_id' => (string) $cloneOpts->json('data.challenge_id'),
            'credential_id' => $credentialIdB64,
        ]))->assertStatus(422);

        // 7. Step-Up MFA mediante Passkey (sign_count = 2) desbloquea operación crítica en sesión original
        $this->withHeaders($headers)
            ->postJson('/api/v5/tenant/api-keys', ['name' => 'Bloqueada Sin Step-Up'])
            ->assertStatus(403)
            ->assertJsonPath('error_code', 'STEP_UP_MFA_REQUIRED');

        $stepUpOpts = $this->withHeaders($headers)
            ->postJson('/api/v5/tenant/security/step-up/passkey-options')
            ->assertOk();

        $stepUpAssertion = $this->signWebAuthnAssertion(
            $ecKeyPair,
            'app.scisenselab.com',
            'https://app.scisenselab.com',
            (string) $stepUpOpts->json('data.publicKey.challenge'),
            2,
            0x05
        );

        $this->withHeaders($headers)
            ->postJson('/api/v5/tenant/security/step-up/verify', array_merge($stepUpAssertion, [
                'challenge_id' => (string) $stepUpOpts->json('data.challenge_id'),
                'credential_id' => $credentialIdB64,
            ]))
            ->assertOk()
            ->assertJsonPath('data.method', 'passkey');

        $this->withHeaders($headers)
            ->postJson('/api/v5/tenant/api-keys', ['name' => 'Permitida Tras Passkey Step-Up'])
            ->assertStatus(201);

        // 8. Otro usuario no puede eliminar esta passkey; el dueño sí
        $otherToken = $otherUser->createToken('other')->plainTextToken;
        $this->app['auth']->forgetGuards();
        $this->withHeaders(['Authorization' => 'Bearer ' . $otherToken])
            ->deleteJson("/api/v5/tenant/security/passkeys/{$passkeyId}")
            ->assertStatus(404);

        $this->app['auth']->forgetGuards();
        $this->withHeaders($headers)
            ->deleteJson("/api/v5/tenant/security/passkeys/{$passkeyId}")
            ->assertOk();
    }

    public function test_multi_device_sessions_coexist_with_selective_revocation_and_fifo_cap(): void
    {
        config(['security.sessions.max_active_per_user' => 3]);

        $empresa = Empresa::factory()->create(['activo' => true]);
        $usuario = Usuario::factory()->create([
            'empresa_id' => $empresa->id,
            'email' => 'multidevice@senselab.test',
            'password_hash' => Hash::make('StrongPass#2027'),
            'activo' => true,
            'eliminado' => false,
        ]);
        $otherUser = Usuario::factory()->create(['empresa_id' => $empresa->id]);
        $otherTokenModel = $otherUser->createToken('other-device')->accessToken;

        // 1. Login desde Dispositivo 1 y Dispositivo 2: ambos coexisten sin invalidarse
        $login1 = $this->withHeaders(['User-Agent' => 'Mozilla/5.0 (Macintosh; Intel Mac OS X) Chrome/130.0'])
            ->postJson('/api/login', ['email' => 'multidevice@senselab.test', 'password' => 'StrongPass#2027'])
            ->assertOk();
        $token1 = (string) $login1->json('token');

        $login2 = $this->withHeaders(['User-Agent' => 'Mozilla/5.0 (X11; Linux x86_64) Firefox/131.0'])
            ->postJson('/api/login', ['email' => 'multidevice@senselab.test', 'password' => 'StrongPass#2027'])
            ->assertOk();
        $token2 = (string) $login2->json('token');

        $this->app['auth']->forgetGuards();
        $this->withHeaders(['Authorization' => 'Bearer ' . $token1])->getJson('/api/me')->assertOk();
        $this->app['auth']->forgetGuards();
        $this->withHeaders(['Authorization' => 'Bearer ' . $token2])->getJson('/api/me')->assertOk();

        // 2. Listar sesiones propias: 2 dispositivos con metadatos persistidos
        $this->app['auth']->forgetGuards();
        $sessionsRes = $this->withHeaders(['Authorization' => 'Bearer ' . $token2])
            ->getJson('/api/sessions')
            ->assertOk()
            ->assertJsonCount(2, 'data');

        $sessions = (array) $sessionsRes->json('data');
        $otherSession = collect($sessions)->firstWhere('is_current', false);
        $this->assertIsArray($otherSession);
        $this->assertNotEmpty($otherSession['device_name']);
        $this->assertNotEmpty($otherSession['ip_address']);

        // 3. No se puede revocar sesión de otro usuario
        $this->withHeaders(['Authorization' => 'Bearer ' . $token2])
            ->deleteJson("/api/sessions/{$otherTokenModel->id}")
            ->assertStatus(404);

        // 4. Revocar selectivamente el Dispositivo 1: Dispositivo 2 sigue activo
        $this->withHeaders(['Authorization' => 'Bearer ' . $token2])
            ->deleteJson("/api/sessions/{$otherSession['id']}")
            ->assertOk();

        $this->assertSame(1, $usuario->tokens()->count());

        // 5. Probar tope FIFO de max_active_per_user = 3 (crear 3 sesiones adicionales -> máx 3 totales)
        for ($i = 0; $i < 3; $i++) {
            $this->withServerVariables(['REMOTE_ADDR' => '10.10.0.' . ($i + 10)])
                ->postJson('/api/login', [
                    'email' => 'multidevice@senselab.test',
                    'password' => 'StrongPass#2027',
                ])->assertOk();
        }
        $this->assertSame(3, $usuario->fresh()?->tokens()->count());

        // 6. Revocar todas las demás sesiones excepto la actual
        $latestLogin = $this->withServerVariables(['REMOTE_ADDR' => '10.10.0.99'])
            ->postJson('/api/login', [
                'email' => 'multidevice@senselab.test',
                'password' => 'StrongPass#2027',
            ])->assertOk();
        $latestToken = (string) $latestLogin->json('token');

        $this->app['auth']->forgetGuards();
        $this->withHeaders(['Authorization' => 'Bearer ' . $latestToken])
            ->deleteJson('/api/sessions')
            ->assertOk()
            ->assertJsonPath('revoked_count', 2);

        $this->assertSame(1, $usuario->fresh()?->tokens()->count());
    }

    /**
     * @param  list<string>  $permissions
     * @param  array<string, mixed>  $attributes
     */
    private function createPrivilegedUser(Empresa $empresa, array $permissions, array $attributes = []): Usuario
    {
        $user = Usuario::factory()->create(array_merge([
            'empresa_id' => $empresa->id,
            'activo' => true,
            'eliminado' => false,
        ], $attributes));

        $rol = Rol::firstOrCreate(
            ['nombre' => 'Admin ZeroTrust ' . uniqid()],
            ['descripcion' => 'Rol Zero-Trust test', 'activo' => true, 'eliminado' => false]
        );

        foreach ($permissions as $permName) {
            $perm = Permiso::firstOrCreate(
                ['slug' => $permName],
                ['nombre' => $permName, 'descripcion' => $permName, 'modulo' => 'seguridad']
            );
            $rol->permisos()->syncWithoutDetaching([$perm->id]);
        }

        $user->roles()->syncWithoutDetaching([$rol->id]);

        return $user;
    }

    /**
     * Construye un attestationObject CBOR válido (`fmt: "none"`, `authData` con clave pública COSE EC2 P-256).
     */
    private function buildCborAttestationObject(
        string $rpId,
        string $credentialIdRaw,
        string $xBytes,
        string $yBytes,
        int $signCount,
    ): string {
        $x = str_pad($xBytes, 32, "\x00", STR_PAD_LEFT);
        $y = str_pad($yBytes, 32, "\x00", STR_PAD_LEFT);

        // Mapa COSE de 5 entradas: {1: 2, 3: -7, -1: 1, -2: bstr(x), -3: bstr(y)}
        $coseMap = "\xA5"
            . "\x01\x02"                     // 1 (kty): 2 (EC2)
            . "\x03\x26"                     // 3 (alg): -7 (ES256)
            . "\x20\x01"                     // -1 (crv): 1 (P-256)
            . "\x21\x58\x20" . $x            // -2 (x): 32 bytes
            . "\x22\x58\x20" . $y;           // -3 (y): 32 bytes

        $rpIdHash = hash('sha256', $rpId, true);
        $flags = chr(0x45); // UP (0x01) | UV (0x04) | AT (0x40)
        $signCountBin = pack('N', $signCount);
        $aaguid = str_repeat("\x00", 16);
        $credLen = pack('n', strlen($credentialIdRaw));

        $authData = $rpIdHash . $flags . $signCountBin . $aaguid . $credLen . $credentialIdRaw . $coseMap;

        // Mapa CBOR {"fmt": "none", "attStmt": {}, "authData": bstr($authData)}
        return "\xA3"
            . $this->cborText('fmt') . $this->cborText('none')
            . $this->cborText('attStmt') . "\xA0"
            . $this->cborText('authData') . $this->cborBytes($authData);
    }

    /**
     * Firma una aserción WebAuthn real con ECDSA P-256 + SHA-256.
     *
     * @param  \OpenSSLAsymmetricKey  $privateKey
     * @return array{client_data_json: string, authenticator_data: string, signature: string}
     */
    private function signWebAuthnAssertion(
        \OpenSSLAsymmetricKey $privateKey,
        string $rpId,
        string $origin,
        string $challenge,
        int $signCount,
        int $flags,
    ): array {
        $clientDataJson = json_encode([
            'type' => 'webauthn.get',
            'challenge' => $challenge,
            'origin' => $origin,
        ], JSON_THROW_ON_ERROR);

        $authData = hash('sha256', $rpId, true) . chr($flags) . pack('N', $signCount);
        $signedPayload = $authData . hash('sha256', $clientDataJson, true);

        $signature = '';
        $ok = openssl_sign($signedPayload, $signature, $privateKey, OPENSSL_ALGO_SHA256);
        $this->assertTrue($ok);

        return [
            'client_data_json' => WebAuthnService::base64UrlEncode($clientDataJson),
            'authenticator_data' => WebAuthnService::base64UrlEncode($authData),
            'signature' => WebAuthnService::base64UrlEncode($signature),
        ];
    }

    private function cborText(string $text): string
    {
        return $this->cborLength(3, strlen($text)) . $text;
    }

    private function cborBytes(string $bytes): string
    {
        return $this->cborLength(2, strlen($bytes)) . $bytes;
    }

    private function cborLength(int $majorType, int $len): string
    {
        $prefix = $majorType << 5;
        if ($len < 24) {
            return chr($prefix | $len);
        }
        if ($len < 256) {
            return chr($prefix | 24) . chr($len);
        }

        return chr($prefix | 25) . pack('n', $len);
    }
}
